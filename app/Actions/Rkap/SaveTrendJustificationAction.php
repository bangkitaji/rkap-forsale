<?php

namespace App\Actions\Rkap;

use App\Models\RkapTrendJustification;
use App\Models\RkapWorkPlan;
use App\Models\User;
use App\Queries\Rkap\RkapTrendQuery;

class SaveTrendJustificationAction
{
    public function __construct(private readonly RkapTrendQuery $trendQuery) {}

    public function execute(
        User $user,
        int $workPlanId,
        int $currentPeriodId,
        int $proposalPeriodId,
        string $projectionJustification,
        string $proposalJustification
    ): void {
        $wp = RkapWorkPlan::with('submission')->findOrFail($workPlanId);

        if (!$this->trendQuery->canEditJustification($user, $wp->submission?->bureau_id)) {
            abort(403, __('Anda tidak memiliki hak akses untuk mengubah justifikasi biro ini.'));
        }

        RkapTrendJustification::updateOrCreate(
            [
                'rkap_work_plan_id' => $workPlanId,
                'current_period_id' => $currentPeriodId,
                'proposal_period_id' => $proposalPeriodId,
            ],
            [
                'justification_deviation_projection' => trim($projectionJustification),
                'justification_deviation_proposal' => trim($proposalJustification),
                'updated_by' => $user->id,
            ]
        );
    }
}
