<?php

namespace App\Controllers\Admin;

use App\Libraries\ChatService;
use CodeIgniter\HTTP\RedirectResponse;

class ChatMod extends AdminController
{
    public function index(): string
    {
        $db = db_connect();

        return $this->admin('admin/chat', [
            'title'    => 'Chat moderation',
            'messages' => $db->table('chat_messages')->select('chat_messages.*, users.chat_banned, users.chat_muted_until')->join('users', 'users.id = chat_messages.user_id', 'left')->orderBy('chat_messages.id', 'DESC')->limit(80)->get()->getResultArray(),
            'reports'  => $db->table('chat_reports')->select('chat_reports.*, chat_messages.body, chat_messages.hidden, chat_messages.display_name, chat_messages.user_id AS author_id, reporters.display_name AS reporter')
                ->join('chat_messages', 'chat_messages.id = chat_reports.message_id', 'left')->join('users AS reporters', 'reporters.id = chat_reports.reporter_id', 'left')
                ->where('chat_reports.status', 'open')->orderBy('chat_reports.id', 'DESC')->limit(40)->get()->getResultArray(),
            'log'      => $db->table('moderation_log')->select('moderation_log.*, users.display_name AS admin_name')->join('users', 'users.id = moderation_log.admin_id', 'left')->orderBy('moderation_log.id', 'DESC')->limit(30)->get()->getResultArray(),
        ]);
    }

    public function hide(int $messageId): RedirectResponse
    {
        $ok = (new ChatService())->hide($messageId, (int) $this->me()['id']);

        return redirect()->to('/admin/chat')->with($ok ? 'success' : 'error', $ok ? 'Message removed.' : 'Message not found or already removed.');
    }

    public function userAction(int $userId, string $action): RedirectResponse
    {
        $chat  = new ChatService();
        $admin = (int) $this->me()['id'];
        $msg   = match ($action) {
            'mute'    => (function () use ($chat, $userId, $admin) {
                $m = max(1, min(60 * 24 * 30, (int) $this->request->getPost('minutes') ?: 10));
                $chat->mute($userId, $m, $admin);

                return "User muted for {$m} minutes.";
            })(),
            'unmute'  => (function () use ($chat, $userId, $admin) { $chat->unmute($userId, $admin); return 'User unmuted.'; })(),
            'ban'     => (function () use ($chat, $userId, $admin) { $chat->ban($userId, true, $admin); return 'User banned from chat.'; })(),
            'unban'   => (function () use ($chat, $userId, $admin) { $chat->ban($userId, false, $admin); return 'Chat ban lifted.'; })(),
            'hideall' => (function () use ($chat, $userId, $admin) { return $chat->hideAllFrom($userId, $admin) . ' messages removed.'; })(),
            default   => null,
        };

        return redirect()->back()->with($msg ? 'success' : 'error', $msg ?? 'Unknown action.');
    }

    public function dismiss(int $reportId): RedirectResponse
    {
        db_connect()->table('chat_reports')->where('id', $reportId)->update(['status' => 'resolved']);
        \App\Libraries\Audit::log((int) $this->me()['id'], 'chat.dismiss_report', 'report', $reportId);

        return redirect()->to('/admin/chat')->with('success', 'Report dismissed.');
    }
}
