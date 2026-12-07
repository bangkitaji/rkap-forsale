<?php

namespace App\Services;

use App\Helpers\OrgLabelHelper;
use App\Models\Bureau;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\OrganizationLevel;
use App\Models\OrganizationUnit;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrgTreeService
{
    /**
     * Return all active levels ordered by depth (top -> bottom).
     *
     * @return Collection<int, OrganizationLevel>
     */
    public static function levels(bool $onlyActive = true): Collection
    {
        $query = OrganizationLevel::query()->ordered();
        if ($onlyActive) {
            $query->active();
        }

        return $query->get();
    }

    /**
     * Summary level used for cross-unit aggregation and completion checks.
     */
    public static function summaryLevel(): ?OrganizationLevel
    {
        return OrganizationLevel::active()
            ->where('is_summary_level', true)
            ->ordered()
            ->first()
            ?? OrganizationLevel::active()->where('depth', 2)->first()
            ?? OrganizationLevel::active()->ordered()->first();
    }

    /**
     * Levels that are permitted to submit RKAP proposals.
     *
     * @return Collection<int, OrganizationLevel>
     */
    public static function submittableLevels(): Collection
    {
        $levels = OrganizationLevel::active()
            ->where('can_submit_rkap', true)
            ->ordered()
            ->get();

        if ($levels->isNotEmpty()) {
            return $levels;
        }

        $deepest = OrganizationLevel::active()->orderByDesc('depth')->first();

        return $deepest ? collect([$deepest]) : collect();
    }

    /**
     * Save or update a unit in organization_units, maintaining materialized path
     * and keeping legacy 3-level tables synced when depth is 1..3.
     */
    public static function saveUnit(?int $id, array $data): OrganizationUnit
    {
        return DB::transaction(function () use ($id, $data) {
            $level = OrganizationLevel::findOrFail((int) $data['organization_level_id']);
            $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : null;

            $unit = $id ? OrganizationUnit::findOrFail($id) : new OrganizationUnit();
            $unit->fill([
                'organization_level_id' => $level->id,
                'parent_id' => $parentId,
                'code' => trim((string) $data['code']),
                'name' => trim((string) $data['name']),
                'name_en' => isset($data['name_en']) && trim((string) $data['name_en']) !== '' ? trim((string) $data['name_en']) : null,
                'description' => $data['description'] ?? null,
                'depth' => $level->depth,
                'is_verifier' => (bool) ($data['is_verifier'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            if (!$unit->exists) {
                $unit->path = '/';
            }
            $unit->save();
            $unit->refreshPathAndDescendantPaths();

            self::syncUnitToLegacy($unit);

            return $unit->fresh(['level', 'parent']);
        });
    }

    /**
     * Ensure a legacy Directorate/Department/Bureau has a corresponding OrganizationUnit.
     */
    public static function syncLegacyDirectorate(Directorate $dir): OrganizationUnit
    {
        $level = self::ensureLevelAtDepth(1, OrgLabelHelper::level1(), 'Directorate', config('rkap.roles.direksi', 'direksi'), false, true, false);

        return self::upsertUnitFromLegacy('directorate', $dir->id, $level, null, [
            'code' => $dir->code,
            'name' => $dir->name,
            'name_en' => $dir->name_en,
            'description' => $dir->description,
            'is_verifier' => false,
            'is_active' => (bool) $dir->is_active,
        ]);
    }

    public static function syncLegacyDepartment(Department $dept): OrganizationUnit
    {
        $level = self::ensureLevelAtDepth(2, OrgLabelHelper::level2(), 'Department', config('rkap.roles.kepala_departemen', 'kepala_departemen'), false, true, true);
        $parentUnitId = null;
        if ($dept->directorate_id) {
            $parentUnit = OrganizationUnit::where('legacy_type', 'directorate')->where('legacy_id', $dept->directorate_id)->first();
            if (!$parentUnit && $dept->directorate) {
                $parentUnit = self::syncLegacyDirectorate($dept->directorate);
            }
            $parentUnitId = $parentUnit?->id;
        }

        return self::upsertUnitFromLegacy('department', $dept->id, $level, $parentUnitId, [
            'code' => $dept->code,
            'name' => $dept->name,
            'name_en' => $dept->name_en,
            'description' => $dept->description,
            'is_verifier' => (bool) $dept->is_verifier,
            'is_active' => (bool) $dept->is_active,
        ]);
    }

    public static function syncLegacyBureau(Bureau $bureau): OrganizationUnit
    {
        $level = self::ensureLevelAtDepth(3, OrgLabelHelper::level3(), 'Bureau', config('rkap.roles.kepala_biro', 'kepala_biro'), true, false, false);
        $parentUnitId = null;
        if ($bureau->department_id) {
            $parentUnit = OrganizationUnit::where('legacy_type', 'department')->where('legacy_id', $bureau->department_id)->first();
            if (!$parentUnit && $bureau->department) {
                $parentUnit = self::syncLegacyDepartment($bureau->department);
            }
            $parentUnitId = $parentUnit?->id;
        }

        return self::upsertUnitFromLegacy('bureau', $bureau->id, $level, $parentUnitId, [
            'code' => $bureau->code,
            'name' => $bureau->name,
            'name_en' => $bureau->name_en,
            'description' => $bureau->description,
            'is_verifier' => false,
            'is_active' => (bool) $bureau->is_active,
        ]);
    }

    /**
     * Sync unit labels for depth 1..3 back to OrgLabelHelper settings for legacy consumers.
     */
    public static function syncLevelNamesToOrgLabels(): void
    {
        $levels = OrganizationLevel::whereIn('depth', [1, 2, 3])->get()->keyBy('depth');

        if ($levels->has(1)) {
            Setting::set(OrgLabelHelper::KEY_LEVEL_1, $levels->get(1)->name);
        }
        if ($levels->has(2)) {
            Setting::set(OrgLabelHelper::KEY_LEVEL_2, $levels->get(2)->name);
        }
        if ($levels->has(3)) {
            Setting::set(OrgLabelHelper::KEY_LEVEL_3, $levels->get(3)->name);
        }
        Setting::clearCache();
    }

    /**
     * Get map of depth => unit name for a given unit (ancestors + self).
     *
     * @return array<int, array{id: int, code: string, name: string, level_id: int, level_name: string, depth: int}>
     */
    public static function chainForUnit(?OrganizationUnit $unit): array
    {
        if (!$unit) {
            return [];
        }

        $chain = [];
        foreach ($unit->ancestors() as $anc) {
            $chain[(int) $anc->depth] = [
                'id' => (int) $anc->id,
                'code' => $anc->code,
                'name' => $anc->name,
                'level_id' => (int) $anc->organization_level_id,
                'level_name' => $anc->level?->name ?? "Level {$anc->depth}",
                'depth' => (int) $anc->depth,
            ];
        }

        $unit->loadMissing('level');
        $chain[(int) $unit->depth] = [
            'id' => (int) $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'level_id' => (int) $unit->organization_level_id,
            'level_name' => $unit->level?->name ?? "Level {$unit->depth}",
            'depth' => (int) $unit->depth,
        ];

        ksort($chain);

        return $chain;
    }

    /**
     * Resolve unit's ancestor at a given depth (or self if same depth).
     */
    public static function unitAtDepth(?OrganizationUnit $unit, int $depth): ?OrganizationUnit
    {
        if (!$unit) {
            return null;
        }
        if ((int) $unit->depth === $depth) {
            return $unit;
        }

        $ids = $unit->pathIds();
        if (empty($ids)) {
            return null;
        }

        return OrganizationUnit::whereIn('id', $ids)->where('depth', $depth)->first();
    }

    /**
     * Find Lowest Common Ancestor ID for two units.
     */
    public static function lowestCommonAncestorId(OrganizationUnit $a, OrganizationUnit $b): ?int
    {
        $aPath = $a->pathIds();
        $bPath = $b->pathIds();
        $lca = null;
        $max = min(count($aPath), count($bPath));

        for ($i = 0; $i < $max; $i++) {
            if ($aPath[$i] === $bPath[$i]) {
                $lca = $aPath[$i];
            } else {
                break;
            }
        }

        return $lca;
    }

    /**
     * Keep legacy 3-level tables synced when depth is 1..3 so legacy FKs/queries remain valid.
     */
    public static function syncUnitToLegacy(OrganizationUnit $unit): void
    {
        if ((int) $unit->depth === 1) {
            $dir = $unit->legacy_type === 'directorate' && $unit->legacy_id
                ? Directorate::find($unit->legacy_id)
                : Directorate::where('code', $unit->code)->first();

            $dir ??= new Directorate();
            $dir->fill([
                'code' => $unit->code,
                'name' => $unit->name,
                'name_en' => $unit->name_en,
                'description' => $unit->description,
                'is_active' => (bool) $unit->is_active,
            ])->saveQuietly();

            $unit->forceFill(['legacy_type' => 'directorate', 'legacy_id' => $dir->id])->saveQuietly();
        } elseif ((int) $unit->depth === 2) {
            $parentLegacyId = $unit->parent?->legacy_type === 'directorate' ? $unit->parent->legacy_id : null;
            if (!$parentLegacyId) {
                return;
            }

            $dept = $unit->legacy_type === 'department' && $unit->legacy_id
                ? Department::find($unit->legacy_id)
                : Department::where('code', $unit->code)->first();

            $dept ??= new Department();
            $dept->fill([
                'directorate_id' => $parentLegacyId,
                'code' => $unit->code,
                'name' => $unit->name,
                'name_en' => $unit->name_en,
                'description' => $unit->description,
                'is_verifier' => (bool) $unit->is_verifier,
                'is_active' => (bool) $unit->is_active,
            ])->saveQuietly();

            $unit->forceFill(['legacy_type' => 'department', 'legacy_id' => $dept->id])->saveQuietly();
        } elseif ((int) $unit->depth === 3) {
            $parentLegacyId = $unit->parent?->legacy_type === 'department' ? $unit->parent->legacy_id : null;
            if (!$parentLegacyId) {
                return;
            }

            $bureau = $unit->legacy_type === 'bureau' && $unit->legacy_id
                ? Bureau::find($unit->legacy_id)
                : Bureau::where('code', $unit->code)->first();

            $bureau ??= new Bureau();
            $bureau->fill([
                'department_id' => $parentLegacyId,
                'code' => $unit->code,
                'name' => $unit->name,
                'name_en' => $unit->name_en,
                'description' => $unit->description,
                'is_active' => (bool) $unit->is_active,
            ])->saveQuietly();

            $unit->forceFill(['legacy_type' => 'bureau', 'legacy_id' => $bureau->id])->saveQuietly();
        }
    }

    private static function upsertUnitFromLegacy(
        string $legacyType,
        int $legacyId,
        OrganizationLevel $level,
        ?int $parentUnitId,
        array $attrs,
    ): OrganizationUnit {
        $unit = OrganizationUnit::where('legacy_type', $legacyType)
            ->where('legacy_id', $legacyId)
            ->first()
            ?? OrganizationUnit::where('code', $attrs['code'])->first()
            ?? new OrganizationUnit();

        $unit->fill([
            'organization_level_id' => $level->id,
            'parent_id' => $parentUnitId,
            'code' => $attrs['code'],
            'name' => $attrs['name'],
            'name_en' => $attrs['name_en'] ?? null,
            'description' => $attrs['description'] ?? null,
            'depth' => $level->depth,
            'is_verifier' => (bool) ($attrs['is_verifier'] ?? false),
            'is_active' => (bool) ($attrs['is_active'] ?? true),
            'legacy_type' => $legacyType,
            'legacy_id' => $legacyId,
        ]);
        if (!$unit->exists) {
            $unit->path = '/';
        }
        $unit->saveQuietly();
        $unit->refreshPathAndDescendantPaths();

        return $unit;
    }

    private static function ensureLevelAtDepth(
        int $depth,
        string $name,
        string $nameEn,
        string $roleName,
        bool $canSubmit,
        bool $requiresApproval,
        bool $isSummary,
    ): OrganizationLevel {
        return OrganizationLevel::firstOrCreate(
            ['depth' => $depth],
            [
                'code' => "level_{$depth}",
                'name' => $name,
                'name_en' => $nameEn,
                'can_submit_rkap' => $canSubmit,
                'requires_approval' => $requiresApproval,
                'approval_role_name' => $roleName,
                'is_summary_level' => $isSummary,
                'is_active' => true,
            ],
        );
    }
}
