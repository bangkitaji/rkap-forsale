<?php

namespace App\Actions\Settings;

use App\Helpers\BrandHelper;
use App\Helpers\OrgLabelHelper;
use App\Helpers\SsoHelper;
use App\Models\Bureau;
use App\Models\CashflowGroup;
use App\Models\CdsGroup;
use App\Models\Coa;
use App\Models\CoaGroup;
use App\Models\Department;
use App\Models\DifferenceGroup;
use App\Models\Directorate;
use App\Models\ReportGroup;
use App\Models\Satuan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SettingsActions
{
    public function saveUser(?int $id, array $data, ?int $performedBy): User
    {
        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'position' => $data['position'] ?? null,
            'bureau_id' => null,
            'department_id' => null,
            'directorate_id' => null,
        ];

        $orgType = $data['organization_type'] ?? '';
        if ($orgType === 'bureau' && !empty($data['bureau_id'])) {
            $payload['bureau_id'] = (int) $data['bureau_id'];
        } elseif ($orgType === 'department' && !empty($data['department_id'])) {
            $payload['department_id'] = (int) $data['department_id'];
        } elseif ($orgType === 'directorate' && !empty($data['directorate_id'])) {
            $payload['directorate_id'] = (int) $data['directorate_id'];
        }

        if (!empty($data['sso_only'])) {
            $payload['password'] = null;
            $payload['must_change_password'] = false;
        } elseif (!empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
            $payload['must_change_password'] = true;
        }

        $user = User::updateOrCreate(['id' => $id], $payload);
        $roles = $data['roles'] ?? [];
        $user->syncRoles($roles);

        Log::info($id ? 'User updated in settings' : 'User created in settings', [
            'user_id' => $user->id,
            'email' => $user->email,
            'roles' => $roles,
            'performed_by' => $performedBy,
        ]);

        return $user;
    }

    public function deleteUser(int $id, ?int $performedBy): void
    {
        $user = User::findOrFail($id);
        $email = $user->email;
        $user->delete();

        Log::info('User deleted in settings', [
            'user_id' => $id,
            'email' => $email,
            'performed_by' => $performedBy,
        ]);
    }

    public function saveRole(?int $id, string $name, array $permissions): Role
    {
        if ($id) {
            $role = Role::findOrFail($id);
            $role->update(['name' => $name]);
        } else {
            $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        }

        $role->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    public function deleteRole(int $id): void
    {
        Role::findOrFail($id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function savePermission(?int $id, string $name): Permission
    {
        if ($id) {
            $permission = Permission::findOrFail($id);
            $permission->update(['name' => $name]);
        } else {
            $permission = Permission::create(['name' => $name, 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $permission;
    }

    public function deletePermission(int $id): void
    {
        Permission::findOrFail($id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function saveDirectorate(?int $id, array $data): Directorate
    {
        return Directorate::updateOrCreate(
            ['id' => $id],
            [
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => !empty($data['description']) ? $data['description'] : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]
        );
    }

    public function toggleDirectorateActive(int $id): Directorate
    {
        $directorate = Directorate::findOrFail($id);
        $directorate->update(['is_active' => !$directorate->is_active]);

        return $directorate;
    }

    public function deleteDirectorate(int $id): void
    {
        Directorate::findOrFail($id)->delete();
    }

    public function saveDepartment(?int $id, array $data): Department
    {
        return Department::updateOrCreate(
            ['id' => $id],
            [
                'directorate_id' => (int) $data['directorate_id'],
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => !empty($data['description']) ? $data['description'] : null,
                'is_verifier' => (bool) ($data['is_verifier'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]
        );
    }

    public function deleteDepartment(int $id): void
    {
        Department::findOrFail($id)->delete();
    }

    public function saveBureau(?int $id, array $data): Bureau
    {
        return Bureau::updateOrCreate(
            ['id' => $id],
            [
                'department_id' => (int) $data['department_id'],
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => !empty($data['description']) ? $data['description'] : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]
        );
    }

    public function deleteBureau(int $id): void
    {
        Bureau::findOrFail($id)->delete();
    }

    public function saveSatuan(?int $id, array $data): Satuan
    {
        return Satuan::updateOrCreate(
            ['id' => $id],
            [
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
            ]
        );
    }

    public function deleteSatuan(int $id): void
    {
        Satuan::findOrFail($id)->delete();
    }

    public function saveBrandDetails(array $data): void
    {
        Setting::set('brand_company_name', $data['company_name']);
        Setting::set('brand_company_short_name', $data['company_short_name']);
        Setting::set('brand_company_tagline', $data['company_tagline'] ?? '');
        Setting::set('brand_theme_primary', $data['theme_primary']);
        Setting::set('brand_theme_dark', $data['theme_dark']);
        Setting::set('brand_theme_accent', $data['theme_accent']);
        Setting::clearCache();
    }

    public function uploadBrandLogo(string $type, UploadedFile $file): void
    {
        BrandHelper::saveUploadedLogo($type, $file);
        Setting::clearCache();
    }

    public function resetBrandLogo(string $type): void
    {
        BrandHelper::resetLogo($type);
        Setting::clearCache();
    }

    public function resetAllBrandToEnv(): void
    {
        $keys = [
            'brand_company_name',
            'brand_company_short_name',
            'brand_company_tagline',
            'brand_theme_primary',
            'brand_theme_dark',
            'brand_theme_accent',
            'brand_logo_sidebar',
            'brand_logo_navbar',
            'brand_logo_login',
            'brand_logo_login_hero',
            'brand_logo_avatar',
            'brand_logo_favicon',
        ];

        foreach (['sidebar', 'navbar', 'login', 'login_hero', 'avatar', 'favicon'] as $t) {
            BrandHelper::resetLogo($t);
        }

        Setting::whereIn('key', $keys)->delete();
        Setting::clearCache();
    }

    public function saveOrgLabels(array $data): void
    {
        Setting::set(OrgLabelHelper::KEY_LEVEL_1, trim((string) $data['level_1']));
        Setting::set(OrgLabelHelper::KEY_LEVEL_2, trim((string) $data['level_2']));
        Setting::set(OrgLabelHelper::KEY_LEVEL_3, trim((string) $data['level_3']));
        Setting::clearCache();
    }

    public function resetOrgLabels(): void
    {
        Setting::whereIn('key', [
            OrgLabelHelper::KEY_LEVEL_1,
            OrgLabelHelper::KEY_LEVEL_2,
            OrgLabelHelper::KEY_LEVEL_3,
        ])->delete();
        Setting::clearCache();
    }

    public function saveSsoSettings(array $data): void
    {
        SsoHelper::saveSettings($data);
    }

    public function resetSsoSettings(): void
    {
        SsoHelper::resetToEnv();
    }

    public function saveReportGroup(?int $id, array $data): ReportGroup
    {
        return ReportGroup::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'type' => $data['type'],
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
            ]
        );
    }

    public function deleteReportGroup(int $id): void
    {
        $group = ReportGroup::findOrFail($id);
        if ($group->coaGroups()->exists()) {
            throw new \RuntimeException(__('Gagal menghapus. Report Group ini masih digunakan oleh beberapa COA Group.'));
        }

        $group->delete();
    }

    public function mapCoaGroupsToReportGroup(array $coaGroupIds, ?int $reportGroupId): int
    {
        if (empty($coaGroupIds)) {
            return 0;
        }

        return CoaGroup::whereIn('id', array_map('intval', $coaGroupIds))
            ->update(['report_group_id' => $reportGroupId]);
    }

    public function mapCashflowGroupsToReportGroup(array $cashflowGroupIds, ?int $reportGroupId): int
    {
        if (empty($cashflowGroupIds)) {
            return 0;
        }

        return CashflowGroup::whereIn('id', array_map('intval', $cashflowGroupIds))
            ->update(['report_group_id' => $reportGroupId]);
    }

    public function saveCashflowGroup(?int $id, array $data): CashflowGroup
    {
        return CashflowGroup::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
            ]
        );
    }

    public function deleteCashflowGroup(int $id): void
    {
        $group = CashflowGroup::findOrFail($id);
        if ($group->coas()->exists()) {
            throw new \RuntimeException(__('Gagal menghapus. Group Cashflow ini masih digunakan oleh beberapa COA.'));
        }

        $group->delete();
    }

    public function mapCoasToCashflowGroup(array $coaIds, ?int $cashflowGroupId): int
    {
        if (empty($coaIds)) {
            return 0;
        }

        return Coa::whereIn('id', array_map('intval', $coaIds))
            ->update(['cashflow_group_id' => $cashflowGroupId]);
    }

    public function saveDifferenceGroup(?int $id, array $data): DifferenceGroup
    {
        return DifferenceGroup::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
            ]
        );
    }

    public function deleteDifferenceGroup(int $id): void
    {
        $group = DifferenceGroup::findOrFail($id);
        if ($group->coas()->exists()) {
            throw new \RuntimeException(__('Gagal menghapus. Group Difference ini masih digunakan oleh beberapa COA.'));
        }

        $group->delete();
    }

    public function syncCoaDifferenceGroups(int $coaId, array $differenceGroupIds): Coa
    {
        $coa = Coa::findOrFail($coaId);
        $coa->differenceGroups()->sync(array_values(array_unique(array_map('intval', $differenceGroupIds))));

        return $coa;
    }

    public function bulkMapCoasToDifferenceGroup(array $coaIds, ?int $differenceGroupId): int
    {
        $count = 0;
        foreach (Coa::whereIn('id', array_map('intval', $coaIds))->get() as $coa) {
            if ($differenceGroupId) {
                $coa->differenceGroups()->syncWithoutDetaching([$differenceGroupId]);
            } else {
                $coa->differenceGroups()->detach();
            }
            $count++;
        }

        return $count;
    }

    public function saveCdsGroup(?int $id, array $data): CdsGroup
    {
        return CdsGroup::updateOrCreate(
            ['id' => $id],
            [
                'code' => trim((string) $data['code']),
                'name' => trim((string) $data['name']),
            ]
        );
    }

    public function deleteCdsGroup(int $id): void
    {
        CdsGroup::findOrFail($id)->delete();
    }

    public function saveCdsMapping(int $cdsGroupId, array $coaGroupIds, array $cashflowGroupIds): CdsGroup
    {
        $cdsGroup = CdsGroup::findOrFail($cdsGroupId);
        $coaIds = array_values(array_unique(array_map('intval', $coaGroupIds)));
        $cfIds = array_values(array_unique(array_map('intval', $cashflowGroupIds)));

        CoaGroup::where('cds_group_id', $cdsGroup->id)
            ->when(!empty($coaIds), fn ($q) => $q->whereNotIn('id', $coaIds))
            ->update(['cds_group_id' => null]);

        if (!empty($coaIds)) {
            CoaGroup::whereIn('id', $coaIds)->update(['cds_group_id' => $cdsGroup->id]);
        }

        CashflowGroup::where('cds_group_id', $cdsGroup->id)
            ->when(!empty($cfIds), fn ($q) => $q->whereNotIn('id', $cfIds))
            ->update(['cds_group_id' => null]);

        if (!empty($cfIds)) {
            CashflowGroup::whereIn('id', $cfIds)->update(['cds_group_id' => $cdsGroup->id]);
        }

        return $cdsGroup;
    }
}
