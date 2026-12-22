<?php

namespace App\Support;

use App\Models\ApiCreditAccount;
use App\Models\ApiCreditTransaction;
use App\Support\Competitors\PriceSourceException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A customer API-credit ledger, separate from price checks and provider wallet. */
class ApiCreditLedger
{
    public function balance(string $wid): int
    {
        return (int) ApiCreditAccount::where('workspace_id', $wid)->value('balance');
    }

    public function add(string $wid, int $credits, ?string $purchaseId = null, string $note = ''): int
    {
        if ($credits <= 0) {
            throw new \InvalidArgumentException('Credits to add must be positive.');
        }

        return $this->change($wid, $credits, $purchaseId, 'purchase', $note);
    }

    public function consume(string $wid, int $credits, string $note = ''): int
    {
        if ($credits <= 0) {
            throw new \InvalidArgumentException('Credits to consume must be positive.');
        }

        return $this->change($wid, -$credits, null, 'usage', $note);
    }

    public function adjust(string $wid, int $credits, string $note): int
    {
        if ($credits === 0) {
            throw new \InvalidArgumentException('Adjustment cannot be zero.');
        }

        return $this->change($wid, $credits, null, 'adjustment', $note);
    }

    private function change(string $wid, int $delta, ?string $purchaseId, string $kind, string $note): int
    {
        return DB::transaction(function () use ($wid, $delta, $purchaseId, $kind, $note) {
            $account = ApiCreditAccount::where('workspace_id', $wid)->lockForUpdate()->first();
            $balance = $account?->balance ?? 0;
            $newBalance = $balance + $delta;
            if ($newBalance < 0) {
                throw new PriceSourceException('Your API credit balance is too low for this request.');
            }

            ApiCreditAccount::updateOrCreate(
                ['workspace_id' => $wid],
                ['balance' => $newBalance]
            );
            ApiCreditTransaction::create([
                'id' => (string) Str::uuid(),
                'workspace_id' => $wid,
                'api_purchase_id' => $purchaseId,
                'kind' => $kind,
                'credits_delta' => $delta,
                'balance_after' => $newBalance,
                'note' => $note !== '' ? $note : null,
            ]);

            return $newBalance;
        });
    }
}
