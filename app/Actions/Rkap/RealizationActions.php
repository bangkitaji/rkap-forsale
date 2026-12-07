<?php

namespace App\Actions\Rkap;

use App\Models\RkapBudgetItem;
use App\Models\RkapBudgetItemRealization;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\User;
use App\Services\AnalyticsCacheService;
use App\Services\ProjectionRecalculationService;
use App\Support\RkapUploadHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RealizationActions
{
    private const REQUIRED_COLUMNS = ['budget_item_id', 'month', 'amount'];

    /**
     * @return array{errors: list<string>, summary: array<string, mixed>, monthName: string|null}
     */
    public function importMonthly(User $user, int $periodId, int $month, UploadedFile $file): array
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $currentYear = (int) date('Y');
        $validPeriod = RkapPeriod::where('status', 'finalized')->where('year', $currentYear)->find($periodId);
        if (!$validPeriod) {
            return ['errors' => [__('Realisasi hanya dapat diunggah untuk periode RKAP tahun berjalan (:year) dengan status Finalized.', ['year' => $currentYear])], 'summary' => [], 'monthName' => null];
        }

        if ($validPeriod->isMonthClosed($month)) {
            $closingDate = $validPeriod->getClosingDateForMonth($month);
            return [
                'errors' => [__('Pemberitahuan: Pengunggahan realisasi untuk bulan :month telah ditutup karena melewati batas closing periode (:date).', [
                    'month' => RkapUploadHelper::monthName($month),
                    'date' => $closingDate ? $closingDate->format('d M Y') : '',
                ])],
                'summary' => [],
                'monthName' => null,
            ];
        }

        if (!RkapSubmission::where('rkap_period_id', $validPeriod->id)->where('status', 'approved')->exists()) {
            return ['errors' => ['Tidak ditemukan pengajuan RKAP yang disetujui (final) pada periode ini.'], 'summary' => [], 'monthName' => null];
        }

        if (RkapBudgetItemRealization::where('rkap_period_id', $periodId)->where('month', $month)->exists()) {
            return ['errors' => ['Realisasi untuk bulan ' . RkapUploadHelper::monthName($month) . ' sudah pernah diunggah.'], 'summary' => [], 'monthName' => null];
        }

        $errors = [];
        $parsed = RkapUploadHelper::parseTabularFile($file->getRealPath(), $file->getClientOriginalExtension(), $errors);
        if (!empty($errors) || empty($parsed)) {
            return ['errors' => $errors ?: ['File kosong atau tidak valid.'], 'summary' => [], 'monthName' => null];
        }

        [$headers, $dataRows] = $parsed;
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $headers));
        if (!empty($missing)) {
            return ['errors' => ['Kolom wajib tidak ditemukan: ' . implode(', ', $missing)], 'summary' => [], 'monthName' => null];
        }

        $rows = RkapUploadHelper::normalizeBudgetItemRows($headers, $dataRows);
        $validBiIds = $this->validBudgetItemIds($periodId);
        $uploadedMonths = RkapBudgetItemRealization::where('rkap_period_id', $periodId)->distinct()->pluck('month')->map(fn ($m) => (int) $m)->all();

        foreach ($rows as $row) {
            $rowNo = $row['_row_number'];
            foreach (self::REQUIRED_COLUMNS as $col) {
                if (!isset($row[$col]) || $row[$col] === '') {
                    $errors[] = "Baris {$rowNo}: kolom {$col} wajib diisi.";
                }
            }
            $biId = $row['budget_item_id'] ?? null;
            if ($biId !== null && $biId !== '' && !in_array((int) $biId, $validBiIds, true)) {
                $errors[] = "Baris {$rowNo}: budget_item_id {$biId} tidak ditemukan atau tidak termasuk dalam periode yang dipilih.";
            }
            $rowMonth = (int) ($row['month'] ?? 0);
            if ($rowMonth < 1 || $rowMonth > 12) {
                $errors[] = "Baris {$rowNo}: month harus antara 1–12.";
            } else {
                if ($rowMonth !== $month) {
                    $errors[] = "Baris {$rowNo}: bulan {$rowMonth} (" . RkapUploadHelper::monthName($rowMonth) . ") tidak sesuai dengan bulan yang dipilih.";
                }
                if (in_array($rowMonth, $uploadedMonths, true)) {
                    $errors[] = "Baris {$rowNo}: Bulan " . RkapUploadHelper::monthName($rowMonth) . ' sudah memiliki realisasi yang diunggah.';
                }
            }
        }

        if (!empty($errors)) {
            return ['errors' => $errors, 'summary' => [], 'monthName' => null];
        }

        $summary = $this->upsertRows($user, $periodId, $rows, 'realization_upload');
        AnalyticsCacheService::flushPeriod($periodId);

        return ['errors' => [], 'summary' => $summary, 'monthName' => RkapUploadHelper::monthName($month)];
    }

    /**
     * @return array{errors: list<string>, summary: array<string, mixed>}
     */
    public function massUpdate(User $user, int $periodId, UploadedFile $file): array
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $currentYear = (int) date('Y');
        $validPeriod = RkapPeriod::where('status', 'finalized')->where('year', $currentYear)->find($periodId);
        if (!$validPeriod) {
            return ['errors' => [__('Realisasi hanya dapat di-update untuk periode RKAP tahun berjalan (:year) dengan status Finalized.', ['year' => $currentYear])], 'summary' => []];
        }

        $lastClosed = null;
        for ($m = 1; $m <= 12; $m++) {
            if ($validPeriod->isMonthClosed($m)) {
                $lastClosed = $m;
            }
        }
        if (!$lastClosed) {
            return ['errors' => [__('Belum ada bulan yang sudah closing. Mass update hanya dapat dilakukan setelah minimal satu bulan closing.')], 'summary' => []];
        }

        if (!RkapSubmission::where('rkap_period_id', $validPeriod->id)->where('status', 'approved')->exists()) {
            return ['errors' => ['Tidak ditemukan pengajuan RKAP yang disetujui (final) pada periode ini.'], 'summary' => []];
        }

        $errors = [];
        $parsed = RkapUploadHelper::parseTabularFile($file->getRealPath(), $file->getClientOriginalExtension(), $errors);
        if (!empty($errors) || empty($parsed)) {
            return ['errors' => $errors ?: ['File kosong atau tidak valid.'], 'summary' => []];
        }

        [$headers, $dataRows] = $parsed;
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $headers));
        if (!empty($missing)) {
            return ['errors' => ['Kolom wajib tidak ditemukan: ' . implode(', ', $missing)], 'summary' => []];
        }

        $rows = RkapUploadHelper::normalizeBudgetItemRows($headers, $dataRows);
        $validBiIds = $this->validBudgetItemIds($periodId);

        foreach ($rows as $row) {
            $rowNo = $row['_row_number'];
            foreach (self::REQUIRED_COLUMNS as $col) {
                if (!isset($row[$col]) || $row[$col] === '') {
                    $errors[] = "Baris {$rowNo}: kolom {$col} wajib diisi.";
                }
            }
            $biId = $row['budget_item_id'] ?? null;
            if ($biId !== null && $biId !== '' && !in_array((int) $biId, $validBiIds, true)) {
                $errors[] = "Baris {$rowNo}: budget_item_id {$biId} tidak ditemukan atau tidak termasuk dalam periode yang dipilih.";
            }
            $rowMonth = (int) ($row['month'] ?? 0);
            if ($rowMonth < 1 || $rowMonth > 12) {
                $errors[] = "Baris {$rowNo}: month harus antara 1–12.";
            } elseif ($rowMonth > $lastClosed) {
                $errors[] = "Baris {$rowNo}: bulan {$rowMonth} (" . RkapUploadHelper::monthName($rowMonth) . ") melebihi batas bulan closing terakhir: {$lastClosed}.";
            }
        }

        if (!empty($errors)) {
            return ['errors' => $errors, 'summary' => []];
        }

        $summary = $this->upsertRows($user, $periodId, $rows, 'realization_mass_update');
        AnalyticsCacheService::flushPeriod($periodId);

        return ['errors' => [], 'summary' => $summary];
    }

    public function deleteRealization(User $user, int $id): void
    {
        $realization = RkapBudgetItemRealization::findOrFail($id);
        $period = RkapPeriod::find($realization->rkap_period_id);

        if ($period && $period->year !== (int) date('Y')) {
            throw ValidationException::withMessages(['realization' => __('Realisasi hanya dapat dihapus untuk periode RKAP tahun berjalan.')]);
        }

        if ($period && $period->isMonthClosed($realization->month)) {
            $closingDate = $period->getClosingDateForMonth($realization->month);
            $dateStr = $closingDate ? $closingDate->format('d M Y') : '';
            throw ValidationException::withMessages([
                'realization' => __('Realisasi untuk bulan ') . RkapUploadHelper::monthName($realization->month) . " tidak dapat dihapus karena periode pengisian realisasi telah ditutup ({$dateStr}).",
            ]);
        }

        $budgetItemId = $realization->rkap_budget_item_id;
        $periodId = $realization->rkap_period_id;

        $realization->delete();

        ProjectionRecalculationService::recalculateForBudgetItems(
            [$budgetItemId],
            $periodId,
            $user->id,
            null,
            'realization_delete'
        );

        AnalyticsCacheService::flushPeriod($periodId);
    }

    /**
     * @return list<int>
     */
    private function validBudgetItemIds(int $periodId): array
    {
        return RkapBudgetItem::whereHas('workPlan.submission', fn ($q) => $q->where('rkap_period_id', $periodId)->where('status', 'approved'))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    private function upsertRows(User $user, int $periodId, array $rows, string $auditSource): array
    {
        return DB::transaction(function () use ($user, $periodId, $rows, $auditSource) {
            $created = 0;
            $updated = 0;
            $affectedIds = [];

            foreach ($rows as $row) {
                $biId = (int) $row['budget_item_id'];
                $month = (int) $row['month'];
                $amount = RkapUploadHelper::sanitizeAmount((string) ($row['amount'] ?? '0'));

                $existing = RkapBudgetItemRealization::where('rkap_budget_item_id', $biId)
                    ->where('rkap_period_id', $periodId)
                    ->where('month', $month)
                    ->first();

                if ($existing) {
                    $existing->update([
                        'amount' => $amount,
                        'uploaded_by' => $user->id,
                        'uploaded_at' => now(),
                    ]);
                    $updated++;
                } else {
                    RkapBudgetItemRealization::create([
                        'rkap_budget_item_id' => $biId,
                        'rkap_period_id' => $periodId,
                        'month' => $month,
                        'amount' => $amount,
                        'uploaded_by' => $user->id,
                        'uploaded_at' => now(),
                    ]);
                    $created++;
                }

                $affectedIds[] = $biId;
            }

            ProjectionRecalculationService::recalculateForBudgetItems(
                $affectedIds,
                $periodId,
                $user->id,
                null,
                $auditSource
            );

            return ['created' => $created, 'updated' => $updated, 'total' => $created + $updated];
        });
    }
}
