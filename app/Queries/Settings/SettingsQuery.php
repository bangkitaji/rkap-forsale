<?php

namespace App\Queries\Settings;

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
use App\Models\OrganizationLevel;
use App\Models\OrganizationUnit;
use App\Models\ReportGroup;
use App\Models\Satuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SettingsQuery
{
    public function users(string $search = '', int $perPage = 10): array
    {
        $users = User::with([
            'roles:id,name',
            'organizationUnit.level:id,depth,name',
            'bureau:id,name,code',
            'department:id,name,code',
            'directorate:id,name,code',
        ])
            ->search('name|email', $search)
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $users->getCollection()->transform(function (User $u) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'position' => $u->position,
                'organization_unit_id' => $u->organization_unit_id,
                'organization_unit_name' => $u->organizationUnit?->name ?? $u->organization_name,
                'organization_unit_path' => $u->organizationUnit?->path,
                'bureau_id' => $u->bureau_id,
                'department_id' => $u->department_id,
                'directorate_id' => $u->directorate_id,
                'google_linked' => !empty($u->google_id),
                'has_local_password' => $u->hasLocalPassword(),
                'roles' => $u->roles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values()->all(),
                'bureau' => $u->bureau ? ['id' => $u->bureau->id, 'code' => $u->bureau->code, 'name' => $u->bureau->name] : null,
                'department' => $u->department ? ['id' => $u->department->id, 'code' => $u->department->code, 'name' => $u->department->name] : null,
                'directorate' => $u->directorate ? ['id' => $u->directorate->id, 'code' => $u->directorate->code, 'name' => $u->directorate->name] : null,
            ];
        });

        $orgLevels = Schema::hasTable('organization_levels')
            ? OrganizationLevel::active()->ordered()->get(['id', 'depth', 'code', 'name', 'can_submit_rkap', 'requires_approval', 'is_summary_level'])
            : collect();
        $orgUnits = Schema::hasTable('organization_units')
            ? OrganizationUnit::active()->orderBy('depth')->orderBy('code')->get(['id', 'organization_level_id', 'parent_id', 'code', 'name', 'depth', 'path'])
            : collect();

        return [
            'tab' => 'users',
            'users' => $users,
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'orgLevels' => $orgLevels,
            'orgUnits' => $orgUnits,
            'bureaus' => Bureau::active()->orderBy('name')->get(['id', 'department_id', 'code', 'name']),
            'departments' => Department::active()->orderBy('name')->get(['id', 'directorate_id', 'code', 'name']),
            'directorates' => Directorate::active()->orderBy('name')->get(['id', 'code', 'name']),
            'filters' => ['search' => $search],
        ];
    }

    public function roles(string $search = '', int $perPage = 10): array
    {
        $roles = Role::with('permissions:id,name')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(DB::raw('LOWER(name)'), 'like', '%' . strtolower($search) . '%');
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'tab' => 'roles',
            'roles' => $roles,
            'permissions' => Permission::orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search],
        ];
    }

    public function permissions(string $search = '', int $perPage = 10): array
    {
        $permissions = Permission::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(DB::raw('LOWER(name)'), 'like', '%' . strtolower($search) . '%');
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'tab' => 'permissions',
            'permissions' => $permissions,
            'filters' => ['search' => $search],
        ];
    }

    public function organizationUnits(?int $levelId = null, string $view = 'units', string $search = '', int $perPage = 15): array
    {
        $levels = OrganizationLevel::withCount('units')->ordered()->get();
        $activeLevel = $levelId
            ? $levels->firstWhere('id', $levelId)
            : $levels->first();

        $unitsQuery = OrganizationUnit::with(['level:id,depth,name', 'parent:id,code,name,depth'])
            ->withCount(['children', 'users', 'rkapSubmissions'])
            ->search('name|code', $search);

        if ($view === 'tree') {
            $allUnits = $unitsQuery->orderBy('depth')->orderBy('code')->get();
            $paginatedUnits = null;
        } else {
            if ($activeLevel) {
                $unitsQuery->where('organization_level_id', $activeLevel->id);
            }
            $paginatedUnits = $unitsQuery->orderBy('code')->paginate($perPage)->withQueryString();
            $allUnits = null;
        }

        $parentOptions = OrganizationUnit::active()
            ->when($activeLevel && $activeLevel->depth > 1, fn ($q) => $q->where('depth', $activeLevel->depth - 1))
            ->orderBy('depth')
            ->orderBy('code')
            ->get(['id', 'organization_level_id', 'parent_id', 'code', 'name', 'depth']);

        $allActiveUnits = OrganizationUnit::active()
            ->orderBy('depth')
            ->orderBy('code')
            ->get(['id', 'organization_level_id', 'parent_id', 'code', 'name', 'depth']);

        return [
            'tab' => $view === 'tree' ? 'tree' : 'units',
            'levels' => $levels,
            'activeLevelId' => $activeLevel?->id,
            'units' => $paginatedUnits,
            'treeUnits' => $allUnits,
            'parentOptions' => $parentOptions,
            'allUnits' => $allActiveUnits,
            'roles' => Role::orderBy('name')->pluck('name')->values()->all(),
            'orgLabelMeta' => $this->orgLabelMeta(),
            'filters' => ['search' => $search],
        ];
    }

    public function organizationLevels(): array
    {
        return [
            'tab' => 'levels',
            'levels' => OrganizationLevel::withCount('units')->ordered()->get(),
            'roles' => Role::orderBy('name')->pluck('name')->values()->all(),
            'orgLabelMeta' => $this->orgLabelMeta(),
            'filters' => ['search' => ''],
        ];
    }

    public function directorates(string $search = '', int $perPage = 10): array
    {
        return [
            'tab' => 'directorates',
            'directorates' => Directorate::withCount(['departments', 'users'])
                ->search('name|code', $search)
                ->orderBy('code')
                ->paginate($perPage)
                ->withQueryString(),
            'orgLabelMeta' => $this->orgLabelMeta(),
            'filters' => ['search' => $search],
        ];
    }

    public function departments(string $search = '', int $perPage = 10): array
    {
        return [
            'tab' => 'departments',
            'departments' => Department::with('directorate:id,code,name')
                ->withCount(['bureaus', 'users'])
                ->search('name|code', $search)
                ->orderBy('code')
                ->paginate($perPage)
                ->withQueryString(),
            'directorates' => Directorate::active()->orderBy('name')->get(['id', 'code', 'name']),
            'orgLabelMeta' => $this->orgLabelMeta(),
            'filters' => ['search' => $search],
        ];
    }

    public function bureaus(string $search = '', int $perPage = 10): array
    {
        return [
            'tab' => 'bureaus',
            'bureaus' => Bureau::with('department.directorate:id,code,name')
                ->withCount('users')
                ->search('name|code', $search)
                ->orderBy('code')
                ->paginate($perPage)
                ->withQueryString(),
            'departments' => Department::with('directorate:id,code,name')->active()->orderBy('name')->get(['id', 'directorate_id', 'code', 'name']),
            'orgLabelMeta' => $this->orgLabelMeta(),
            'filters' => ['search' => $search],
        ];
    }

    /**
     * @return array{defaults: array{level_1: string, level_2: string, level_3: string}, isCustom: bool}
     */
    private function orgLabelMeta(): array
    {
        return [
            'defaults' => OrgLabelHelper::defaults(),
            'isCustom' => OrgLabelHelper::isCustom(),
        ];
    }

    public function satuans(string $search = '', int $perPage = 10): array
    {
        return [
            'satuans' => Satuan::search('name|description', $search)
                ->orderBy('name')
                ->paginate($perPage)
                ->withQueryString(),
            'filters' => ['search' => $search],
        ];
    }

    public function brand(): array
    {
        return [
            'details' => [
                'company_name' => BrandHelper::companyName(),
                'company_short_name' => BrandHelper::companyShortName(),
                'company_tagline' => BrandHelper::companyTagline(),
                'theme_primary' => BrandHelper::themePrimary(),
                'theme_dark' => BrandHelper::themeDark(),
                'theme_accent' => BrandHelper::themeAccent(),
            ],
            'logos' => collect(['sidebar', 'navbar', 'login', 'login_hero', 'avatar', 'favicon'])
                ->mapWithKeys(fn (string $type) => [
                    $type => [
                        'url' => BrandHelper::logo($type),
                        'isCustom' => BrandHelper::isCustom($type),
                    ],
                ])
                ->all(),
        ];
    }

    public function sso(): array
    {
        return [
            'sso' => SsoHelper::forSettingsUi(),
        ];
    }

    public function reportGroups(
        string $activeTab = 'groups',
        string $search = '',
        string $searchMapping = '',
        string $filterReportGroup = '',
        string $searchCashflow = '',
        string $filterCashflowReportGroup = '',
        int $perPage = 10
    ): array {
        $reportGroups = ReportGroup::query()
            ->withCount(['coaGroups', 'cashflowGroups'])
            ->search('code|name|type', $search)
            ->orderBy('type')
            ->orderBy('code')
            ->paginate($perPage, ['*'], 'groups_page')
            ->withQueryString();

        $coaGroupsQuery = CoaGroup::query()->with('reportGroup:id,code,name,type');
        if ($searchMapping !== '') {
            $coaGroupsQuery->search('code|name', $searchMapping);
        }
        if ($filterReportGroup === 'unmapped') {
            $coaGroupsQuery->whereNull('report_group_id');
        } elseif ($filterReportGroup !== '') {
            $coaGroupsQuery->where('report_group_id', $filterReportGroup);
        }

        $cashflowGroupsQuery = CashflowGroup::query()->with('reportGroup:id,code,name,type');
        if ($searchCashflow !== '') {
            $cashflowGroupsQuery->search('code|name', $searchCashflow);
        }
        if ($filterCashflowReportGroup === 'unmapped') {
            $cashflowGroupsQuery->whereNull('report_group_id');
        } elseif ($filterCashflowReportGroup !== '') {
            $cashflowGroupsQuery->where('report_group_id', $filterCashflowReportGroup);
        }

        return [
            'activeTab' => in_array($activeTab, ['groups', 'mapping', 'cashflow'], true) ? $activeTab : 'groups',
            'reportGroups' => $reportGroups,
            'coaGroups' => $coaGroupsQuery->orderBy('code')->paginate($perPage, ['*'], 'mapping_page')->withQueryString(),
            'cashflowGroups' => $cashflowGroupsQuery->orderBy('code')->paginate($perPage, ['*'], 'cashflow_page')->withQueryString(),
            'allReportGroups' => ReportGroup::orderBy('type')->orderBy('name')->get(['id', 'code', 'name', 'type']),
            'filters' => [
                'search' => $search,
                'search_mapping' => $searchMapping,
                'filter_report_group' => $filterReportGroup,
                'search_cashflow' => $searchCashflow,
                'filter_cashflow_report_group' => $filterCashflowReportGroup,
            ],
        ];
    }

    public function cashflowGroups(
        string $activeTab = 'groups',
        string $search = '',
        string $searchMapping = '',
        string $filterCashflowGroup = '',
        int $perPage = 10
    ): array {
        $cashflowGroups = CashflowGroup::query()
            ->withCount('coas')
            ->search('code|name', $search)
            ->orderBy('code')
            ->paginate($perPage, ['*'], 'groups_page')
            ->withQueryString();

        $coasQuery = Coa::query()->with(['cashflowGroup:id,code,name', 'coaGroup:id,code,name']);
        if ($searchMapping !== '') {
            $coasQuery->search('code|title', $searchMapping);
        }
        if ($filterCashflowGroup === 'unmapped') {
            $coasQuery->whereNull('cashflow_group_id');
        } elseif ($filterCashflowGroup !== '') {
            $coasQuery->where('cashflow_group_id', $filterCashflowGroup);
        }

        return [
            'activeTab' => in_array($activeTab, ['groups', 'mapping'], true) ? $activeTab : 'groups',
            'cashflowGroups' => $cashflowGroups,
            'coas' => $coasQuery->orderBy('code')->paginate($perPage, ['*'], 'mapping_page')->withQueryString(),
            'allCashflowGroups' => CashflowGroup::orderBy('code')->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search,
                'search_mapping' => $searchMapping,
                'filter_cashflow_group' => $filterCashflowGroup,
            ],
        ];
    }

    public function differenceGroups(
        string $activeTab = 'groups',
        string $search = '',
        string $searchMapping = '',
        string $filterDifferenceGroup = '',
        int $perPage = 10
    ): array {
        $differenceGroups = DifferenceGroup::query()
            ->withCount('coas')
            ->search('code|name', $search)
            ->orderBy('code')
            ->paginate($perPage, ['*'], 'groups_page')
            ->withQueryString();

        $coasQuery = Coa::query()->with(['differenceGroups:id,code,name', 'coaGroup:id,code,name']);
        if ($searchMapping !== '') {
            $coasQuery->search('code|title', $searchMapping);
        }
        if ($filterDifferenceGroup === 'unmapped') {
            $coasQuery->whereDoesntHave('differenceGroups');
        } elseif ($filterDifferenceGroup !== '') {
            $coasQuery->whereHas('differenceGroups', fn ($q) => $q->where('difference_groups.id', $filterDifferenceGroup));
        }

        return [
            'activeTab' => in_array($activeTab, ['groups', 'mapping'], true) ? $activeTab : 'groups',
            'differenceGroups' => $differenceGroups,
            'coas' => $coasQuery->orderBy('code')->paginate($perPage, ['*'], 'mapping_page')->withQueryString(),
            'allDifferenceGroups' => DifferenceGroup::orderBy('code')->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search,
                'search_mapping' => $searchMapping,
                'filter_difference_group' => $filterDifferenceGroup,
            ],
        ];
    }

    public function cdsGroups(
        string $activeTab = 'groups',
        string $search = '',
        string $searchMapping = '',
        int $perPage = 10
    ): array {
        $cdsGroups = CdsGroup::query()
            ->with(['coaGroups:id,code,name,cds_group_id', 'cashflowGroups:id,code,name,cds_group_id'])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $lower = '%' . strtolower($search) . '%';
                $sub->where(DB::raw('LOWER(code)'), 'like', $lower)
                    ->orWhere(DB::raw('LOWER(name)'), 'like', $lower);
            }))
            ->orderBy('code')
            ->paginate($perPage, ['*'], 'groups_page')
            ->withQueryString();

        $mappedCdsGroups = CdsGroup::query()
            ->with(['coaGroups:id,code,name,cds_group_id', 'cashflowGroups:id,code,name,cds_group_id'])
            ->when($searchMapping !== '', fn ($q) => $q->where(function ($sub) use ($searchMapping) {
                $lower = '%' . strtolower($searchMapping) . '%';
                $sub->where(DB::raw('LOWER(code)'), 'like', $lower)
                    ->orWhere(DB::raw('LOWER(name)'), 'like', $lower);
            }))
            ->orderBy('code')
            ->paginate($perPage, ['*'], 'mapping_page')
            ->withQueryString();

        return [
            'activeTab' => in_array($activeTab, ['groups', 'mapping'], true) ? $activeTab : 'groups',
            'cdsGroups' => $cdsGroups,
            'mappedCdsGroups' => $mappedCdsGroups,
            'allCoaGroups' => CoaGroup::orderBy('code')->get(['id', 'code', 'name', 'cds_group_id']),
            'allCashflowGroups' => CashflowGroup::orderBy('code')->get(['id', 'code', 'name', 'cds_group_id']),
            'filters' => [
                'search' => $search,
                'search_mapping' => $searchMapping,
            ],
        ];
    }
}
