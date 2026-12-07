<?php

namespace App\Actions\Rkap;

use App\Models\Activity;
use App\Models\RkapPeriod;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkPlan;
use App\Services\RkapBulkDuplicationService;
use Illuminate\Support\Str;

class RkapAdminActions
{
    /**
     * @param array<string, mixed> $validated
     */
    public function savePeriod(array $validated, ?int $periodId): RkapPeriod
    {
        return RkapPeriod::updateOrCreate(
            ['id' => $periodId],
            [
                'year' => $validated['year'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'submission_start' => $validated['submission_start'] ?? null,
                'submission_end' => $validated['submission_end'] ?? null,
            ]
        );
    }

    public function updatePeriodStatus(int $id, string $status): RkapPeriod
    {
        $period = RkapPeriod::findOrFail($id);
        $period->update(['status' => $status]);

        return $period;
    }

    public function deletePeriod(int $id): void
    {
        RkapPeriod::findOrFail($id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function bulkDuplicatePeriod(User $user, int $sourcePeriodId, int $targetPeriodId, RkapBulkDuplicationService $service): array
    {
        $source = RkapPeriod::findOrFail($sourcePeriodId);
        $target = RkapPeriod::findOrFail($targetPeriodId);

        return $service->duplicateAllSubmissions($source, $target, $user);
    }

    /**
     * @param array<string, mixed> $validated
     */
    public function saveClosingSettings(array $validated): void
    {
        Setting::set('rkap_closing_day', (int) $validated['closingDay']);
        Setting::set('rkap_allow_projection_exceed_budget', !empty($validated['allowProjectionExceedBudget']) ? '1' : '0');
        Setting::set('rkap_projection_status', (string) $validated['projectionStatus']);
        Setting::set('rkap_submission_status', (string) $validated['submissionStatus']);
    }

    /**
     * @param array<string, mixed> $validated
     */
    public function submitMasterRequest(User $user, string $requestType, array $validated): void
    {
        if ($requestType === 'work_plan') {
            WorkPlan::create([
                'code' => 'REQ-WP-' . strtoupper(Str::random(8)),
                'title' => $validated['wpTitle'],
                'approval_status' => 'pending',
                'requested_by_bureau_id' => $user->bureau_id,
            ]);
            return;
        }

        Activity::create([
            'work_plan_id' => (int) $validated['actWorkPlanId'],
            'code' => 'REQ-ACT-' . strtoupper(Str::random(8)),
            'title' => $validated['actTitle'],
            'description' => $validated['actDescription'] ?? null,
            'approval_status' => 'pending',
            'requested_by_bureau_id' => $user->bureau_id,
        ]);
    }

    public function approveMasterRequest(string $type, int $id, string $approvalCode): string
    {
        if ($type === 'work_plan') {
            $wp = WorkPlan::findOrFail($id);
            $wp->update(['code' => $approvalCode, 'approval_status' => 'approved']);
            return "Usulan Program Kerja '{$wp->code}' berhasil disetujui.";
        }

        $act = Activity::findOrFail($id);
        $act->update(['code' => $approvalCode, 'approval_status' => 'approved']);
        return "Usulan Kegiatan '{$act->code}' berhasil disetujui.";
    }

    public function rejectMasterRequest(string $type, int $id, string $rejectionNote): string
    {
        if ($type === 'work_plan') {
            $wp = WorkPlan::findOrFail($id);
            $wp->update(['approval_status' => 'rejected', 'rejection_note' => $rejectionNote]);
            return "Usulan Program Kerja '{$wp->title}' telah ditolak.";
        }

        $act = Activity::findOrFail($id);
        $act->update(['approval_status' => 'rejected', 'rejection_note' => $rejectionNote]);
        return "Usulan Kegiatan '{$act->title}' telah ditolak.";
    }
}
