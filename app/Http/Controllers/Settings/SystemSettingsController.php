<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\DataMigrationImportAction;
use App\Actions\Settings\SettingsActions;
use App\Http\Controllers\Controller;
use App\Queries\Settings\SettingsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly SettingsQuery $query,
        private readonly SettingsActions $actions,
    ) {}

    public function satuans(Request $request): Response
    {
        return Inertia::render('Settings/Satuans', $this->query->satuans(
            (string) $request->query('search', '')
        ));
    }

    public function storeSatuan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('satuans', 'name')->whereNull('deleted_at')],
            'description' => 'nullable|string',
        ]);

        $this->actions->saveSatuan(null, $validated);

        return back()->with('success', __('Satuan berhasil ditambahkan.'));
    }

    public function updateSatuan(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('satuans', 'name')->ignore($id)->whereNull('deleted_at')],
            'description' => 'nullable|string',
        ]);

        $this->actions->saveSatuan($id, $validated);

        return back()->with('success', __('Satuan berhasil diperbarui.'));
    }

    public function destroySatuan(int $id): RedirectResponse
    {
        $this->actions->deleteSatuan($id);

        return back()->with('success', __('Satuan berhasil dihapus.'));
    }

    public function brand(): Response
    {
        return Inertia::render('Settings/Brand', $this->query->brand());
    }

    public function updateBrandDetails(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => 'required|string|max:150',
            'company_short_name' => 'required|string|max:50',
            'company_tagline' => 'nullable|string|max:255',
            'theme_primary' => ['required', 'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i'],
            'theme_dark' => ['required', 'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i'],
            'theme_accent' => ['required', 'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i'],
        ]);

        $this->actions->saveBrandDetails($validated);

        return back()->with('success', __('Informasi brand & warna berhasil disimpan!'));
    }

    public function uploadBrandLogo(Request $request, string $type): RedirectResponse
    {
        abort_unless(in_array($type, ['sidebar', 'navbar', 'login', 'login_hero', 'avatar', 'favicon'], true), 404);

        $request->validate([
            'file' => 'required|image|max:2048|mimes:png,jpg,jpeg,webp,svg',
        ], [
            'file.image' => __('File harus berupa gambar (PNG, JPG, JPEG, WebP, SVG).'),
            'file.max' => __('Ukuran file maksimal adalah 2MB.'),
        ]);

        $this->actions->uploadBrandLogo($type, $request->file('file'));

        return back()->with('success', __('Logo berhasil diperbarui!'));
    }

    public function resetBrandLogo(string $type): RedirectResponse
    {
        abort_unless(in_array($type, ['sidebar', 'navbar', 'login', 'login_hero', 'avatar', 'favicon'], true), 404);

        $this->actions->resetBrandLogo($type);

        return back()->with('success', __('Logo dikembalikan ke konfigurasi default (.env)!'));
    }

    public function resetAllBrand(): RedirectResponse
    {
        $this->actions->resetAllBrandToEnv();

        return back()->with('success', __('Seluruh pengaturan brand dikembalikan ke default (.env)!'));
    }

    public function sso(): Response
    {
        return Inertia::render('Settings/SsoSettings', $this->query->sso());
    }

    public function updateSso(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'google_enabled' => 'required|boolean',
            'client_id' => 'nullable|string|max:255|required_if:google_enabled,true',
            'client_secret' => 'nullable|string|max:255',
            'redirect_uri' => 'nullable|string|max:500',
            'allowed_domains' => 'nullable|string|max:500',
        ], [
            'client_id.required_if' => __('Google Client ID wajib diisi saat SSO diaktifkan.'),
        ]);

        if (!empty($validated['google_enabled']) && trim((string) ($validated['client_secret'] ?? '')) === '' && !\App\Helpers\SsoHelper::hasClientSecret()) {
            return back()->withErrors([
                'client_secret' => __('Google Client Secret wajib diisi saat mengaktifkan SSO pertama kali.'),
            ])->withInput();
        }

        $this->actions->saveSsoSettings($validated);

        return back()->with('success', __('Pengaturan SSO Google Workspace berhasil disimpan!'));
    }

    public function resetSso(): RedirectResponse
    {
        $this->actions->resetSsoSettings();

        return back()->with('success', __('Pengaturan SSO Google Workspace dikembalikan ke default (.env)!'));
    }

    public function dataMigration(): Response
    {
        return Inertia::render('Settings/DataMigrationUpload', [
            'imported' => false,
            'importSummary' => null,
            'errorsList' => [],
        ]);
    }

    public function importDataMigration(Request $request, DataMigrationImportAction $importer): Response
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        $result = $importer->execute($request->file('file'), $request->user()?->id);

        if ($result['ok']) {
            session()->flash('success', __('Import data migrasi RKAP berhasil dijalankan!'));
        } else {
            session()->flash('error', __('Validasi data migrasi menemukan kesalahan.'));
        }

        return Inertia::render('Settings/DataMigrationUpload', [
            'imported' => $result['ok'],
            'importSummary' => $result['summary'] ?: null,
            'errorsList' => $result['errors'],
        ]);
    }
}
