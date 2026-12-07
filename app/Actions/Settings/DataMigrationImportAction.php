<?php

namespace App\Actions\Settings;

use App\Models\Activity;
use App\Models\Bureau;
use App\Models\Coa;
use App\Models\RkapBudgetItem;
use App\Models\RkapBudgetItemCashOut;
use App\Models\RkapBudgetItemMonthly;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\RkapWorkPlan;
use App\Models\User;
use App\Models\WorkPlan;
use App\Support\RkapUploadHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DataMigrationImportAction
{
    private array $rkapPeriodCache = [];
    private array $workPlanCache = [];
    private array $activityCache = [];
    private array $coaCache = [];
    private array $bureauCache = [];
    private array $workPlanModels = [];
    private array $activityModels = [];
    private array $coaModels = [];
    private array $userCache = [];

    private const REQUIRED_COLUMNS = [
        'submission_key',
        'title',
        'bureau_code',
        'created_by',
        'work_plan_key',
        'work_plan_code',
        'budget_item_key',
        'coa_code',
        'bi_quantity',
        'unit_price',
    ];

    /**
     * Validate and import RKAP migration Excel/CSV file.
     *
     * @return array{ok: bool, errors: array<int, string>, summary: array<string, int>}
     */
    public function execute(UploadedFile $file, ?int $performedBy = null): array
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '1024M');

        $this->resetCaches();

        try {
            $parsed = RkapUploadHelper::parseTabularFile(
                $file->getRealPath(),
                $file->getClientOriginalExtension()
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'errors' => ['Gagal membaca file: ' . $e->getMessage()], 'summary' => []];
        }

        if (empty($parsed) || count($parsed) < 2) {
            return ['ok' => false, 'errors' => ['File kosong atau tidak valid.'], 'summary' => []];
        }

        [$headers, $dataRows] = $parsed;
        $headers = array_map(static fn ($h) => trim((string) $h), $headers);

        $missingColumns = array_values(array_diff(self::REQUIRED_COLUMNS, $headers));
        if (!empty($missingColumns)) {
            return [
                'ok' => false,
                'errors' => ['Kolom wajib tidak ditemukan: ' . implode(', ', $missingColumns)],
                'summary' => [],
            ];
        }

        $normalizedRows = $this->normalizeRows($headers, $dataRows);
        $errors = $this->validateRows($normalizedRows);

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'summary' => []];
        }

        $summary = $this->importRows($normalizedRows, $performedBy);

        return ['ok' => true, 'errors' => [], 'summary' => $summary];
    }

    private function resetCaches(): void
    {
        $this->rkapPeriodCache = [];
        $this->workPlanCache = [];
        $this->activityCache = [];
        $this->coaCache = [];
        $this->bureauCache = [];
        $this->workPlanModels = [];
        $this->activityModels = [];
        $this->coaModels = [];
        $this->userCache = [];
    }

    private function normalizeRows(array $headers, array $rows): array
    {
        $normalized = [];
        foreach ($rows as $index => $row) {
            $assoc = [];
            foreach ($headers as $i => $header) {
                $assoc[$header] = isset($row[$i]) ? trim((string) $row[$i]) : null;
            }
            $assoc['_row_number'] = $index + 2;
            $normalized[] = $assoc;
        }

        return $normalized;
    }

    private function validateRows(array $rows): array
    {
        $errors = [];
        foreach ($rows as $row) {
            $rowNo = $row['_row_number'];

            foreach (self::REQUIRED_COLUMNS as $col) {
                if (!isset($row[$col]) || $row[$col] === '') {
                    $errors[] = "Baris {$rowNo}: kolom {$col} wajib diisi.";
                }
            }

            if (!$this->resolveRkapPeriodId($row['title'] ?? null)) {
                $errors[] = "Baris {$rowNo}: title (RKAP Period) tidak ditemukan.";
            }
            if (!$this->resolveBureauId($row['bureau_code'] ?? null)) {
                $errors[] = "Baris {$rowNo}: bureau_code tidak ditemukan.";
            }
            if (!$this->existsUser($row['created_by'] ?? null)) {
                $errors[] = "Baris {$rowNo}: created_by (user) tidak ditemukan.";
            }
            if (!$this->resolveWorkPlanId($row['work_plan_code'] ?? null)) {
                $errors[] = "Baris {$rowNo}: work_plan_code tidak ditemukan.";
            }
            if (!empty($row['activity_code']) && !$this->resolveActivityId($row['activity_code'])) {
                $errors[] = "Baris {$rowNo}: activity_code tidak ditemukan.";
            }
            if (!$this->resolveCoaId($row['coa_code'] ?? null)) {
                $errors[] = "Baris {$rowNo}: coa_code tidak ditemukan.";
            }

            $qty = (float) ($row['bi_quantity'] ?? 0);
            $unitPrice = (float) ($row['unit_price'] ?? 0);
            $total = $qty * $unitPrice;

            if ($qty <= 0) {
                $errors[] = "Baris {$rowNo}: bi_quantity harus lebih besar dari 0.";
            }
            if ($unitPrice < 0) {
                $errors[] = "Baris {$rowNo}: unit_price tidak boleh negatif.";
            }

            $monthlyTotal = 0.0;
            $cashOutTotal = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                $monthlyTotal += (float) ($row["m{$m}"] ?? 0);
                $cashOutTotal += (float) ($row["co{$m}"] ?? 0);
            }

            if (abs($monthlyTotal - $total) > 0.01) {
                $errors[] = "Baris {$rowNo}: total distribusi bulanan (m1..m12) harus sama dengan total item.";
            }
            if ($cashOutTotal <= 0) {
                $errors[] = "Baris {$rowNo}: total cash out (co1..co12) harus > 0.";
            }
            if ($cashOutTotal - $total > 0.01) {
                $errors[] = "Baris {$rowNo}: total cash out (co1..co12) tidak boleh melebihi total item.";
            }
        }

        return $errors;
    }

    private function importRows(array $rows, ?int $performedBy): array
    {
        return DB::transaction(function () use ($rows, $performedBy): array {
            $submissionMap = [];
            $workPlanMap = [];
            $budgetItemMap = [];
            $dirtyBudgetItems = [];
            $monthlyUpdates = [];
            $cashOutUpdates = [];

            $createdSubmissions = 0;
            $createdWorkPlans = 0;
            $createdBudgetItems = 0;
            $createdMonthlies = 0;
            $createdCashOuts = 0;

            foreach ($rows as $row) {
                $periodId = $this->resolveRkapPeriodId($row['title']);
                $bureauId = $this->resolveBureauId($row['bureau_code']);
                $compositeSubmissionKey = $row['submission_key'] . '::' . $periodId . '::' . $bureauId;

                if (!isset($submissionMap[$compositeSubmissionKey])) {
                    $submission = RkapSubmission::firstOrCreate(
                        ['rkap_period_id' => $periodId, 'bureau_id' => $bureauId],
                        [
                            'created_by' => (int) $row['created_by'],
                            'status' => ($row['status'] ?? null) ?: 'draft',
                            'current_version' => (int) (($row['current_version'] ?? null) ?: 1),
                            'notes' => ($row['notes'] ?? null) ?: null,
                        ]
                    );
                    $submissionMap[$compositeSubmissionKey] = $submission;
                    if ($submission->wasRecentlyCreated) {
                        $createdSubmissions++;
                    }
                }

                $submission = $submissionMap[$compositeSubmissionKey];
                $wpId = $this->resolveWorkPlanId($row['work_plan_code']);
                $actId = !empty($row['activity_code']) ? $this->resolveActivityId($row['activity_code']) : null;
                $compositeWpKey = $compositeSubmissionKey . '::' . $wpId . '::' . ($actId ?? 'null');

                if (!isset($workPlanMap[$compositeWpKey])) {
                    $workPlan = RkapWorkPlan::where('rkap_submission_id', $submission->id)
                        ->where('work_plan_id', $wpId)
                        ->where('activity_id', $actId)
                        ->first();

                    if (!$workPlan) {
                        $masterWorkPlan = $wpId ? ($this->workPlanModels[$wpId] ?? WorkPlan::withTrashed()->find($wpId)) : null;
                        $masterActivity = $actId ? ($this->activityModels[$actId] ?? Activity::withTrashed()->find($actId)) : null;

                        $workPlan = RkapWorkPlan::create([
                            'rkap_submission_id' => $submission->id,
                            'work_plan_id' => $wpId,
                            'activity_id' => $actId,
                            'program_code' => $masterActivity?->code ?? $masterWorkPlan?->code ?? '-',
                            'program_name' => $masterActivity?->title ?? $masterWorkPlan?->title ?? 'Tanpa Nama',
                            'description' => ($row['wp_description'] ?? null) ?: null,
                            'output_target' => ($row['output_target'] ?? null) ?: null,
                            'unit' => ($row['wp_unit'] ?? null) ?: null,
                            'quantity' => (int) (($row['wp_quantity'] ?? null) ?: 1),
                            'sort_order' => (int) (($row['sort_order'] ?? null) ?: 0),
                        ]);
                        $createdWorkPlans++;
                    }
                    $workPlanMap[$compositeWpKey] = $workPlan;
                }

                $workPlan = $workPlanMap[$compositeWpKey];
                $coaId = $this->resolveCoaId($row['coa_code']);
                $coa = $coaId ? ($this->coaModels[$coaId] ?? Coa::withTrashed()->find($coaId)) : null;
                $compositeBiKey = $compositeWpKey . '::' . $coaId;

                if (!isset($budgetItemMap[$compositeBiKey])) {
                    $budgetItem = RkapBudgetItem::with(['monthlies', 'cashOuts'])
                        ->where('rkap_work_plan_id', $workPlan->id)
                        ->where('account_code', $coa?->code)
                        ->first();

                    if (!$budgetItem) {
                        $budgetItem = RkapBudgetItem::create([
                            'rkap_work_plan_id' => $workPlan->id,
                            'account_code' => $coa?->code,
                            'description' => $coa?->title ?? '',
                            'unit' => ($row['bi_unit'] ?? null) ?: null,
                            'quantity' => (float) $row['bi_quantity'],
                            'unit_price' => (float) $row['unit_price'],
                            'remarks' => ($row['remarks'] ?? null) ?: null,
                        ]);
                        $createdBudgetItems++;
                    }
                    $budgetItemMap[$compositeBiKey] = $budgetItem;
                } else {
                    $budgetItem = $budgetItemMap[$compositeBiKey];
                    $newQty = $budgetItem->quantity + (float) $row['bi_quantity'];
                    $newTotal = ($budgetItem->quantity * $budgetItem->unit_price) + ((float) $row['bi_quantity'] * (float) $row['unit_price']);
                    $budgetItem->quantity = $newQty;
                    $budgetItem->unit_price = $newQty > 0 ? ($newTotal / $newQty) : 0.00;
                    if (!empty($row['remarks']) && $row['remarks'] !== $budgetItem->remarks) {
                        $budgetItem->remarks = $budgetItem->remarks ? $budgetItem->remarks . '; ' . $row['remarks'] : $row['remarks'];
                    }
                    $dirtyBudgetItems[$budgetItem->id] = $budgetItem;
                }

                for ($m = 1; $m <= 12; $m++) {
                    $mAmount = (float) ($row["m{$m}"] ?? 0);
                    if ($mAmount > 0) {
                        $monthlyUpdates[$budgetItem->id][$m] = ($monthlyUpdates[$budgetItem->id][$m] ?? 0.0) + $mAmount;
                    }
                    $coAmount = (float) ($row["co{$m}"] ?? 0);
                    if ($coAmount > 0) {
                        $cashOutUpdates[$budgetItem->id][$m] = ($cashOutUpdates[$budgetItem->id][$m] ?? 0.0) + $coAmount;
                    }
                }
            }

            foreach ($dirtyBudgetItems as $dirtyItem) {
                $dirtyItem->save();
            }

            $allBudgetItemIds = collect($budgetItemMap)->pluck('id')->filter()->unique()->all();
            $createdMonthlies = $this->upsertDistribution(
                RkapBudgetItemMonthly::class,
                $monthlyUpdates,
                $allBudgetItemIds
            );
            $createdCashOuts = $this->upsertDistribution(
                RkapBudgetItemCashOut::class,
                $cashOutUpdates,
                $allBudgetItemIds
            );

            foreach ($submissionMap as $submission) {
                $submission->calculateTotalBudget();
            }

            $summary = [
                'submissions' => $createdSubmissions,
                'work_plans' => $createdWorkPlans,
                'budget_items' => $createdBudgetItems,
                'monthlies' => $createdMonthlies,
                'cash_outs' => $createdCashOuts,
            ];

            Log::info('Data migration import successful', array_merge(['user_id' => $performedBy], $summary));

            return $summary;
        });
    }

    private function upsertDistribution(string $modelClass, array $updates, array $budgetItemIds): int
    {
        $existing = !empty($budgetItemIds)
            ? $modelClass::whereIn('rkap_budget_item_id', $budgetItemIds)->get()->groupBy('rkap_budget_item_id')
            : collect();

        $toInsert = [];
        $created = 0;
        $now = now();

        foreach ($updates as $budgetItemId => $months) {
            $existingRows = $existing->get($budgetItemId) ?? collect();
            foreach ($months as $month => $amount) {
                $record = $existingRows->firstWhere('month', $month);
                if ($record) {
                    $newAmount = $record->amount + $amount;
                    if (abs($record->amount - $newAmount) > 0.01) {
                        $record->update(['amount' => $newAmount]);
                    }
                } else {
                    $toInsert[] = [
                        'rkap_budget_item_id' => $budgetItemId,
                        'month' => $month,
                        'amount' => $amount,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $created++;
                }
            }
        }

        foreach (array_chunk($toInsert, 500) as $chunk) {
            $modelClass::insert($chunk);
        }

        return $created;
    }

    private function resolveBureauId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }
        if (!array_key_exists($code, $this->bureauCache)) {
            $this->bureauCache[$code] = Bureau::where('code', $code)->value('id');
        }

        return $this->bureauCache[$code];
    }

    private function resolveRkapPeriodId(?string $title): ?int
    {
        if ($title === null || $title === '') {
            return null;
        }
        if (!array_key_exists($title, $this->rkapPeriodCache)) {
            $this->rkapPeriodCache[$title] = RkapPeriod::where('title', $title)->value('id');
        }

        return $this->rkapPeriodCache[$title];
    }

    private function resolveWorkPlanId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }
        if (!array_key_exists($code, $this->workPlanCache)) {
            $wp = WorkPlan::withTrashed()->where('code', $code)->first();
            $this->workPlanCache[$code] = $wp?->id;
            if ($wp) {
                $this->workPlanModels[$wp->id] = $wp;
            }
        }

        return $this->workPlanCache[$code];
    }

    private function resolveActivityId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }
        if (!array_key_exists($code, $this->activityCache)) {
            $act = Activity::withTrashed()->where('code', $code)->first();
            $this->activityCache[$code] = $act?->id;
            if ($act) {
                $this->activityModels[$act->id] = $act;
            }
        }

        return $this->activityCache[$code];
    }

    private function resolveCoaId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }
        if (!array_key_exists($code, $this->coaCache)) {
            $coa = Coa::withTrashed()->where('code', $code)->first();
            $this->coaCache[$code] = $coa?->id;
            if ($coa) {
                $this->coaModels[$coa->id] = $coa;
            }
        }

        return $this->coaCache[$code];
    }

    private function existsUser($id): bool
    {
        if ($id === null || $id === '') {
            return false;
        }
        $id = (int) $id;
        if (!array_key_exists($id, $this->userCache)) {
            $this->userCache[$id] = User::whereKey($id)->exists();
        }

        return $this->userCache[$id];
    }
}
