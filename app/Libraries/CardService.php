<?php

namespace App\Libraries;

use App\Models\InvoiceModel;
use App\Models\PaymentModel;
use Config\Plans;

/**
 * Prepaid access cards = the simulated billing module (FR-07).
 *
 * Security: only an HMAC of each code is stored (plain codes are shown once at
 * generation); redemption is a single atomic UPDATE; failed attempts are
 * rate-limited per user (default 5 per rolling hour).
 */
class CardService
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // no O/0, I/1, L

    private Plans $cfg;

    public function __construct(?Plans $cfg = null)
    {
        $this->cfg = $cfg ?? config(Plans::class);
    }

    private function pepper(): string
    {
        $p = (string) env('CARD_CODE_PEPPER', '');
        if ($p === '') {
            throw new \RuntimeException('CARD_CODE_PEPPER is not set in .env');
        }

        return $p;
    }

    public static function normalize(string $input): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input) ?? '');
    }

    public function hash(string $input): string
    {
        return hash_hmac('sha256', self::normalize($input), $this->pepper());
    }

    private function newCode(): string
    {
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($chars, 4));
    }

    /**
     * Create a batch. The plain codes are returned ONCE and never stored.
     *
     * @return array{batch_id:int,codes:list<string>}
     */
    public function generateBatch(string $type, int $quantity, int $adminId, ?int $expiresAt = null): array
    {
        if (! isset($this->cfg->cardTypes[$type])) {
            throw new \InvalidArgumentException('Unknown card type.');
        }
        $quantity = max(1, min(500, $quantity));
        $db       = db_connect();
        $now      = wd_dt();
        $exp      = $expiresAt ? wd_dt($expiresAt) : null;

        $db->transStart();
        $db->table('access_batches')->insert(['type' => $type, 'quantity' => $quantity, 'created_by' => $adminId, 'expires_at' => $exp, 'created_at' => $now]);
        $batchId = (int) $db->insertID();
        $codes   = [];
        while (count($codes) < $quantity) {
            $code = $this->newCode();
            $hash = $this->hash($code);
            if ($db->table('access_cards')->where('code_hash', $hash)->countAllResults() > 0) {
                continue;
            }
            $db->table('access_cards')->insert([
                'batch_id' => $batchId, 'type' => $type, 'code_hash' => $hash, 'code_hint' => substr(str_replace('-', '', $code), -4),
                'status' => 'unused', 'expires_at' => $exp, 'created_at' => $now,
            ]);
            $codes[] = $code;
        }
        $db->transComplete();

        return ['batch_id' => $batchId, 'codes' => $codes];
    }

    public function failedAttempts(int $userId, ?int $now = null): int
    {
        $since = wd_dt(($now ?? Clock::now()) - 3600);

        return db_connect()->table('card_attempts')->where('user_id', $userId)->where('success', 0)->where('created_at >=', $since)->countAllResults();
    }

    private function record(int $userId, bool $ok): void
    {
        db_connect()->table('card_attempts')->insert(['user_id' => $userId, 'success' => $ok ? 1 : 0, 'created_at' => wd_dt()]);
    }

    /**
     * Redeem a card for a logged-in player.
     *
     * @param array<string,mixed> $user
     *
     * @return array{ok:bool,error?:string,message?:string,card?:array<string,mixed>}
     */
    public function redeem(array $user, string $input): array
    {
        $userId = (int) $user['id'];
        $tid    = (int) $user['tenant_id'];
        $now    = Clock::now();

        if ($this->failedAttempts($userId, $now) >= $this->cfg->maxFailedRedeems) {
            return ['ok' => false, 'error' => 'Too many failed attempts. Please wait an hour before trying again.'];
        }
        if (strlen(self::normalize($input)) !== 12) {
            $this->record($userId, false);

            return ['ok' => false, 'error' => 'That is not a valid card code. Codes look like ABCD-EFGH-JKMN.'];
        }

        $db   = db_connect();
        $card = $db->table('access_cards')->where('code_hash', $this->hash($input))->get()->getRowArray();

        if ($card === null || $card['status'] === 'voided') {
            $this->record($userId, false);

            return ['ok' => false, 'error' => 'Invalid or already used card code.'];
        }
        if ($card['status'] === 'redeemed') {
            $this->record($userId, false);

            return ['ok' => false, 'error' => 'Invalid or already used card code.'];
        }
        if ($card['expires_at'] !== null && wd_ts($card['expires_at']) <= $now) {
            $db->table('access_cards')->where('id', $card['id'])->where('status', 'unused')->update(['status' => 'expired']);
            $this->record($userId, false);

            return ['ok' => false, 'error' => 'This card has expired.'];
        }

        $type = $this->cfg->cardTypes[$card['type']];

        $db->transStart();
        // the atomic claim: only one redeemer can flip unused -> redeemed
        $db->query(
            "UPDATE access_cards SET status = 'redeemed', redeemed_by_tenant = ?, redeemed_at = ? WHERE id = ? AND status = 'unused'",
            [$tid, wd_dt($now), $card['id']],
        );
        if ($db->affectedRows() !== 1) {
            $db->transComplete();
            $this->record($userId, false);

            return ['ok' => false, 'error' => 'Invalid or already used card code.'];
        }

        if ($type['kind'] === 'plan') {
            $result  = (new SubscriptionService($this->cfg))->applyPlanCard($tid, $type['plan'], $now);
            $message = $result['note'];
        } else {
            $balance = (new CoinService())->credit($tid, (int) $type['coins'], 'card', 'Card …' . $card['code_hint']);
            $message = "{$type['coins']} Paw Coins added. New balance: {$balance}.";
        }

        // invoice + payment record (method: Access Card)
        $invoiceId = InvoiceModel::forTenant($tid)->insert([
            'number'      => 'WD-' . gmdate('Ymd', $now) . '-' . strtoupper(bin2hex(random_bytes(3))),
            'description' => $type['label'] . ' (card …' . $card['code_hint'] . ')',
            'amount'      => $type['price'],
            'status'      => 'paid',
            'issued_at'   => wd_dt($now),
        ]);
        PaymentModel::forTenant($tid)->insert([
            'invoice_id' => $invoiceId, 'method' => 'Access Card', 'reference' => 'card #' . $card['id'],
            'amount'     => $type['price'], 'status' => 'succeeded', 'paid_at' => wd_dt($now),
        ]);
        $db->transComplete();

        if (! $db->transStatus()) {
            return ['ok' => false, 'error' => 'Something went wrong while redeeming. Please try again.'];
        }
        $this->record($userId, true);

        return ['ok' => true, 'message' => $message, 'card' => $card + ['label' => $type['label']]];
    }

    public function voidCard(int $cardId): bool
    {
        db_connect()->table('access_cards')->where('id', $cardId)->where('status', 'unused')->update(['status' => 'voided']);

        return db_connect()->affectedRows() === 1;
    }

    public function voidBatch(int $batchId): int
    {
        db_connect()->table('access_cards')->where('batch_id', $batchId)->where('status', 'unused')->update(['status' => 'voided']);

        return db_connect()->affectedRows();
    }
}
