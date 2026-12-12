<?php

namespace App\Libraries;

use App\Models\ChatMessageModel;
use Config\Plans;

/**
 * Global chat. Messages are stored as plain text and always rendered escaped (XSS-safe).
 * Posting is plan-gated (Free = read-only), rate-limited, filtered, and moderated.
 *
 * Reading chat is the second deliberate cross-tenant exposure (with the leaderboard):
 * readers see only display name, badge, text and time — never email or account data.
 */
class ChatService
{
    private Plans $cfg;

    public function __construct(?Plans $cfg = null)
    {
        $this->cfg = $cfg ?? config(Plans::class);
    }

    /**
     * Poll for messages newer than $afterId. Hidden messages come back with hidden=true
     * and no body; ids of recently hidden older messages come back in "removed".
     *
     * @return array{messages:list<array<string,mixed>>,removed:list<int>}
     */
    public function poll(int $afterId = 0): array
    {
        $db = db_connect();
        if ($afterId <= 0) {
            $rows = $db->table('chat_messages')->orderBy('id', 'DESC')->limit(50)->get()->getResultArray();
            $rows = array_reverse($rows);
        } else {
            $rows = $db->table('chat_messages')->where('id >', $afterId)->orderBy('id', 'ASC')->limit(100)->get()->getResultArray();
        }

        $removed = [];
        if ($afterId > 0) {
            $removed = array_map('intval', array_column(
                $db->table('chat_messages')->select('id')->where('hidden', 1)->where('id <=', $afterId)->orderBy('id', 'DESC')->limit(100)->get()->getResultArray(),
                'id',
            ));
        }

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'], 'name' => $r['display_name'], 'badge' => $r['badge'],
                'body' => (int) $r['hidden'] ? null : $r['body'], 'hidden' => (bool) $r['hidden'],
                'at' => str_replace(' ', 'T', $r['created_at']) . 'Z',
            ];
        }

        return ['messages' => $out, 'removed' => $removed];
    }

    public function clean(string $body): string
    {
        $body = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $body) ?? '';
        $body = preg_replace('/\s+/u', ' ', trim($body)) ?? '';

        return (string) preg_replace('~(https?://\S+|www\.\S+|\b\S+\.(com|net|org|ph|io|gg|xyz|ru)\b\S*)~iu', '[link removed]', $body);
    }

    /** @return array{ok:bool,error?:string,message?:array<string,mixed>} */
    public function post(array $user, string $plan, string $body): array
    {
        $now = Clock::now();
        if (! wd_plan($plan)['chat_post']) {
            return ['ok' => false, 'error' => 'Chat is read-only on the Free plan. Redeem a card to start talking!'];
        }
        if ((int) $user['chat_banned'] === 1) {
            return ['ok' => false, 'error' => 'You have been banned from chat.'];
        }
        if (! empty($user['chat_muted_until']) && wd_ts($user['chat_muted_until']) > $now) {
            return ['ok' => false, 'error' => 'You are muted until ' . wd_local($user['chat_muted_until']) . '.'];
        }

        $body = $this->clean($body);
        if ($body === '') {
            return ['ok' => false, 'error' => 'Say something first!'];
        }
        if (mb_strlen($body) > $this->cfg->chatMaxLength) {
            return ['ok' => false, 'error' => "Messages are limited to {$this->cfg->chatMaxLength} characters."];
        }
        foreach ($this->cfg->blockedWords as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . '/iu', $body)) {
                return ['ok' => false, 'error' => 'Please keep chat friendly.'];
            }
        }

        $db   = db_connect();
        $last = $db->table('chat_messages')->select('created_at')->where('user_id', $user['id'])->orderBy('id', 'DESC')->limit(1)->get()->getRow('created_at');
        if ($last !== null && $now - wd_ts($last) < $this->cfg->chatCooldownSeconds) {
            return ['ok' => false, 'error' => 'Slow down a little.'];
        }
        $minute = $db->table('chat_messages')->where('user_id', $user['id'])->where('created_at >=', wd_dt($now - 60))->countAllResults();
        if ($minute >= 15) {
            return ['ok' => false, 'error' => 'You are sending messages too fast.'];
        }

        $badge = $user['role'] === 'platform_admin' ? 'MOD' : wd_plan($plan)['badge'];
        $id    = (new ChatMessageModel())->insert([
            'tenant_id' => (int) $user['tenant_id'], 'user_id' => (int) $user['id'], 'display_name' => $user['display_name'],
            'badge' => $badge, 'body' => $body, 'hidden' => 0, 'created_at' => wd_dt($now),
        ]);

        return ['ok' => true, 'message' => ['id' => (int) $id, 'name' => $user['display_name'], 'badge' => $badge, 'body' => $body,
            'hidden' => false, 'at' => gmdate('Y-m-d\TH:i:s\Z', $now), ]];
    }

    public function report(array $user, int $messageId, ?string $reason): bool
    {
        $db = db_connect();
        if ($db->table('chat_messages')->where('id', $messageId)->countAllResults() === 0) {
            return false;
        }
        if ($db->table('chat_reports')->where('message_id', $messageId)->where('reporter_id', $user['id'])->countAllResults() > 0) {
            return true;   // already reported by this player
        }
        $db->table('chat_reports')->insert([
            'message_id' => $messageId, 'reporter_id' => (int) $user['id'], 'reason' => $reason !== null ? mb_substr($reason, 0, 120) : null,
            'status' => 'open', 'created_at' => wd_dt(),
        ]);

        return true;
    }

    // ---- moderation (admin console) ----

    public function hide(int $messageId, int $adminId): bool
    {
        $db = db_connect();
        $db->table('chat_messages')->where('id', $messageId)->where('hidden', 0)
            ->update(['hidden' => 1, 'hidden_by' => $adminId, 'hidden_at' => wd_dt()]);
        $ok = $db->affectedRows() === 1;
        if ($ok) {
            $db->table('chat_reports')->where('message_id', $messageId)->where('status', 'open')->update(['status' => 'resolved']);
            Audit::log($adminId, 'chat.hide', 'message', $messageId);
        }

        return $ok;
    }

    public function hideAllFrom(int $userId, int $adminId): int
    {
        $db = db_connect();
        $db->table('chat_messages')->where('user_id', $userId)->where('hidden', 0)
            ->update(['hidden' => 1, 'hidden_by' => $adminId, 'hidden_at' => wd_dt()]);
        $n = $db->affectedRows();
        Audit::log($adminId, 'chat.hide_all', 'user', $userId, "{$n} messages");

        return $n;
    }

    public function mute(int $userId, int $minutes, int $adminId): void
    {
        db_connect()->table('users')->where('id', $userId)->update(['chat_muted_until' => wd_dt(Clock::now() + $minutes * 60)]);
        Audit::log($adminId, 'chat.mute', 'user', $userId, "{$minutes} minutes");
    }

    public function unmute(int $userId, int $adminId): void
    {
        db_connect()->table('users')->where('id', $userId)->update(['chat_muted_until' => null]);
        Audit::log($adminId, 'chat.unmute', 'user', $userId);
    }

    public function ban(int $userId, bool $banned, int $adminId): void
    {
        db_connect()->table('users')->where('id', $userId)->update(['chat_banned' => $banned ? 1 : 0]);
        Audit::log($adminId, $banned ? 'chat.ban' : 'chat.unban', 'user', $userId);
    }

    /** Scheduled retention job: delete messages older than the retention window. */
    public function purge(?int $now = null): int
    {
        $cut = wd_dt(($now ?? Clock::now()) - $this->cfg->chatRetentionDays * 86400);
        $db  = db_connect();
        $db->table('chat_reports')->where('message_id IN (SELECT id FROM chat_messages WHERE created_at < ' . $db->escape($cut) . ')', null, false)->delete();
        $db->table('chat_messages')->where('created_at <', $cut)->delete();

        return $db->affectedRows();
    }
}
