<?php

namespace App\Queries\Analytics;

use App\Models\RkapPeriod;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsScope
{
    /**
     * Resolve scoped bureau IDs for Kepala Biro / Kepala Departemen, or null for company-wide access.
     *
     * @return array<int>|null
     */
    public static function bureauIds(User $user): ?array
    {
        if ($user->isAdmin() || $user->isVerifikator() || $user->isDirekturUtama() || $user->isDirekturFinance()) {
            return null;
        }

        if ($user->organization_unit_id) {
            $unit = $user->resolvedOrganizationUnit();
            if ($unit) {
                $subtree = $unit->subtreeIds();
                $legacyBureauIds = DB::table('organization_units')
                    ->whereIn('id', $subtree)
                    ->where('legacy_type', 'bureau')
                    ->whereNotNull('legacy_id')
                    ->pluck('legacy_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if (!empty($legacyBureauIds)) {
                    return $legacyBureauIds;
                }
            }
        }

        if ($user->isKepalaBiro()) {
            return $user->bureau_id ? [(int) $user->bureau_id] : [];
        }

        if ($user->isKepalaDepartemen()) {
            return DB::table('bureaus')
                ->where('department_id', $user->department_id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return null;
    }

    /**
     * Resolve directorate/department scoping for comparison charts.
     *
     * @return array{userDirectorateId: int|null, deptFilterField: string|null, deptFilterVal: int|null}
     */
    public static function directorateScope(User $user): array
    {
        if ($user->isKepalaBiro()) {
            return [
                'userDirectorateId' => $user->directorate_id ? (int) $user->directorate_id : null,
                'deptFilterField' => 'departments.directorate_id',
                'deptFilterVal' => $user->directorate_id ? (int) $user->directorate_id : null,
            ];
        }

        if ($user->isKepalaDepartemen()) {
            return [
                'userDirectorateId' => $user->directorate_id ? (int) $user->directorate_id : null,
                'deptFilterField' => 'departments.id',
                'deptFilterVal' => $user->department_id ? (int) $user->department_id : null,
            ];
        }

        return [
            'userDirectorateId' => null,
            'deptFilterField' => null,
            'deptFilterVal' => null,
        ];
    }

    /**
     * Resolve all CAPEX COA codes (legacy fixed list + DB 12% / 13% codes).
     *
     * @return list<string>
     */
    public static function capexCoaCodes(): array
    {
        $dbCodes = [];
        try {
            $dbCodes = DB::table('coas')
                ->where(function ($q) {
                    $q->where('code', 'LIKE', '12%')
                        ->orWhere('code', 'LIKE', '13%');
                })
                ->whereNull('deleted_at')
                ->pluck('code')
                ->toArray();
        } catch (\Throwable) {
            // Ignore if table/database is not ready
        }

        $legacyCodes = [
            '1105000001',
            '1201010001',
            '1201020001',
            '1201030001',
            '1201040001',
            '1201050001',
            '1201060001',
            '1201070001',
            '1201080001',
            '1201090001',
            '1201100001',
            '1201990001',
            '1201999999',
            '1203010001',
            '1203010101',
            '1203010201',
            '1203010202',
            '1203010203',
            '1203010204',
            '1203010205',
            '1203010206',
            '1203010207',
            '1203010299',
            '1203010301',
            '1203010302',
            '1203010303',
            '1203010304',
            '1203010399',
            '1203010401',
            '1203010402',
            '1203010403',
            '1203010501',
            '1203010601',
            '1203010701',
            '1203019901',
            '1203020001',
            '1203020101',
            '1203020201',
            '1203020202',
            '1203020299',
            '1203020301',
            '1203020302',
            '1203020303',
            '1203020399',
            '1203020401',
            '1203020402',
            '1203020403',
            '1203029901',
            '1203030101',
            '1203030201',
            '1203030301',
            '1203030399',
            '1203030401',
            '1203030402',
            '1203040301',
            '1203030403',
            '1203030501',
            '1203030502',
            '1203030503',
            '1203030504',
            '1203030505',
            '1203030506',
            '1203040101',
            '1203040102',
            '1203040103',
            '1203040201',
            '1203040302',
            '1203049901',
            '1204000001',
            '1204000002',
            '1204000003',
            '1204000004',
            '1206000001',
            '1299000001',
        ];

        return array_values(array_unique(array_merge($legacyCodes, $dbCodes)));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function serializePeriod(?RkapPeriod $period): ?array
    {
        if (!$period) {
            return null;
        }

        return [
            'id' => (int) $period->id,
            'title' => (string) ($period->title ?? "RKAP {$period->year}"),
            'year' => (int) $period->year,
            'status' => (string) $period->status,
        ];
    }

    /**
     * @param Collection<int, RkapPeriod> $periods
     * @return list<array<string, mixed>>
     */
    public static function serializePeriods(Collection $periods): array
    {
        return $periods->map(fn (RkapPeriod $p) => self::serializePeriod($p))->values()->all();
    }

    /**
     * Resolve serialized activePeriod & finalizedPeriods without running full report queries.
     *
     * @return array{activePeriod: array<string, mixed>|null, finalizedPeriods: list<array<string, mixed>>}
     */
    public static function resolvePeriods(?int $selectedPeriodId, bool $includeAllStatuses = false): array
    {
        $currentYear = (int) date('Y');
        $periods = $includeAllStatuses
            ? RkapPeriod::orderBy('year', 'desc')->orderBy('created_at', 'desc')->get()
            : RkapPeriod::whereIn('status', ['finalized', 'open'])->orderBy('year', 'desc')->orderBy('created_at', 'desc')->get();

        $activePeriod = null;
        if ($selectedPeriodId) {
            $activePeriod = $includeAllStatuses
                ? RkapPeriod::find($selectedPeriodId)
                : RkapPeriod::whereIn('status', ['finalized', 'open'])->find($selectedPeriodId);
        }

        if (!$activePeriod) {
            if ($includeAllStatuses) {
                $activePeriod = RkapPeriod::where('year', $currentYear)->first()
                    ?? RkapPeriod::latest()->first();
            } else {
                $activePeriod = RkapPeriod::where('year', $currentYear)->whereIn('status', ['finalized', 'open'])->first()
                    ?? RkapPeriod::whereIn('status', ['finalized', 'open'])->latest()->first()
                    ?? RkapPeriod::latest()->first();
            }
        }

        return [
            'activePeriod' => self::serializePeriod($activePeriod),
            'finalizedPeriods' => self::serializePeriods($periods),
        ];
    }
}
