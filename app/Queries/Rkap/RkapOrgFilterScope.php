<?php

namespace App\Queries\Rkap;

use App\Models\Bureau;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\OrganizationLevel;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\OrgTreeService;

class RkapOrgFilterScope
{
    /**
     * Resolve effective org filter IDs locked by the user's role.
     *
     * @return array{directorateId: int|null, departmentId: int|null, bureauId: int|null}
     */
    public static function resolveFilterIds(User $user, ?int $directorateId, ?int $departmentId, ?int $bureauId): array
    {
        if ($user->isKepalaBiro()) {
            return [
                'directorateId' => $user->directorate_id ? (int) $user->directorate_id : null,
                'departmentId' => $user->department_id ? (int) $user->department_id : null,
                'bureauId' => $user->bureau_id ? (int) $user->bureau_id : null,
            ];
        }

        if ($user->isKepalaDepartemen()) {
            return [
                'directorateId' => $user->directorate_id ? (int) $user->directorate_id : null,
                'departmentId' => $user->department_id ? (int) $user->department_id : null,
                'bureauId' => $bureauId,
            ];
        }

        if ($user->isDireksi() && !$user->isDirekturFinance()) {
            return [
                'directorateId' => $user->directorate_id ? (int) $user->directorate_id : null,
                'departmentId' => $departmentId,
                'bureauId' => $bureauId,
            ];
        }

        return [
            'directorateId' => $directorateId,
            'departmentId' => $departmentId,
            'bureauId' => $bureauId,
        ];
    }

    /**
     * Build dropdown options for Directorate / Department / Bureau filters.
     *
     * @return array{directorateOptions: list<array<string, mixed>>, departmentOptions: list<array<string, mixed>>, bureauOptions: list<array<string, mixed>>}
     */
    public static function dropdownOptions(User $user, ?int $directorateId, ?int $departmentId): array
    {
        if ($user->isKepalaBiro() || $user->isKepalaDepartemen() || ($user->isDireksi() && !$user->isDirekturFinance())) {
            $directorates = Directorate::where('id', $user->directorate_id)->get();
        } else {
            $directorates = Directorate::where('is_active', true)->orderBy('name')->get();
        }

        if ($user->isKepalaBiro() || $user->isKepalaDepartemen()) {
            $departments = Department::where('id', $user->department_id)->get();
        } else {
            $deptQ = Department::where('is_active', true);
            if ($directorateId) {
                $deptQ->where('directorate_id', $directorateId);
            } elseif ($user->isDireksi() && !$user->isDirekturFinance()) {
                $deptQ->where('directorate_id', $user->directorate_id);
            }
            $departments = $deptQ->orderBy('name')->get();
        }

        if ($user->isKepalaBiro()) {
            $bureaus = Bureau::where('id', $user->bureau_id)->get();
        } else {
            $burQ = Bureau::where('is_active', true);
            if ($departmentId) {
                $burQ->where('department_id', $departmentId);
            } elseif ($directorateId) {
                $burQ->whereHas('department', fn ($q) => $q->where('directorate_id', $directorateId));
            } elseif ($user->isKepalaDepartemen()) {
                $burQ->where('department_id', $user->department_id);
            } elseif ($user->isDireksi() && !$user->isDirekturFinance()) {
                $burQ->whereHas('department', fn ($q) => $q->where('directorate_id', $user->directorate_id));
            }
            $bureaus = $burQ->orderBy('name')->get();
        }

        $serialize = fn ($collection) => $collection->map(fn ($item) => [
            'id' => (int) $item->id,
            'code' => (string) $item->code,
            'name' => (string) $item->name,
        ])->values()->all();

        return [
            'directorateOptions' => $serialize($directorates),
            'departmentOptions' => $serialize($departments),
            'bureauOptions' => $serialize($bureaus),
        ];
    }

    /**
     * @return list<int>
     */
    public static function targetBureauIds(User $user, ?int $directorateId, ?int $departmentId, ?int $bureauId, bool $defaultAllForAdmin = true): array
    {
        if ($bureauId) {
            return [$bureauId];
        }

        if ($departmentId) {
            return Bureau::where('department_id', $departmentId)->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        if ($directorateId) {
            return Bureau::whereHas('department', fn ($q) => $q->where('directorate_id', $directorateId))
                ->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        if ($user->isKepalaBiro()) {
            return $user->bureau_id ? [(int) $user->bureau_id] : [];
        }

        if ($user->isKepalaDepartemen()) {
            return Bureau::where('department_id', $user->department_id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        if ($user->isDireksi() && !$user->isDirekturFinance()) {
            return Bureau::whereHas('department', fn ($q) => $q->where('directorate_id', $user->directorate_id))
                ->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        return $defaultAllForAdmin ? Bureau::pluck('id')->map(fn ($v) => (int) $v)->all() : [];
    }

    /**
     * Build dynamic N-level filter options constrained by user scope and upper-level selections.
     *
     * @param array<int, int|null> $selectedByDepth
     * @return array<int, array{level_id: int, depth: int, name: string, options: list<array{id: int, code: string, name: string, parent_id: int|null}>}>
     */
    public static function dynamicFilterOptions(User $user, array $selectedByDepth = []): array
    {
        $levels = OrgTreeService::levels();
        $accessible = $user->accessibleUnitIds();
        $userUnit = $user->resolvedOrganizationUnit();
        $result = [];

        foreach ($levels as $lvl) {
            $depth = (int) $lvl->depth;
            $q = OrganizationUnit::active()->where('organization_level_id', $lvl->id)->orderBy('code');

            if ($accessible !== null) {
                $userChain = $userUnit ? $userUnit->pathIds() : [];
                $allowedAtDepth = array_values(array_unique(array_merge($accessible, $userChain)));
                $q->whereIn('id', $allowedAtDepth ?: [-1]);
            }

            if ($depth > 1 && !empty($selectedByDepth[$depth - 1])) {
                $q->where('parent_id', (int) $selectedByDepth[$depth - 1]);
            }

            $result[] = [
                'level_id' => (int) $lvl->id,
                'depth' => $depth,
                'name' => (string) $lvl->name,
                'options' => $q->get(['id', 'code', 'name', 'parent_id'])->map(fn ($u) => [
                    'id' => (int) $u->id,
                    'code' => (string) $u->code,
                    'name' => (string) $u->name,
                    'parent_id' => $u->parent_id ? (int) $u->parent_id : null,
                ])->values()->all(),
            ];
        }

        return $result;
    }

    /**
     * Resolve target organization_unit_ids for N-level filters + user scope.
     *
     * @param array<int, int|null> $selectedByDepth
     * @return list<int>|null null means all units (company-wide)
     */
    public static function targetUnitIds(User $user, array $selectedByDepth = []): ?array
    {
        // Find deepest selected unit in filter chain
        $deepestSelectedId = null;
        if (!empty($selectedByDepth)) {
            krsort($selectedByDepth);
            foreach ($selectedByDepth as $unitId) {
                if (!empty($unitId)) {
                    $deepestSelectedId = (int) $unitId;
                    break;
                }
            }
        }

        $accessible = $user->accessibleUnitIds();
        if ($deepestSelectedId) {
            $selectedUnit = OrganizationUnit::find($deepestSelectedId);
            if (!$selectedUnit) {
                return [];
            }
            $subtree = $selectedUnit->subtreeIds();

            return $accessible === null
                ? $subtree
                : array_values(array_intersect($subtree, $accessible));
        }

        return $accessible;
    }
}
