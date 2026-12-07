<?php

namespace App\Http\Controllers\Analytics;

use App\Exports\CoaGroupDetailExport;
use App\Http\Controllers\Controller;
use App\Queries\Analytics\AnalyticsDrilldownQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DrilldownController extends Controller
{
    public function coaGroupDetail(Request $request, AnalyticsDrilldownQuery $query): JsonResponse|BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $rawCoaGroupId = $request->query('coa_group_id');
        $periodId = (int) $request->query('period_id');

        $coaGroupIds = array_values(array_filter(array_map('intval', explode(',', (string) $rawCoaGroupId))));
        if (empty($coaGroupIds) || !$periodId) {
            return response()->json(['data' => []]);
        }

        $rows = $query->coaGroupDetail($user, $coaGroupIds, $periodId);

        if ($request->query('export') === 'excel') {
            if (count($coaGroupIds) > 1) {
                $groupName = 'Komersial';
            } else {
                $coaGroup = DB::table('coa_groups')->find($coaGroupIds[0]);
                $groupName = $coaGroup ? $coaGroup->name : 'Detail';
            }

            return Excel::download(new CoaGroupDetailExport($rows->toArray(), $groupName), 'coa_group_detail.xlsx');
        }

        return response()->json(['data' => $rows]);
    }

    public function cashflowGroupDetail(Request $request, AnalyticsDrilldownQuery $query): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if ($user->isKepalaBiro()) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $cashflowGroupId = (int) $request->query('cashflow_group_id');
        $periodId = (int) $request->query('period_id');

        return response()->json([
            'data' => $query->cashflowGroupDetail($user, $cashflowGroupId, $periodId),
        ]);
    }

    public function differenceGroupDetail(Request $request, AnalyticsDrilldownQuery $query): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if ($user->isKepalaBiro()) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $differenceGroupId = (int) $request->query('difference_group_id');
        $periodId = (int) $request->query('period_id');

        return response()->json([
            'data' => $query->differenceGroupDetail($user, $differenceGroupId, $periodId),
        ]);
    }

    public function coaDetail(Request $request, AnalyticsDrilldownQuery $query): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $coaCode = (string) $request->query('coa_code', '');
        $periodId = (int) $request->query('period_id');

        return response()->json([
            'data' => $query->coaDetail($user, $coaCode, $periodId),
        ]);
    }

    public function summaryDeptDetail(Request $request, AnalyticsDrilldownQuery $query): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        if (!$user->isAdmin() && !$user->isVerifikator()) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $periodId = (int) $request->query('period_id');
        $deptId = (int) $request->query('department_id');
        $reportGroupId = $request->query('report_group_id');

        return response()->json([
            'data' => $query->summaryDeptDetail($periodId, $deptId, $reportGroupId),
        ]);
    }
}
