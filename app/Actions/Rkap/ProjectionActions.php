<?php

namespace App\Actions\Rkap;

use App\Models\RkapBudgetItem;
use App\Models\RkapBudgetItemProjection;
use App\Models\RkapBudgetItemProjectionCashOut;
use App\Models\RkapPeriod;
use App\Models\Setting;
use App\Models\User;
use App\Services\AnalyticsCacheService;
use App\Services\ProjectionAuditService;
use App\Support\RkapUploadHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProjectionActions
{
    /**
     * Save manual monthly or yearly projection + cash outs for one budget item.
     *
     * @param array<string, mixed> $payload
     */
    public function saveItemProjection(User $user, int $budgetItemId, array $payload): void
    {
        $status = Setting::get('rkap_projection_status', 'open');
        if (in_array($status, ['closed', 'close'], true)) {
            throw ValidationException::withMessages(['projection' => __('Penginputan dan perubahan data proyeksi saat ini sedang ditutup.')]);
        }

        $currentYear = (int) date('Y');
        $validPeriod = RkapPeriod::where('year', $currentYear)->where('status', 'finalized')->first();
        if (!$validPeriod) {
            throw ValidationException::withMessages([
                'period' => __('Proyeksi hanya dapat diinput untuk periode RKAP tahun ini (:year) dengan status Finalized.', ['year' => $currentYear]),
            ]);
        }

        $selectedItem = RkapBudgetItem::with(['projections', 'monthlies', 'realizations', 'workPlan.submission.period'])->findOrFail($budgetItemId);
        $inputMode = ($payload['input_mode'] ?? 'monthly') === 'yearly' ? 'yearly' : 'monthly';
        $notes = !empty($payload['notes']) ? (string) $payload['notes'] : null;
        $allowExceed = Setting::get('rkap_allow_projection_exceed_budget', '0') === '1';

        $oldMonthly = [];
        for ($m = 1; $m <= 12; $m++) {
            $existing = $selectedItem->projections->firstWhere('month', $m);
            $oldMonthly[$m] = $existing ? (float) $existing->amount : 0.0;
        }
        $oldTotal = (float) $selectedItem->projection;

        if ($inputMode === 'yearly') {
            $yearlyVal = isset($payload['yearly_projection']) && $payload['yearly_projection'] !== ''
                ? (float) $payload['yearly_projection']
                : 0.0;

            for ($m = 1; $m <= 12; $m++) {
                if ($validPeriod->isMonthClosed($m) && abs($yearlyVal - $oldTotal) > 0.01) {
                    throw ValidationException::withMessages([
                        'yearly_projection' => __('Tidak dapat mengubah proyeksi tahunan karena terdapat bulan pada periode ini yang telah ditutup.'),
                    ]);
                }
            }

            if (!$allowExceed && $yearlyVal > (float) $selectedItem->total_price) {
                throw ValidationException::withMessages([
                    'yearly_projection' => __('Total proyeksi tahunan melebihi total anggaran RKAP yang disetujui.'),
                ]);
            }

            DB::transaction(function () use ($selectedItem, $validPeriod, $user, $oldMonthly, $oldTotal, $yearlyVal, $notes) {
                $selectedItem->update(['projection' => $yearlyVal]);
                RkapBudgetItemProjection::where('rkap_budget_item_id', $selectedItem->id)->delete();

                ProjectionAuditService::logChange(
                    $selectedItem,
                    $validPeriod->id,
                    $user->id,
                    $oldMonthly,
                    $oldTotal,
                    array_fill(1, 12, 0.0),
                    $yearlyVal,
                    'manual',
                    null,
                    'yearly',
                    $notes
                );
            });
        } else {
            $editingProjections = $payload['monthly_projections'] ?? [];
            $editingCashOuts = $payload['monthly_cash_outs'] ?? [];
            $period = $selectedItem->workPlan?->submission?->period ?? $validPeriod;

            $totalProjections = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                $hasRealization = $selectedItem->realizations->where('month', $m)->count() > 0;
                $isClosed = $period->isMonthClosed($m);

                if ($hasRealization) {
                    $totalProjections += (float) $selectedItem->realizations->where('month', $m)->sum('amount');
                } elseif ($isClosed) {
                    $submittedVal = isset($editingProjections[$m]) && $editingProjections[$m] !== '' ? (float) $editingProjections[$m] : 0.0;
                    $existingAmount = (float) ($selectedItem->projections->firstWhere('month', $m)?->amount ?? 0.0);
                    if (abs($submittedVal - $existingAmount) > 0.01 && abs($submittedVal) > 0.01) {
                        throw ValidationException::withMessages([
                            "monthly_projections.{$m}" => "Proyeksi bulan {$m} tidak dapat diubah karena periode pengisian telah ditutup.",
                        ]);
                    }
                    $totalProjections += 0.0;
                } else {
                    $totalProjections += isset($editingProjections[$m]) && $editingProjections[$m] !== ''
                        ? (float) $editingProjections[$m]
                        : (float) ($selectedItem->monthlies->firstWhere('month', $m)?->amount ?? 0.0);
                }
            }

            if (!$allowExceed && $totalProjections > (float) $selectedItem->total_price) {
                throw ValidationException::withMessages([
                    'monthly_projections' => __('Total akumulasi proyeksi tidak boleh melebihi total anggaran RKAP yang disetujui.'),
                ]);
            }

            DB::transaction(function () use ($selectedItem, $validPeriod, $period, $user, $editingProjections, $editingCashOuts, $oldMonthly, $oldTotal, $notes) {
                $newMonthly = [];
                $currentMonth = (int) date('n');

                for ($m = 1; $m <= 12; $m++) {
                    $realizationAmount = (float) $selectedItem->realizations->where('month', $m)->sum('amount');
                    $hasRealization = $selectedItem->realizations->where('month', $m)->count() > 0;
                    $isClosed = $period->isMonthClosed($m);

                    if ($hasRealization) {
                        $amount = $realizationAmount;
                    } elseif ($isClosed) {
                        $amount = 0.0;
                    } else {
                        $amount = isset($editingProjections[$m]) && $editingProjections[$m] !== ''
                            ? (float) $editingProjections[$m]
                            : (float) ($selectedItem->monthlies->firstWhere('month', $m)?->amount ?? 0.0);
                    }

                    $newMonthly[$m] = $amount;

                    RkapBudgetItemProjection::updateOrCreate(
                        ['rkap_budget_item_id' => $selectedItem->id, 'month' => $m],
                        ['rkap_period_id' => $validPeriod->id, 'amount' => $amount, 'inputted_by' => $user->id]
                    );

                    if ($m >= $currentMonth && !$isClosed) {
                        $coAmount = isset($editingCashOuts[$m]) && $editingCashOuts[$m] !== '' ? (float) $editingCashOuts[$m] : 0.0;
                        RkapBudgetItemProjectionCashOut::updateOrCreate(
                            ['rkap_budget_item_id' => $selectedItem->id, 'month' => $m],
                            ['rkap_period_id' => $validPeriod->id, 'amount' => $coAmount, 'inputted_by' => $user->id]
                        );
                    }
                }

                $totalProj = (float) RkapBudgetItemProjection::where('rkap_budget_item_id', $selectedItem->id)->sum('amount');
                $selectedItem->update(['projection' => $totalProj]);

                ProjectionAuditService::logChange(
                    $selectedItem,
                    $validPeriod->id,
                    $user->id,
                    $oldMonthly,
                    $oldTotal,
                    $newMonthly,
                    $totalProj,
                    'manual',
                    null,
                    'monthly',
                    $notes
                );
            });
        }

        AnalyticsCacheService::flushPeriod($validPeriod->id);
    }

    /**
     * Validate and import bulk projection Excel/CSV upload.
     *
     * @return array{errors: list<string>, summary: array<string, int>}
     */
    public function bulkImport(User $user, int $periodId, UploadedFile $file): array
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $status = Setting::get('rkap_projection_status', 'open');
        if (in_array($status, ['closed', 'close'], true)) {
            return ['errors' => [__('Penginputan dan perubahan data proyeksi saat ini sedang ditutup.')], 'summary' => []];
        }

        $validPeriod = RkapPeriod::where('status', 'finalized')->find($periodId);
        if (!$validPeriod) {
            return ['errors' => [__('Proyeksi hanya dapat diunggah untuk periode RKAP dengan status Finalized.')], 'summary' => []];
        }

        $errors = [];
        $parsed = RkapUploadHelper::parseTabularFile($file->getRealPath(), $file->getClientOriginalExtension(), $errors);
        if (!empty($errors) || empty($parsed)) {
            return ['errors' => $errors ?: [__('File kosong atau tidak valid.')], 'summary' => []];
        }

        [$headers, $dataRows] = $parsed;
        $required = ['budget_item_id', 'yearly', 'm1', 'm2', 'm3', 'm4', 'm5', 'm6', 'm7', 'm8', 'm9', 'm10', 'm11', 'm12'];
        $missing = array_values(array_diff($required, $headers));
        if (!empty($missing)) {
            return ['errors' => ['Kolom wajib tidak ditemukan: ' . implode(', ', $missing)], 'summary' => []];
        }

        $rows = RkapUploadHelper::normalizeBudgetItemRows($headers, $dataRows);
        $validBiIds = RkapBudgetItem::whereHas('workPlan.submission', fn ($q) => $q->where('rkap_period_id', $periodId)->where('status', 'approved'))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();

        $biIds = array_values(array_filter(array_map(fn ($r) => !empty($r['budget_item_id']) ? (int) $r['budget_item_id'] : null, $rows)));
        $budgetItems = RkapBudgetItem::with(['projections'])->whereIn('id', $biIds)->get()->keyBy('id');
        $allowExceed = Setting::get('rkap_allow_projection_exceed_budget', '0') === '1';

        foreach ($rows as $row) {
            $rowNo = $row['_row_number'];
            $biId = $row['budget_item_id'] ?? null;
            if ($biId === null || $biId === '') {
                $errors[] = "Baris {$rowNo}: kolom budget_item_id wajib diisi.";
                continue;
            }
            $biIdInt = (int) $biId;
            if (!in_array($biIdInt, $validBiIds, true) || !isset($budgetItems[$biIdInt])) {
                $errors[] = "Baris {$rowNo}: budget_item_id {$biId} tidak ditemukan atau tidak termasuk dalam periode yang dipilih.";
                continue;
            }

            $bi = $budgetItems[$biIdInt];
            $totalBudget = (float) $bi->total_price;
            $hasMonthly = false;
            $monthlySum = 0.0;
            $rowErr = false;

            for ($m = 1; $m <= 12; $m++) {
                $valStr = (string) ($row["m{$m}"] ?? '0');
                if (!is_numeric(str_replace([' ', ','], '', $valStr)) && $valStr !== '') {
                    $errors[] = "Baris {$rowNo}: kolom m{$m} harus berupa angka.";
                    $rowErr = true;
                    continue;
                }
                $valFloat = RkapUploadHelper::sanitizeAmount($valStr);
                if (abs($valFloat) > 0.001) {
                    $hasMonthly = true;
                }
                $monthlySum += $valFloat;
            }
            if ($rowErr) {
                continue;
            }

            $yearlyValStr = (string) ($row['yearly'] ?? '0');
            if (!is_numeric(str_replace([' ', ','], '', $yearlyValStr)) && $yearlyValStr !== '') {
                $errors[] = "Baris {$rowNo}: kolom yearly harus berupa angka.";
                continue;
            }
            $yearlyVal = RkapUploadHelper::sanitizeAmount($yearlyValStr);

            $dbHasMonthly = $bi->projections->count() > 0;
            $dbHasYearly = (float) $bi->projection > 0 && !$dbHasMonthly;

            if ($hasMonthly) {
                if ($dbHasYearly) {
                    $errors[] = "Baris {$rowNo}: Tidak dapat mengisi proyeksi bulanan karena item ini sudah diatur dengan proyeksi tahunan.";
                    continue;
                }
                if (!$allowExceed && $monthlySum > $totalBudget) {
                    $errors[] = "Baris {$rowNo}: Total akumulasi proyeksi bulanan melebihi total anggaran RKAP yang disetujui.";
                    continue;
                }
                if (abs($yearlyVal) > 0.001 && abs($yearlyVal - $monthlySum) > 0.01) {
                    $errors[] = "Baris {$rowNo}: Nilai kolom yearly harus sama dengan total akumulasi bulanan.";
                    continue;
                }
                for ($m = 1; $m <= 12; $m++) {
                    if ($validPeriod->isMonthClosed($m)) {
                        $valFloat = RkapUploadHelper::sanitizeAmount((string) ($row["m{$m}"] ?? '0'));
                        $existingAmount = (float) ($bi->projections->firstWhere('month', $m)?->amount ?? 0.0);
                        if (abs($valFloat - $existingAmount) > 0.01) {
                            $errors[] = "Baris {$rowNo}: proyeksi bulan {$m} (" . RkapUploadHelper::monthName($m) . ') tidak dapat diubah karena periode telah ditutup.';
                        }
                    }
                }
            } else {
                if (!$allowExceed && $yearlyVal > $totalBudget) {
                    $errors[] = "Baris {$rowNo}: Total proyeksi tahunan melebihi total anggaran RKAP yang disetujui.";
                    continue;
                }
                if (abs($yearlyVal) > 0.001 && $dbHasMonthly) {
                    $errors[] = "Baris {$rowNo}: Tidak dapat mengisi proyeksi tahunan karena item ini sudah diatur dengan proyeksi bulanan.";
                }
            }
        }

        if (!empty($errors)) {
            return ['errors' => $errors, 'summary' => []];
        }

        $batchId = (string) Str::uuid();
        $updated = 0;

        DB::transaction(function () use ($rows, $budgetItems, $validPeriod, $periodId, $user, $batchId, &$updated) {
            foreach ($rows as $row) {
                $biId = (int) $row['budget_item_id'];
                $bi = $budgetItems[$biId] ?? null;
                if (!$bi) {
                    continue;
                }

                $oldMonthly = [];
                $hasMonthly = false;
                for ($m = 1; $m <= 12; $m++) {
                    $oldMonthly[$m] = (float) ($bi->projections->firstWhere('month', $m)?->amount ?? 0.0);
                    if (abs(RkapUploadHelper::sanitizeAmount((string) ($row["m{$m}"] ?? '0'))) > 0.001) {
                        $hasMonthly = true;
                    }
                }
                $oldTotal = (float) $bi->projection;
                $newMonthly = [];

                if ($hasMonthly) {
                    for ($m = 1; $m <= 12; $m++) {
                        if ($validPeriod->isMonthClosed($m)) {
                            $newMonthly[$m] = $oldMonthly[$m];
                            continue;
                        }
                        $amount = RkapUploadHelper::sanitizeAmount((string) ($row["m{$m}"] ?? '0'));
                        $newMonthly[$m] = $amount;
                        RkapBudgetItemProjection::updateOrCreate(
                            ['rkap_budget_item_id' => $biId, 'month' => $m],
                            ['rkap_period_id' => $periodId, 'amount' => $amount, 'inputted_by' => $user->id]
                        );
                    }
                    $newTotal = (float) RkapBudgetItemProjection::where('rkap_budget_item_id', $biId)->sum('amount');
                    $bi->update(['projection' => $newTotal]);
                } else {
                    $newTotal = RkapUploadHelper::sanitizeAmount((string) ($row['yearly'] ?? '0'));
                    $bi->update(['projection' => $newTotal]);
                    RkapBudgetItemProjection::where('rkap_budget_item_id', $biId)->delete();
                    $newMonthly = array_fill(1, 12, 0.0);
                }

                ProjectionAuditService::logChange(
                    $bi,
                    $periodId,
                    $user->id,
                    $oldMonthly,
                    $oldTotal,
                    $newMonthly,
                    $newTotal,
                    'bulk_upload',
                    $batchId,
                    $hasMonthly ? 'monthly' : 'yearly',
                    'Upload Massal Excel'
                );
                $updated++;
            }
        });

        AnalyticsCacheService::flushPeriod($periodId);

        return ['errors' => [], 'summary' => ['updated' => $updated]];
    }
}
