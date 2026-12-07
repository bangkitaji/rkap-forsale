<?php

namespace App\Http\Middleware;

use App\Helpers\OrgLabelHelper;
use App\Services\BrandSettingsService;
use App\Services\I18nVersionService;
use App\Services\NavigationService;
use App\Services\OrgTreeService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Root Blade template used exclusively by migrated Inertia/React pages.
     * Legacy Livewire/Blade pages continue using layouts/commonMaster.blade.php.
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly BrandSettingsService $brandService,
        private readonly NavigationService $navigationService,
        private readonly I18nVersionService $i18nService,
    ) {}

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props shared once per browser session / full page visit (Inertia v3).
     *
     * @return array<string, mixed>
     */
    public function shareOnce(Request $request): array
    {
        return [];
    }

    /**
     * Compact shared props sent on every Inertia visit (< 5 KB).
     * Translations (92 KB en.json / 52 KB id.json) are NOT inlined here —
     * they are loaded once and cached in the browser via /i18n/{locale}.json?v={hash}.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'rkapConfig' => fn () => [
                'org_labels' => OrgLabelHelper::all(),
                'org_levels' => Schema::hasTable('organization_levels')
                    ? OrgTreeService::levels()->map(fn ($lvl) => [
                        'id' => $lvl->id,
                        'depth' => $lvl->depth,
                        'code' => $lvl->code,
                        'name' => $lvl->name,
                        'name_en' => $lvl->name_en,
                        'can_submit_rkap' => (bool) $lvl->can_submit_rkap,
                        'requires_approval' => (bool) $lvl->requires_approval,
                        'is_summary_level' => (bool) $lvl->is_summary_level,
                    ])->values()->all()
                    : [],
                'role_labels' => config('rkap.role_labels'),
                'forex_coa_codes' => config('rkap.forex_coa_codes'),
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'position' => $user->position,
                    'organization_name' => $user->organization_name,
                    'must_change_password' => (bool) $user->must_change_password,
                    'roles' => $user->getRoleNames()->values()->all(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                    'flags' => [
                        'is_admin' => $user->isAdmin(),
                        'is_kepala_biro' => $user->isKepalaBiro(),
                        'is_kepala_departemen' => $user->isKepalaDepartemen(),
                        'is_direksi' => $user->isDireksi(),
                        'is_verifikator' => $user->isVerifikator(),
                        'is_direktur_utama' => $user->isDirekturUtama(),
                        'is_direktur_finance' => $user->isDirekturFinance(),
                    ],
                ] : null,
            ],
            'brand' => fn () => $this->brandService->forFrontend(),
            'locale' => $locale,
            'i18nVersion' => fn () => $this->i18nService->hash($locale),
            'currentRoute' => fn () => $request->route()?->getName(),
            'navigation' => fn () => $user ? $this->navigationService->forUser($user) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'force_password_change' => fn () => $request->session()->get('force_password_change'),
                'message_profile' => fn () => $request->session()->get('message_profile'),
                'message_security' => fn () => $request->session()->get('message_security'),
            ],
        ];
    }
}
