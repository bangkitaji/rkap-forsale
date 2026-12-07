<?php

namespace App\Services;

use App\Helpers\OrgLabelHelper;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class NavigationService
{
    /**
     * Route slugs that have been migrated to Inertia/React.
     * Sidebar links pointing to these slugs use SPA Inertia <Link prefetch="hover">,
     * while unmigrated legacy Livewire/Blade routes use standard <a href> navigation.
     *
     * Expand this list as Wave 2, 3, and 4 pages are migrated.
     *
     * @var list<string>
     */
    public const INERTIA_SLUGS = [
        'my-profile',
        'dashboard-analytics',
        'analytics-report',
        'analytics-cashflow',
        'analytics-cashflow-matrix',
        'analytics-reconciliation',
        'analytics-capex',
        'analytics-cds-report',
        'analytics-opening-balance-form',
        'analytics-balance-sheet',
        'analytics-summary-dept-pl-capex',
        'analytics-summary-dept-cashflow',
        'rkap-dashboard',
        'dashboard-rkap',
        'rkap-periods',
        'rkap-closing-periods',
        'rkap-submissions',
        'rkap-submissions-create',
        'rkap-submissions-edit',
        'rkap-submissions-review',
        'rkap-submissions-approval-review',
        'rkap-submissions-versions',
        'rkap-submissions-bulk-upload',
        'rkap-submissions-compilation',
        'rkap-trend',
        'rkap-requests',
        'rkap-projections',
        'rkap-projection-history',
        'rkap-projection-upload',
        'rkap-realization-upload',
        'rkap-budget-transfers',
        'rkap-budget-transfers-create',
        'rkap-budget-transfers-review',
        // Master Data (Phase 4)
        'master-data.work-plans',
        'master-data.activities',
        'master-data.coa.coas',
        'master-data.coa.coa-groups',
        'master-data.coa-profit-loss-mapping',
        'master-data.coa.activity-coa-mapping',
        // Settings (Phase 4)
        'settings-user-management',
        'settings-user-management-users',
        'settings-user-management-roles',
        'settings-user-management-permissions',
        'settings-organization',
        'settings-organization-levels',
        'settings-organization-units',
        'settings-organization-directorates',
        'settings-organization-departments',
        'settings-organization-bureaus',
        'settings-satuans',
        'settings-data-migration-upload',
        'settings-brand',
        'settings-sso',
        'settings-report-groups',
        'settings-cashflow-groups',
        'settings-difference-groups',
        'settings-cds-groups',
    ];

    /**
     * Map legacy Boxicons classes in verticalMenu.json to clean Lucide icon names.
     *
     * @var array<string, string>
     */
    private const ICON_MAP = [
        'bx-home-smile' => 'bar-chart-3',
        'bx-chart' => 'pie-chart',
        'bx-file' => 'file-spreadsheet',
        'bx-grid' => 'table-2',
        'bx-wallet' => 'wallet',
        'bx-layer' => 'layers',
        'bx-wallet-alt' => 'landmark',
        'bx-bar-chart-square' => 'scale',
        'bx-buildings' => 'building-2',
        'bx-bar-chart-alt-2' => 'layout-dashboard',
        'bx-git-merge' => 'git-branch',
        'bx-trending-up' => 'trending-up',
        'bx-calculator' => 'calculator',
        'bx-transfer' => 'arrow-left-right',
        'bx-briefcase' => 'briefcase',
        'bx-git-pull-request' => 'git-pull-request',
        'bx-task' => 'clipboard-list',
        'bx-list-check' => 'list-checks',
        'bx-spreadsheet' => 'sheet',
        'bx-group' => 'folder-tree',
        'bx-link' => 'link-2',
        'bx-user-circle' => 'users',
        'bx-building' => 'network',
        'bx-cog' => 'settings',
        'bx-palette' => 'palette',
        'bx-shield-quarter' => 'shield-check',
        'bx-calendar' => 'calendar',
        'bx-time-five' => 'clock',
        'bx-receipt' => 'receipt',
        'bx-coin-stack' => 'coins',
        'bx-coin' => 'ruler',
        'bx-upload' => 'upload',
    ];

    /**
     * Cached stdClass structure for legacy Blade MenuServiceProvider compatibility.
     */
    public function rawMenuObject(): object
    {
        $path = base_path('resources/menu/verticalMenu.json');
        $mtime = @filemtime($path) ?: 0;

        return Cache::rememberForever("app:menu:vertical_obj:{$mtime}", function () use ($path) {
            return json_decode((string) file_get_contents($path));
        });
    }

    /**
     * Cached associative array structure of verticalMenu.json.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rawMenuArray(): array
    {
        $path = base_path('resources/menu/verticalMenu.json');
        $mtime = @filemtime($path) ?: 0;

        return Cache::rememberForever("app:menu:vertical_arr:{$mtime}", function () use ($path) {
            $decoded = json_decode((string) file_get_contents($path), true);

            return is_array($decoded['menu'] ?? null) ? $decoded['menu'] : [];
        });
    }

    /**
     * Build permission-filtered navigation items for the Inertia React sidebar.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        $raw = $this->rawMenuArray();
        $result = [];

        foreach ($raw as $item) {
            $filtered = $this->transformItem($item, $user);
            if ($filtered !== null) {
                $result[] = $filtered;
            }
        }

        // Remove orphaned menu headers (headers with no following items before next header or end)
        $cleaned = [];
        $count = count($result);
        for ($i = 0; $i < $count; $i++) {
            $curr = $result[$i];
            if (($curr['type'] ?? '') === 'header') {
                $next = $result[$i + 1] ?? null;
                if (!$next || ($next['type'] ?? '') === 'header') {
                    continue;
                }
            }
            $cleaned[] = $curr;
        }

        return $cleaned;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>|null
     */
    private function transformItem(array $item, User $user): ?array
    {
        if (!empty($item['permission']) && !$user->can($item['permission'])) {
            return null;
        }

        if (isset($item['menuHeader'])) {
            return [
                'type' => 'header',
                'label' => $item['menuHeader'],
            ];
        }

        $children = [];
        if (!empty($item['submenu']) && is_array($item['submenu'])) {
            foreach ($item['submenu'] as $sub) {
                $child = $this->transformItem($sub, $user);
                if ($child !== null) {
                    $children[] = $child;
                }
            }

            if (empty($children) && empty($item['url'])) {
                return null;
            }
        }

        $slugs = is_array($item['slug'] ?? null)
            ? $item['slug']
            : (isset($item['slug']) ? [$item['slug']] : []);

        $url = isset($item['url']) ? '/' . ltrim((string) $item['url'], '/') : null;
        $isInertia = !empty(array_intersect($slugs, self::INERTIA_SLUGS));
        $label = $item['name'] ?? '';
        if ($label === 'Summary Department' && OrgLabelHelper::level2() !== 'Departemen') {
            $label = 'Summary ' . OrgLabelHelper::level2();
        }

        return [
            'type' => 'item',
            'label' => $label,
            'url' => $url,
            'icon' => $this->resolveIcon((string) ($item['icon'] ?? '')),
            'slugs' => $slugs,
            'inertia' => $isInertia,
            'children' => $children,
        ];
    }

    private function resolveIcon(string $rawIcon): string
    {
        foreach (self::ICON_MAP as $bxClass => $lucide) {
            if (str_contains($rawIcon, $bxClass)) {
                return $lucide;
            }
        }

        return 'circle';
    }
}
