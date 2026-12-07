<?php

namespace App\Actions\Analytics;

use App\Models\BalanceSheetOpeningBalance;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\DB;

class SaveOpeningBalanceAction
{
    /**
     * Save or remove opening balances in bulk inside a transaction and flush Balance Sheet cache.
     *
     * @param array<int|string, numeric|string|null> $openingBalances
     */
    public function execute(int $periodId, int $userId, array $openingBalances): void
    {
        DB::transaction(function () use ($periodId, $userId, $openingBalances) {
            $toDeleteCoaIds = [];
            $now = now();

            foreach ($openingBalances as $coaId => $amount) {
                $coaIdInt = (int) $coaId;
                $val = (float) ($amount ?? 0);

                if ($val === 0.0) {
                    $toDeleteCoaIds[] = $coaIdInt;
                    continue;
                }

                $existing = BalanceSheetOpeningBalance::where('rkap_period_id', $periodId)
                    ->where('coa_id', $coaIdInt)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'amount' => $val,
                        'updated_by' => $userId,
                    ]);
                } else {
                    BalanceSheetOpeningBalance::create([
                        'rkap_period_id' => $periodId,
                        'coa_id' => $coaIdInt,
                        'amount' => $val,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            if (!empty($toDeleteCoaIds)) {
                BalanceSheetOpeningBalance::where('rkap_period_id', $periodId)
                    ->whereIn('coa_id', $toDeleteCoaIds)
                    ->delete();
            }
        });

        AnalyticsCacheService::flushPeriod($periodId);
    }
}
