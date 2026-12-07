<?php

namespace App\Actions\Rkap;

use App\Models\Activity;
use App\Models\Coa;
use App\Models\RkapActivityFile;
use App\Models\RkapBudgetItem;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\RkapWorkPlan;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkPlan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SaveRkapSubmissionAction
{
    private const BULK_REQUIRED_COLUMNS = ['work_plan_code', 'activity_code', 'coa_code', 'quantity', 'unit_price'];

    private const BULK_ALL_COLUMNS = [
        'work_plan_code', 'work_plan_name', 'activity_code', 'activity_name', 'coa_code', 'coa_name',
        'unit', 'quantity', 'unit_2', 'quantity_2', 'unit_price', 'remarks',
        'm1', 'm2', 'm3', 'm4', 'm5', 'm6', 'm7', 'm8', 'm9', 'm10', 'm11', 'm12',
        'co1', 'co2', 'co3', 'co4', 'co5', 'co6', 'co7', 'co8', 'co9', 'co10', 'co11', 'co12',
    ];

    /**
     * Save draft or submit for review.
     *
     * @param array<string, mixed> $payload
     */
    public function execute(User $user, array $payload, bool $submitForReview): RkapSubmission
    {
        $periodId = (int) $payload['period_id'];
        $submissionId = !empty($payload['submission_id']) ? (int) $payload['submission_id'] : null;
        $period = RkapPeriod::findOrFail($periodId);

        if (Setting::get('rkap_submission_status', 'open') === 'closed' || !$period->isOpen()) {
            throw ValidationException::withMessages([
                'submission' => __('Pengisian usulan RKAP sedang ditutup atau periode tidak dalam status Open.'),
            ]);
        }

        $userUnit = $user->resolvedOrganizationUnit();

        if ($submissionId) {
            $existing = RkapSubmission::findOrFail($submissionId);
            if (!$existing->canBeEditedBy($user)) {
                abort(403, __('Anda tidak memiliki akses untuk mengedit pengajuan ini.'));
            }
        } elseif (!$user->bureau_id && (!$userUnit || !$userUnit->level?->can_submit_rkap)) {
            abort(403, __('Unit organisasi Anda tidak memiliki hak untuk membuat pengajuan RKAP.'));
        }

        $workPlans = $payload['workPlans'] ?? [];
        $notes = (string) ($payload['notes'] ?? '');

        $this->validateForm($user, $workPlans, $submitForReview);

        return DB::transaction(function () use ($user, $userUnit, $periodId, $submissionId, $notes, $workPlans, $submitForReview) {
            $data = [
                'rkap_period_id' => $periodId,
                'organization_unit_id' => $userUnit?->id,
                'bureau_id' => $user->bureau_id ?: ($userUnit?->legacy_type === 'bureau' ? $userUnit->legacy_id : null),
                'created_by' => $user->id,
                'notes' => $notes !== '' ? $notes : null,
            ];

            if (!$submissionId) {
                $data['status'] = 'draft';
            }

            $submission = RkapSubmission::updateOrCreate(
                ['id' => $submissionId],
                $data
            );

            $coaIds = [];
            $activityIds = [];
            $wpIds = [];
            $rkapWpIds = [];
            foreach ($workPlans as $wpGroup) {
                if (!empty($wpGroup['work_plan_id'])) {
                    $wpIds[] = (int) $wpGroup['work_plan_id'];
                }
                foreach ($wpGroup['activities'] ?? [] as $actData) {
                    if (!empty($actData['id'])) {
                        $rkapWpIds[] = (int) $actData['id'];
                    }
                    if (!empty($actData['activity_id'])) {
                        $activityIds[] = (int) $actData['activity_id'];
                    }
                    foreach ($actData['budget_items'] ?? [] as $biData) {
                        if (!empty($biData['coa_id'])) {
                            $coaIds[] = (int) $biData['coa_id'];
                        }
                    }
                }
            }

            $coasMap = Coa::whereIn('id', array_unique($coaIds))->get()->keyBy('id');
            $activitiesMap = Activity::whereIn('id', array_unique($activityIds))->get()->keyBy('id');
            $workPlansMap = WorkPlan::whereIn('id', array_unique($wpIds))->get()->keyBy('id');
            $rkapWorkPlansMap = RkapWorkPlan::whereIn('id', array_unique($rkapWpIds))->get()->keyBy('id');

            $toDelete = $submission->workPlans()
                ->whereNotIn('id', $rkapWpIds)
                ->where('approval_status', '!=', 'approved')
                ->get();

            foreach ($toDelete as $wpToDelete) {
                if ($wpToDelete->isLockedForTransfer()) {
                    throw ValidationException::withMessages([
                        'submission' => "Program kerja/kegiatan '{$wpToDelete->program_name}' sedang dalam proses transfer dan tidak dapat dihapus.",
                    ]);
                }
            }

            $submission->workPlans()->whereNotIn('id', $rkapWpIds)->where('approval_status', '!=', 'approved')->delete();

            $sortIdx = 0;
            $now = now();
            $userId = $user->id;

            foreach ($workPlans as $wpGroup) {
                $workPlanId = $wpGroup['work_plan_id'] ?? null;

                foreach ($wpGroup['activities'] ?? [] as $actData) {
                    if (!empty($actData['id'])) {
                        $dbWp = $rkapWorkPlansMap->get($actData['id']);
                        if ($dbWp) {
                            if ($dbWp->isLockedForTransfer()) {
                                throw ValidationException::withMessages([
                                    'submission' => "Program kerja/kegiatan '{$dbWp->program_name}' sedang dalam proses transfer dan tidak dapat diubah.",
                                ]);
                            }
                            if ($dbWp->approval_status === 'approved') {
                                $sortIdx++;
                                continue;
                            }
                        }
                    }

                    $programName = !empty($actData['activity_id'])
                        ? $activitiesMap->get($actData['activity_id'])?->title
                        : null;
                    if (!$programName && !empty($workPlanId)) {
                        $programName = $workPlansMap->get($workPlanId)?->title;
                    }

                    $workPlan = RkapWorkPlan::updateOrCreate(
                        ['id' => $actData['id'] ?? null],
                        [
                            'rkap_submission_id' => $submission->id,
                            'work_plan_id' => $workPlanId ?: null,
                            'activity_id' => $actData['activity_id'] ?: null,
                            'program_name' => $programName,
                            'description' => !empty($actData['description']) ? $actData['description'] : null,
                            'output_target' => !empty($actData['output_target']) ? $actData['output_target'] : null,
                            'unit' => !empty($actData['unit']) ? $actData['unit'] : null,
                            'quantity' => $actData['quantity'] ?? 1,
                            'sort_order' => $sortIdx++,
                            'is_past_period_payment' => (bool) ($actData['is_past_period_payment'] ?? false),
                            'past_period_id' => ($actData['is_past_period_payment'] ?? false)
                                ? ($actData['past_period_id'] ?: null)
                                : null,
                        ]
                    );

                    foreach (($actData['files_to_delete'] ?? []) as $fileId) {
                        $fileModel = RkapActivityFile::find($fileId);
                        if ($fileModel) {
                            Storage::delete($fileModel->file_path);
                            $fileModel->delete();
                        }
                    }

                    foreach (($actData['uploaded_files'] ?? []) as $fData) {
                        if (empty($fData['id']) && !empty($fData['file_path'])) {
                            $workPlan->activityFiles()->create([
                                'file_name' => $fData['file_name'],
                                'original_name' => $fData['original_name'],
                                'file_path' => $fData['file_path'],
                                'file_type' => $fData['file_type'],
                                'file_size' => $fData['file_size'],
                            ]);
                        }
                    }

                    $existingBiIds = collect($actData['budget_items'] ?? [])->pluck('id')->filter()->all();
                    $workPlan->budgetItems()->whereNotIn('id', $existingBiIds)->delete();

                    $touchedBiIds = [];
                    $monthlyRows = [];
                    $cashOutRows = [];
                    $realizationRows = [];

                    foreach ($actData['budget_items'] ?? [] as $biData) {
                        $coa = $coasMap->get($biData['coa_id'] ?? null);
                        $budgetItem = RkapBudgetItem::updateOrCreate(
                            ['id' => $biData['id'] ?? null],
                            [
                                'rkap_work_plan_id' => $workPlan->id,
                                'account_code' => $coa?->code,
                                'description' => $coa?->title ?? '',
                                'unit' => !empty($biData['unit']) ? $biData['unit'] : null,
                                'quantity' => $biData['quantity'] ?? 1,
                                'unit_2' => !empty($biData['unit_2']) ? $biData['unit_2'] : null,
                                'quantity_2' => isset($biData['quantity_2']) && $biData['quantity_2'] !== '' && $biData['quantity_2'] !== null ? (float) $biData['quantity_2'] : null,
                                'unit_price' => $biData['unit_price'] ?? 0,
                                'remarks' => !empty($biData['remarks']) ? $biData['remarks'] : null,
                                'flow_direction' => $biData['flow_direction'] ?? 'OUT',
                                'difference_group_id' => $biData['difference_group_id'] ?? null,
                                'is_gain' => isset($biData['is_gain']) ? (bool) $biData['is_gain'] : true,
                            ]
                        );

                        $touchedBiIds[] = $budgetItem->id;

                        $seenMonths = [];
                        foreach (($biData['monthly_distribution'] ?? []) as $month => $amount) {
                            $m = (int) $month;
                            if ((float) $amount > 0 && !isset($seenMonths[$m])) {
                                $seenMonths[$m] = true;
                                $monthlyRows[] = [
                                    'rkap_budget_item_id' => $budgetItem->id,
                                    'month' => $m,
                                    'amount' => (float) $amount,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
                        }

                        $seenCashOuts = [];
                        foreach (($biData['cash_out_distribution'] ?? []) as $month => $amount) {
                            $m = (int) $month;
                            if ((float) $amount > 0 && !isset($seenCashOuts[$m])) {
                                $seenCashOuts[$m] = true;
                                $cashOutRows[] = [
                                    'rkap_budget_item_id' => $budgetItem->id,
                                    'month' => $m,
                                    'amount' => (float) $amount,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
                        }

                        $seenRealizations = [];
                        foreach (($biData['realization_distribution'] ?? []) as $month => $amount) {
                            if ((float) $amount >= 0) {
                                $m = (int) $month;
                                $seenRealizations[$m] = [
                                    'rkap_budget_item_id' => $budgetItem->id,
                                    'rkap_period_id' => $periodId,
                                    'month' => $m,
                                    'amount' => (float) $amount,
                                    'uploaded_by' => $userId,
                                    'uploaded_at' => $now,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
                        }
                        foreach ($seenRealizations as $rRow) {
                            $realizationRows[] = $rRow;
                        }
                    }

                    if (!empty($touchedBiIds)) {
                        DB::table('rkap_budget_item_monthlies')->whereIn('rkap_budget_item_id', $touchedBiIds)->delete();
                        foreach (array_chunk($monthlyRows, 500) as $chunk) {
                            DB::table('rkap_budget_item_monthlies')->insert($chunk);
                        }

                        DB::table('rkap_budget_item_cash_outs')->whereIn('rkap_budget_item_id', $touchedBiIds)->delete();
                        foreach (array_chunk($cashOutRows, 500) as $chunk) {
                            DB::table('rkap_budget_item_cash_outs')->insert($chunk);
                        }

                        DB::table('rkap_budget_item_realizations')
                            ->whereIn('rkap_budget_item_id', $touchedBiIds)
                            ->where('rkap_period_id', $periodId)
                            ->delete();
                        foreach (array_chunk($realizationRows, 500) as $chunk) {
                            DB::table('rkap_budget_item_realizations')->insert($chunk);
                        }
                    }
                }
            }

            $submission->calculateTotalBudget();
            $fresh = $submission->fresh(['workPlans']);

            if ($submitForReview) {
                foreach ($fresh->workPlans as $wp) {
                    if ($wp->approval_status === 'rejected') {
                        $wp->update(['approval_status' => 'pending']);
                    }
                }
                if ($fresh->status === 'draft') {
                    $fresh->submit();
                }
            }

            return $fresh->fresh();
        });
    }

    /**
     * Store a temporary reference file upload and return metadata.
     *
     * @return array<string, mixed>
     */
    public function storeReferenceFile(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $randomName = Str::random(40) . '.' . $extension;
        $filePath = $file->storeAs('rkap_files', $randomName);

        if (!$filePath) {
            throw ValidationException::withMessages([
                'referenceFile' => __('Gagal mengupload file referensi. Silakan coba lagi.'),
            ]);
        }

        return [
            'id' => null,
            'file_name' => $randomName,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
            'file_type' => $extension,
            'file_size' => (int) $file->getSize(),
        ];
    }

    /**
     * Duplicate an existing bureau submission into a new open period.
     */
    public function duplicate(User $user, int $sourceSubmissionId, int $destinationPeriodId): RkapSubmission
    {
        if (!$user->bureau_id) {
            throw ValidationException::withMessages([
                'bureau' => __('Anda harus terasosiasi dengan Biro untuk menduplikasi pengajuan.'),
            ]);
        }

        $destinationPeriod = RkapPeriod::findOrFail($destinationPeriodId);
        if (!$destinationPeriod->isOpen()) {
            throw ValidationException::withMessages([
                'destination_period_id' => __('Periode tujuan harus berstatus Open.'),
            ]);
        }

        $sourceSubmission = RkapSubmission::with('period', 'workPlans.budgetItems.monthlies', 'workPlans.budgetItems.cashOuts')
            ->findOrFail($sourceSubmissionId);

        if ((int) $sourceSubmission->bureau_id !== (int) $user->bureau_id) {
            throw ValidationException::withMessages([
                'source_submission_id' => __('Anda hanya dapat menduplikasi pengajuan milik Biro Anda.'),
            ]);
        }

        if ((int) $sourceSubmission->rkap_period_id === (int) $destinationPeriod->id) {
            throw ValidationException::withMessages([
                'source_submission_id' => __('Tidak dapat menduplikasi ke periode yang sama.'),
            ]);
        }

        $alreadyExists = RkapSubmission::where('rkap_period_id', $destinationPeriod->id)
            ->where('bureau_id', $user->bureau_id)
            ->exists();
        if ($alreadyExists) {
            throw ValidationException::withMessages([
                'destination_period_id' => __('Biro Anda sudah memiliki pengajuan untuk periode tersebut.'),
            ]);
        }

        return DB::transaction(function () use ($sourceSubmission, $destinationPeriod, $user) {
            $newSubmission = RkapSubmission::create([
                'rkap_period_id' => $destinationPeriod->id,
                'bureau_id' => $user->bureau_id,
                'created_by' => $user->id,
                'current_version' => 1,
                'status' => 'draft',
                'total_budget' => 0,
                'notes' => 'Duplikasi dari periode: ' . ($sourceSubmission->period?->title ?? '-'),
            ]);

            foreach ($sourceSubmission->workPlans as $wp) {
                $newWp = RkapWorkPlan::create([
                    'rkap_submission_id' => $newSubmission->id,
                    'work_plan_id' => $wp->work_plan_id,
                    'activity_id' => $wp->activity_id,
                    'program_code' => $wp->program_code,
                    'program_name' => $wp->program_name,
                    'description' => $wp->description,
                    'output_target' => $wp->output_target,
                    'unit' => $wp->unit,
                    'quantity' => $wp->quantity,
                    'sort_order' => $wp->sort_order,
                ]);

                foreach ($wp->budgetItems as $bi) {
                    $newBi = RkapBudgetItem::create([
                        'rkap_work_plan_id' => $newWp->id,
                        'account_code' => $bi->account_code,
                        'description' => $bi->description,
                        'unit' => $bi->unit,
                        'quantity' => $bi->quantity,
                        'unit_price' => $bi->unit_price,
                        'total_price' => $bi->total_price,
                        'remarks' => $bi->remarks,
                    ]);

                    foreach ($bi->monthlies as $monthly) {
                        $newBi->monthlies()->create(['month' => $monthly->month, 'amount' => $monthly->amount]);
                    }
                    foreach ($bi->cashOuts as $cashOut) {
                        $newBi->cashOuts()->create(['month' => $cashOut->month, 'amount' => $cashOut->amount]);
                    }
                }
            }

            $newSubmission->calculateTotalBudget();

            return $newSubmission->fresh();
        });
    }

    /**
     * Parse and validate a bulk submission Excel file.
     *
     * @return array{rows: list<array<string, mixed>>, errors: list<string>, groupedPreview: list<array<string, mixed>>}
     */
    public function parseBulkUpload(User $user, int $periodId, UploadedFile $file): array
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $errors = [];
        $reader = IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $worksheet = $reader->load($file->getRealPath())->getSheet(0);
        $data = $worksheet->toArray(null, true, true, true);

        if (count($data) < 5) {
            return ['rows' => [], 'errors' => [__('File Excel kosong atau tidak memiliki data.')], 'groupedPreview' => []];
        }

        $fileBureauId = $data[1]['B'] ?? null;
        $filePeriodId = $data[2]['B'] ?? null;

        if (empty($fileBureauId) || (int) $fileBureauId !== (int) $user->bureau_id) {
            $errors[] = __('File Excel ini dibuat untuk Biro lain atau tidak memiliki ID Biro yang valid.');
        }

        if (empty($filePeriodId) || (int) $filePeriodId !== $periodId) {
            $errors[] = __('File Excel ini dibuat untuk Periode RKAP lain atau tidak memiliki ID Periode yang valid.');
        }

        if (!empty($errors)) {
            return ['rows' => [], 'errors' => $errors, 'groupedPreview' => []];
        }

        $headerRow = $data[4] ?? [];
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), array_values($headerRow));

        $missingHeaders = [];
        foreach (self::BULK_REQUIRED_COLUMNS as $col) {
            if (!in_array($col, $headers, true)) {
                $missingHeaders[] = $col;
            }
        }
        for ($i = 1; $i <= 12; $i++) {
            if (!in_array("m{$i}", $headers, true)) {
                $missingHeaders[] = "m{$i}";
            }
            if (!in_array("co{$i}", $headers, true)) {
                $missingHeaders[] = "co{$i}";
            }
        }
        if (!empty($missingHeaders)) {
            return [
                'rows' => [],
                'errors' => [__('Kolom wajib tidak ditemukan: :columns', ['columns' => implode(', ', $missingHeaders)])],
                'groupedPreview' => [],
            ];
        }

        $colMap = [];
        foreach (array_keys($headerRow) as $idx => $letter) {
            $headerName = $headers[$idx] ?? null;
            if ($headerName) {
                $colMap[$headerName] = $letter;
            }
        }

        $rows = [];
        $rowKeys = array_keys($data);
        for ($i = 5; $i < count($rowKeys); $i++) {
            $rowNum = $rowKeys[$i];
            $rowData = $data[$rowNum] ?? [];
            $row = [];
            foreach (self::BULK_ALL_COLUMNS as $col) {
                $letter = $colMap[$col] ?? null;
                $val = $letter ? (string) ($rowData[$letter] ?? '') : '';
                $row[$col] = in_array($col, ['work_plan_code', 'activity_code', 'coa_code'], true)
                    ? preg_replace('/^[\s\p{Z}\p{C}]+|[\s\p{Z}\p{C}]+$/u', '', $val)
                    : trim($val);
            }
            if (empty($row['work_plan_code']) && empty($row['activity_code']) && empty($row['coa_code'])) {
                continue;
            }
            $row['_row_number'] = $rowNum;
            $rows[] = $row;
        }

        if (empty($rows)) {
            return ['rows' => [], 'errors' => [__('Tidak ada data yang valid ditemukan dalam file.')], 'groupedPreview' => []];
        }

        $workPlans = WorkPlan::where('approval_status', 'approved')->get()->keyBy('code');
        $activities = Activity::where('approval_status', 'approved')->get()->keyBy('code');
        $coas = Coa::with('coaCategory')->get()->keyBy('code');

        foreach ($rows as $idx => $row) {
            $rowNum = $row['_row_number'] ?? ($idx + 3);
            $prefix = __('Baris :row', ['row' => $rowNum]);

            $wp = $row['work_plan_code'] ? $workPlans->get($row['work_plan_code']) : null;
            if (!$wp) {
                $errors[] = "{$prefix}: " . __('work_plan_code ":code" tidak ditemukan atau belum disetujui.', ['code' => $row['work_plan_code']]);
                continue;
            }

            $act = $row['activity_code'] ? $activities->get($row['activity_code']) : null;
            if (!$act) {
                $errors[] = "{$prefix}: " . __('activity_code ":code" tidak ditemukan atau belum disetujui.', ['code' => $row['activity_code']]);
                continue;
            }
            if ((int) $act->work_plan_id !== (int) $wp->id) {
                $errors[] = "{$prefix}: " . __('activity_code ":act" bukan milik work_plan_code ":wp".', ['act' => $row['activity_code'], 'wp' => $row['work_plan_code']]);
                continue;
            }

            $coa = $row['coa_code'] ? $coas->get($row['coa_code']) : null;
            if (!$coa) {
                $errors[] = "{$prefix}: " . __('coa_code ":code" tidak ditemukan.', ['code' => $row['coa_code']]);
                continue;
            }

            $qty = (float) ($row['quantity'] ?: 0);
            if ($qty == 0.0) {
                $errors[] = "{$prefix}: " . __('quantity tidak boleh 0.');
            }
            $qty2 = !empty($row['unit_2']) ? (float) ($row['quantity_2'] ?: 1) : 1;
            if (!empty($row['unit_2']) && $qty2 == 0.0) {
                $errors[] = "{$prefix}: " . __('quantity_2 tidak boleh 0 jika unit_2 diisi.');
            }
            $totalItem = $qty * $qty2 * (float) ($row['unit_price'] ?: 0);

            $monthlyTotal = 0.0;
            $cashOutTotal = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                $monthlyTotal += (float) ($row["m{$m}"] ?: 0);
                $cashOutTotal += (float) ($row["co{$m}"] ?: 0);
            }

            if (abs($totalItem) > 0.01 && abs($totalItem - $monthlyTotal) > 0.01) {
                $errors[] = "{$prefix}: " . __('Total distribusi bulanan tidak sama dengan total item.');
            }

            if (!$coa->isRevenue() && $totalItem > 0 && ($cashOutTotal - $totalItem > 0.01)) {
                $errors[] = "{$prefix}: " . __('Total rencana kas keluar melebihi total item.');
            }
        }

        if (!empty($errors)) {
            return ['rows' => [], 'errors' => $errors, 'groupedPreview' => []];
        }

        $grouped = [];
        foreach ($rows as $row) {
            $key = ($row['work_plan_code'] ?? '') . ' — ' . ($row['activity_code'] ?? '');
            $grouped[$key] ??= [
                'work_plan_code' => $row['work_plan_code'] ?? '',
                'work_plan_name' => $row['work_plan_name'] ?? '',
                'activity_code' => $row['activity_code'] ?? '',
                'activity_name' => $row['activity_name'] ?? '',
                'items' => [],
                'subtotal' => 0.0,
            ];
            $qty = (float) ($row['quantity'] ?: 1);
            $qty2 = !empty($row['unit_2']) ? (float) ($row['quantity_2'] ?: 1) : 1;
            $unitPrice = (float) ($row['unit_price'] ?: 0);
            $total = $qty * $qty2 * $unitPrice;
            $grouped[$key]['items'][] = [
                'coa_code' => $row['coa_code'] ?? '',
                'coa_name' => $row['coa_name'] ?? '',
                'unit' => $row['unit'] ?? '',
                'quantity' => $qty,
                'unit_2' => $row['unit_2'] ?? '',
                'quantity_2' => $row['quantity_2'] ?? '',
                'unit_price' => $unitPrice,
                'total' => $total,
                'remarks' => $row['remarks'] ?? '',
            ];
            $grouped[$key]['subtotal'] += $total;
        }

        return ['rows' => $rows, 'errors' => [], 'groupedPreview' => array_values($grouped)];
    }

    /**
     * Save parsed bulk rows as a draft submission.
     *
     * @param list<array<string, mixed>> $parsedRows
     * @return array<string, mixed>
     */
    public function saveBulkAsDraft(User $user, int $periodId, array $parsedRows): array
    {
        $period = RkapPeriod::findOrFail($periodId);
        if (Setting::get('rkap_submission_status', 'open') === 'closed' || !$period->isOpen()) {
            throw ValidationException::withMessages([
                'submission' => __('Pengisian usulan RKAP sedang ditutup atau periode tidak dalam status Open.'),
            ]);
        }

        if (empty($parsedRows)) {
            throw ValidationException::withMessages([
                'rows' => __('Tidak ada data untuk disimpan.'),
            ]);
        }

        $submission = RkapSubmission::where('rkap_period_id', $periodId)
            ->where('bureau_id', $user->bureau_id)
            ->first();

        if ($submission && $submission->status !== 'draft') {
            throw ValidationException::withMessages([
                'submission' => __('Biro Anda sudah membuat pengajuan RKAP untuk periode ini dan statusnya bukan Draft.'),
            ]);
        }

        $workPlans = WorkPlan::where('approval_status', 'approved')->get()->keyBy('code');
        $activities = Activity::where('approval_status', 'approved')->get()->keyBy('code');
        $coas = Coa::all()->keyBy('code');

        $grouped = [];
        foreach ($parsedRows as $row) {
            $grouped[$row['work_plan_code'] . '||' . $row['activity_code']][] = $row;
        }

        return DB::transaction(function () use ($user, $periodId, $parsedRows, $grouped, $workPlans, $activities, $coas, $submission) {
            if (!$submission) {
                $submission = RkapSubmission::create([
                    'rkap_period_id' => $periodId,
                    'bureau_id' => $user->bureau_id,
                    'created_by' => $user->id,
                    'status' => 'draft',
                    'notes' => __('Dibuat melalui upload massal Excel'),
                ]);
            } else {
                $submission->update([
                    'notes' => trim(($submission->notes ?? '') . "\n" . __('Tambahan dari upload massal Excel pada :time', ['time' => now()->toDateTimeString()])),
                ]);
            }

            $sortOrder = (int) (RkapWorkPlan::where('rkap_submission_id', $submission->id)->max('sort_order') ?? -1) + 1;

            foreach ($grouped as $rows) {
                $firstRow = $rows[0];
                $wp = $workPlans->get($firstRow['work_plan_code']);
                $act = $activities->get($firstRow['activity_code']);
                if (!$wp || !$act) {
                    continue;
                }

                $rkapWorkPlan = RkapWorkPlan::firstOrCreate(
                    [
                        'rkap_submission_id' => $submission->id,
                        'work_plan_id' => $wp->id,
                        'activity_id' => $act->id,
                    ],
                    [
                        'program_name' => $act->title,
                        'program_code' => $act->code,
                        'quantity' => 1,
                        'sort_order' => $sortOrder++,
                    ]
                );

                foreach ($rows as $row) {
                    $coa = $coas->get($row['coa_code']);
                    if (!$coa) {
                        continue;
                    }
                    $qty = (float) ($row['quantity'] ?: 1);
                    $qty2 = !empty($row['unit_2']) ? (float) ($row['quantity_2'] ?: 1) : null;
                    $unitPrice = (float) ($row['unit_price'] ?: 0);

                    $bi = RkapBudgetItem::create([
                        'rkap_work_plan_id' => $rkapWorkPlan->id,
                        'account_code' => $coa->code,
                        'description' => $coa->title,
                        'unit' => !empty($row['unit']) ? $row['unit'] : null,
                        'quantity' => $qty,
                        'unit_2' => !empty($row['unit_2']) ? $row['unit_2'] : null,
                        'quantity_2' => $qty2,
                        'unit_price' => $unitPrice,
                        'remarks' => !empty($row['remarks']) ? $row['remarks'] : null,
                    ]);

                    for ($m = 1; $m <= 12; $m++) {
                        $amount = (float) ($row["m{$m}"] ?: 0);
                        if ($amount != 0.0) {
                            $bi->monthlies()->create(['month' => $m, 'amount' => $amount]);
                        }
                        $coAmount = (float) ($row["co{$m}"] ?: 0);
                        if ($coAmount != 0.0) {
                            $bi->cashOuts()->create(['month' => $m, 'amount' => $coAmount]);
                        }
                    }
                }
            }

            $submission->calculateTotalBudget();

            return [
                'submission_id' => (int) $submission->id,
                'total_rows' => count($parsedRows),
                'total_groups' => count($grouped),
                'total_budget' => (float) ($submission->fresh()->total_budget ?? 0),
            ];
        });
    }

    /**
     * @param list<array<string, mixed>> $workPlans
     */
    private function validateForm(User $user, array $workPlans, bool $submitForReview): void
    {
        $seenWps = [];
        $coaIds = [];
        $activityIds = [];

        foreach ($workPlans as $wpIdx => $wpData) {
            $wpId = $wpData['work_plan_id'] ?? null;
            if (empty($wpId)) {
                throw ValidationException::withMessages(["workPlans.{$wpIdx}.work_plan_id" => __('Program Kerja wajib dipilih.')]);
            }
            if (in_array((int) $wpId, $seenWps, true)) {
                throw ValidationException::withMessages(["workPlans.{$wpIdx}.work_plan_id" => __('Program Kerja yang sama tidak boleh dipilih lebih dari satu kali.')]);
            }
            $seenWps[] = (int) $wpId;

            $seenActs = [];
            foreach (($wpData['activities'] ?? []) as $actIdx => $actData) {
                $actId = $actData['activity_id'] ?? null;
                $isPast = (bool) ($actData['is_past_period_payment'] ?? false);

                if ($actId) {
                    if (in_array((int) $actId, $seenActs, true)) {
                        throw ValidationException::withMessages(["workPlans.{$wpIdx}.activities.{$actIdx}.activity_id" => __('Kegiatan yang sama tidak boleh dipilih lebih dari satu kali dalam Program Kerja yang sama.')]);
                    }
                    $seenActs[] = (int) $actId;
                    $activityIds[] = (int) $actId;
                }

                if ($isPast && empty($actData['past_period_id'])) {
                    throw ValidationException::withMessages(["workPlans.{$wpIdx}.activities.{$actIdx}.past_period_id" => __('Periode anggaran lalu wajib dipilih.')]);
                }

                foreach (($actData['budget_items'] ?? []) as $biData) {
                    if (!empty($biData['coa_id'])) {
                        $coaIds[] = (int) $biData['coa_id'];
                    }
                }
            }
        }

        $coas = Coa::with('coaCategory')->whereIn('id', array_unique($coaIds))->get()->keyBy('id');
        $activities = Activity::with('coas')->whereIn('id', array_unique($activityIds))->get()->keyBy('id');
        $isKabiro = $user->isKepalaBiro();

        foreach ($workPlans as $wpIdx => $wpData) {
            foreach (($wpData['activities'] ?? []) as $actIdx => $actData) {
                $actId = $actData['activity_id'] ?? null;
                $isPast = (bool) ($actData['is_past_period_payment'] ?? false);

                if ($actId && !$isPast) {
                    $act = $activities->get($actId);
                    if ($act && $act->coas->isEmpty()) {
                        throw ValidationException::withMessages([
                            "workPlans.{$wpIdx}.activities.{$actIdx}.activity_id" => 'Kegiatan "' . $act->title . '" belum dipetakan ke COA. Silakan hubungi admin.',
                        ]);
                    }
                }

                foreach (($actData['budget_items'] ?? []) as $biIdx => $biData) {
                    $coaId = $biData['coa_id'] ?? null;
                    if (empty($coaId)) {
                        throw ValidationException::withMessages([
                            "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.coa_id" => __('COA wajib dipilih.'),
                        ]);
                    }

                    if ($isKabiro && !empty($biData['is_coa_locked']) && !empty($biData['locked_coa_id']) && (int) $coaId !== (int) $biData['locked_coa_id']) {
                        throw ValidationException::withMessages([
                            "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.coa_id" => __('COA yang sudah termapping pada Activity tidak dapat diubah oleh Kepala Biro.'),
                        ]);
                    }

                    $coa = $coas->get($coaId);
                    if ($isPast && $coa && !str_starts_with((string) $coa->code, '2')) {
                        throw ValidationException::withMessages([
                            "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.coa_id" => __('Untuk anggaran pembayaran periode lalu, COA harus berupa akun Kewajiban (Kepala 2).'),
                        ]);
                    }

                    if (!$isPast && !$actId) {
                        throw ValidationException::withMessages([
                            'workPlans' => __('Activity harus dipilih jika COA telah dipilih pada salah satu baris.'),
                        ]);
                    }

                    if ($submitForReview) {
                        $qty2 = !empty($biData['unit_2']) ? (float) ($biData['quantity_2'] ?? 1) : 1;
                        $total = (float) ($biData['quantity'] ?? 0) * $qty2 * (float) ($biData['unit_price'] ?? 0);
                        $distMonths = $biData['distribution_months'] ?? [];
                        $distMap = $biData['monthly_distribution'] ?? [];

                        if (empty($distMonths)) {
                            throw ValidationException::withMessages([
                                "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.monthly" => __('Distribusi bulanan wajib diisi. Pilih minimal 1 bulan.'),
                            ]);
                        }

                        $allocated = array_sum(array_map('floatval', $distMap));
                        if (abs($total - $allocated) > 0.01) {
                            throw ValidationException::withMessages([
                                "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.monthly" => __('Total distribusi bulanan harus sama dengan total item.'),
                            ]);
                        }

                        $coMonths = $biData['cash_out_months'] ?? [];
                        if (!empty($coMonths)) {
                            $coAllocated = array_sum(array_map('floatval', $biData['cash_out_distribution'] ?? []));
                            $isRevenue = $coa ? $coa->isRevenue() : false;
                            if (!$isRevenue && $coAllocated - $total > 0.01) {
                                throw ValidationException::withMessages([
                                    "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.cash_out" => __('Total rencana kas keluar tidak boleh melebihi total item.'),
                                ]);
                            }
                            if ($coAllocated <= 0) {
                                throw ValidationException::withMessages([
                                    "workPlans.{$wpIdx}.activities.{$actIdx}.budget_items.{$biIdx}.cash_out" => __('Jumlah rencana kas keluar harus lebih besar dari Rp 0.'),
                                ]);
                            }
                        }
                    }
                }
            }
        }
    }
}
