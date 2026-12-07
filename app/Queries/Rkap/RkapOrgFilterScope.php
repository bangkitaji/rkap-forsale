<?php

namespace App\Queries\Rkap;

use App\Models\Bureau;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;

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
}
