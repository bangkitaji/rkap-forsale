import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { ImageIcon, Palette, RotateCcw, Save, Upload } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface BrandProps {
  details: {
    company_name: string;
    company_short_name: string;
    company_tagline: string;
    theme_primary: string;
    theme_dark: string;
    theme_accent: string;
  };
  logos: Record<string, { url: string; isCustom: boolean }>;
}

const LOGO_SLOTS = [
  { key: 'sidebar', label: 'Logo Sidebar', hint: 'Ditampilkan pada sidebar kiri (horizontal / kompak).' },
  { key: 'navbar', label: 'Logo Navbar Mobile', hint: 'Ditampilkan pada bilah navigasi layar kecil.' },
  { key: 'login', label: 'Logo Halaman Login', hint: 'Ditampilkan di atas formulir masuk.' },
  { key: 'login_hero', label: 'Ilustrasi Hero Login', hint: 'Gambar latar/hero pada panel kiri halaman masuk.' },
  { key: 'avatar', label: 'Avatar Default Pengguna', hint: 'Foto profil bawaan untuk pengguna baru.' },
  { key: 'favicon', label: 'Favicon Browser', hint: 'Ikon tab browser (PNG/SVG/WEBP).' },
] as const;

export default function Brand({ details, logos }: BrandProps) {
  const { t } = useTrans();

  const [companyName, setCompanyName] = useState(details.company_name);
  const [companyShortName, setCompanyShortName] = useState(details.company_short_name);
  const [companyTagline, setCompanyTagline] = useState(details.company_tagline);
  const [themePrimary, setThemePrimary] = useState(details.theme_primary);
  const [themeDark, setThemeDark] = useState(details.theme_dark);
  const [themeAccent, setThemeAccent] = useState(details.theme_accent);
  const [saving, setSaving] = useState(false);
  const [files, setFiles] = useState<Record<string, File | null>>({});
  const [uploadingType, setUploadingType] = useState<string | null>(null);

  const handleSaveDetails = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    router.post(
      '/settings/brand/details',
      {
        company_name: companyName,
        company_short_name: companyShortName,
        company_tagline: companyTagline,
        theme_primary: themePrimary,
        theme_dark: themeDark,
        theme_accent: themeAccent,
      },
      {
        preserveScroll: true,
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleUploadLogo = (type: string) => {
    const file = files[type];
    if (!file) return;
    setUploadingType(type);
    router.post(
      `/settings/brand/logo/${type}`,
      { file },
      {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => setFiles((prev) => ({ ...prev, [type]: null })),
        onFinish: () => setUploadingType(null),
      },
    );
  };

  const handleResetLogo = (type: string) => {
    router.delete(`/settings/brand/logo/${type}`, { preserveScroll: true });
  };

  const handleResetAll = () => {
    if (!window.confirm(t('Kembalikan seluruh pengaturan identitas & logo ke konfigurasi .env default?'))) return;
    router.post('/settings/brand/reset-all', {}, { preserveScroll: true });
  };

  return (
    <AppLayout
      title={t('Pengaturan Brand')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Brand & White-Label') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Pengaturan Brand & White-Label')}</h1>
            <p className="text-sm text-muted-foreground">{t('Sesuaikan identitas perusahaan, palet warna tema, dan logo aplikasi.')}</p>
          </div>
          <Button variant="outline" onClick={handleResetAll}>
            <RotateCcw className="size-4 mr-1.5" />
            {t('Reset ke Default (.env)')}
          </Button>
        </div>

        <Card>
          <CardHeader>
            <CardTitle className="text-base flex items-center gap-2">
              <Palette className="size-4 text-primary" />
              {t('Informasi Perusahaan & Warna Tema')}
            </CardTitle>
            <CardDescription>{t('Perubahan warna langsung diterapkan pada tema sidebar dan komponen utama.')}</CardDescription>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleSaveDetails} className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label htmlFor="company-name">{t('Nama Perusahaan')}</Label>
                  <Input id="company-name" value={companyName} onChange={(e) => setCompanyName(e.target.value)} required />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="company-short">{t('Nama Singkat')}</Label>
                  <Input id="company-short" value={companyShortName} onChange={(e) => setCompanyShortName(e.target.value)} required />
                </div>
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="company-tagline">{t('Tagline Perusahaan')}</Label>
                <Input id="company-tagline" value={companyTagline} onChange={(e) => setCompanyTagline(e.target.value)} />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div className="space-y-1.5">
                  <Label>{t('Warna Utama (Primary)')}</Label>
                  <div className="flex gap-2">
                    <input
                      type="color"
                      value={themePrimary}
                      onChange={(e) => setThemePrimary(e.target.value)}
                      className="h-9 w-12 rounded border border-input bg-background p-1 cursor-pointer"
                    />
                    <Input value={themePrimary} onChange={(e) => setThemePrimary(e.target.value)} className="font-mono" />
                  </div>
                </div>
                <div className="space-y-1.5">
                  <Label>{t('Warna Gelap (Sidebar)')}</Label>
                  <div className="flex gap-2">
                    <input
                      type="color"
                      value={themeDark}
                      onChange={(e) => setThemeDark(e.target.value)}
                      className="h-9 w-12 rounded border border-input bg-background p-1 cursor-pointer"
                    />
                    <Input value={themeDark} onChange={(e) => setThemeDark(e.target.value)} className="font-mono" />
                  </div>
                </div>
                <div className="space-y-1.5">
                  <Label>{t('Warna Aksen')}</Label>
                  <div className="flex gap-2">
                    <input
                      type="color"
                      value={themeAccent}
                      onChange={(e) => setThemeAccent(e.target.value)}
                      className="h-9 w-12 rounded border border-input bg-background p-1 cursor-pointer"
                    />
                    <Input value={themeAccent} onChange={(e) => setThemeAccent(e.target.value)} className="font-mono" />
                  </div>
                </div>
              </div>
              <div className="flex justify-end">
                <Button type="submit" disabled={saving}>
                  <Save className="size-4 mr-1.5" />
                  {saving ? t('Menyimpan...') : t('Simpan Perubahan')}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>

        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {LOGO_SLOTS.map((slot) => {
            const current = logos[slot.key];
            const selectedFile = files[slot.key];
            return (
              <Card key={slot.key}>
                <CardHeader className="pb-2">
                  <div className="flex items-center justify-between gap-2">
                    <CardTitle className="text-sm flex items-center gap-1.5">
                      <ImageIcon className="size-4 text-primary" />
                      {t(slot.label)}
                    </CardTitle>
                    {current?.isCustom && <Badge variant="default">Custom</Badge>}
                  </div>
                  <CardDescription className="text-xs">{t(slot.hint)}</CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                  <div className="h-24 rounded-md border border-border bg-muted/40 flex items-center justify-center p-2 overflow-hidden">
                    {current?.url ? (
                      <img src={current.url} alt={slot.label} className="max-h-20 max-w-full object-contain" />
                    ) : (
                      <span className="text-xs text-muted-foreground">{t('Tidak ada gambar')}</span>
                    )}
                  </div>
                  <Input
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/svg+xml"
                    onChange={(e) => setFiles((prev) => ({ ...prev, [slot.key]: e.target.files?.[0] ?? null }))}
                  />
                  <div className="flex items-center justify-between gap-2">
                    <Button
                      size="sm"
                      type="button"
                      disabled={!selectedFile || uploadingType === slot.key}
                      onClick={() => handleUploadLogo(slot.key)}
                    >
                      <Upload className="size-3.5 mr-1" />
                      {uploadingType === slot.key ? t('Mengunggah...') : t('Unggah')}
                    </Button>
                    {current?.isCustom && (
                      <Button size="sm" type="button" variant="ghost" onClick={() => handleResetLogo(slot.key)}>
                        <RotateCcw className="size-3.5 mr-1" />
                        {t('Default')}
                      </Button>
                    )}
                  </div>
                </CardContent>
              </Card>
            );
          })}
        </div>
      </div>
    </AppLayout>
  );
}
