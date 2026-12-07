<?php

namespace App\Queries\Rkap;

use App\Models\RkapPeriod;
use App\Models\Setting;
use App\Support\RkapUploadHelper;
use Carbon\Carbon;

class RkapPeriodQuery
{
    /**
     * @return array<string, mixed>
     */
    public function periodsList(): array
    {
        $periods = RkapPeriod::withCount('submissions')
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get()
            ->map(fn (RkapPeriod $p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
                'description' => $p->description,
                'status' => (string) $p->status,
                'submission_start' => $p->submission_start?->format('Y-m-d'),
                'submission_end' => $p->submission_end?->format('Y-m-d'),
                'submissions_count' => (int) $p->submissions_count,
            ])
            ->values()
            ->all();

        return [
            'periods' => $periods,
            'defaultYear' => (int) date('Y') + 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function closingSettings(): array
    {
        $closingDay = (int) Setting::get('rkap_closing_day', 10);
        $allowProjectionExceedBudget = Setting::get('rkap_allow_projection_exceed_budget', '0') === '1';
        $projectionStatus = (string) Setting::get('rkap_projection_status', 'open');
        $submissionStatus = (string) Setting::get('rkap_submission_status', 'open');
        $currentYear = (int) date('Y');

        $monthData = [];
        for ($m = 1; $m <= 12; $m++) {
            $nextMonth = Carbon::create($currentYear, $m, 1)->addMonth();
            $dayToUse = min(max(1, $closingDay), $nextMonth->daysInMonth);
            $closingDate = $nextMonth->day($dayToUse)->endOfDay();
            $closed = now()->greaterThan($closingDate);

            $monthData[] = [
                'month' => $m,
                'name' => RkapUploadHelper::monthName($m),
                'closing_date' => $closingDate->format('d M Y'),
                'is_closed' => $closed,
                'statusLabel' => $closed ? 'Closed' : 'Open',
            ];
        }

        return [
            'closingDay' => $closingDay,
            'allowProjectionExceedBudget' => $allowProjectionExceedBudget,
            'projectionStatus' => $projectionStatus,
            'submissionStatus' => $submissionStatus,
            'currentYear' => $currentYear,
            'monthData' => $monthData,
        ];
    }
}
