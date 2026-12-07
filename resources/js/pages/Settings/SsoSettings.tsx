import { useState, type FormEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Check, CheckCircle2, Copy, KeyRound, RotateCcw, Save, ShieldCheck } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { AppPageProps } from '@/types/inertia';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface SsoSettingsProps {
  sso: {
    google_enabled: boolean;
    client_id: string;
    has_client_secret: boolean;
    redirect_uri: string;
    default_callback_url: string;
    allowed_domains: string;
    is_ready: boolean;
    is_custom: boolean;
  };
}

export default function SsoSettings({ sso }: SsoSettingsProps) {
  const { t } = useTrans();
  const { errors } = usePage<AppPageProps>().props;

  const [googleEnabled, setGoogleEnabled] = useState(sso.google_enabled);
  const [clientId, setClientId] = useState(sso.client_id);
  const [clientSecret, setClientSecret] = useState('');
  const [redirectUri, setRedirectUri] = useState(sso.redirect_uri);
  const [allowedDomains, setAllowedDomains] = useState(sso.allowed_domains);
  const [saving, setSaving] = useState(false);
  const [copied, setCopied] = useState(false);

  const effectiveCallback = redirectUri.trim() || sso.default_callback_url;

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    router.put(
      '/settings/sso/google',
      {
        google_enabled: googleEnabled,
        client_id: clientId,
        client_secret: clientSecret,
        redirect_uri: redirectUri,
        allowed_domains: allowedDomains,
      },
      {
        preserveScroll: true,
        onSuccess: () => setClientSecret(''),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleReset = () => {
    if (!window.confirm(t('Kembalikan seluruh pengaturan SSO Google Workspace ke default (.env)?'))) return;
    setSaving(true);
    router.delete('/settings/sso/google', {
      preserveScroll: true,
      onFinish: () => setSaving(false),
    });
  };

  const copyCallback = async () => {
    try {
      await navigator.clipboard.writeText(effectiveCallback);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2000);
    } catch {
      // Clipboard unavailable
    }
  };

  return (
    <AppLayout
      title={t('SSO Google Workspace')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('SSO Google Workspace') },
      ]}
    >
      <div className="space-y-6 max-w-3xl">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">
              {t('Pengaturan SSO Google Workspace')}
            </h1>
            <p className="text-sm text-muted-foreground">
              {t('Aktifkan login Single Sign-On menggunakan akun Google Workspace perusahaan Anda.')}
            </p>
          </div>
          {sso.is_custom && (
            <Button variant="outline" onClick={handleReset} disabled={saving}>
              <RotateCcw className="size-4 mr-1.5" />
              {t('Reset ke Default (.env)')}
            </Button>
          )}
        </div>

        <Alert>
          <ShieldCheck className="size-4" />
          <AlertDescription className="text-xs leading-relaxed">
            <strong>{t('Mode Provisioning: Invite-Only.')}</strong>{' '}
            {t('Hanya pengguna yang sudah didaftarkan oleh Administrator di Manajemen Pengguna dengan email Google Workspace yang diizinkan yang dapat masuk melalui SSO.')}
          </AlertDescription>
        </Alert>

        <Card>
          <CardHeader>
            <div className="flex items-center justify-between gap-2">
              <div className="space-y-1">
                <CardTitle className="text-base flex items-center gap-2">
                  <KeyRound className="size-4 text-primary" />
                  {t('Kredensial OAuth 2.0 Google')}
                </CardTitle>
                <CardDescription>
                  {t('Dapatkan Client ID dan Client Secret dari Google Cloud Console (OAuth 2.0 Client ID - Web application).')}
                </CardDescription>
              </div>
              <Badge variant={sso.is_ready ? 'default' : 'secondary'}>
                {sso.is_ready ? t('Aktif & Siap') : t('Belum Aktif')}
              </Badge>
            </div>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleSave} className="space-y-5">
              <label className="flex items-center justify-between gap-4 rounded-lg border border-border bg-muted/30 p-3.5 cursor-pointer">
                <div>
                  <div className="text-sm font-medium text-foreground">
                    {t('Aktifkan Login Google Workspace')}
                  </div>
                  <div className="text-xs text-muted-foreground">
                    {t('Tampilkan tombol "Masuk dengan Google Workspace" di halaman login.')}
                  </div>
                </div>
                <input
                  type="checkbox"
                  checked={googleEnabled}
                  onChange={(e) => setGoogleEnabled(e.target.checked)}
                  className="size-4 rounded border-border accent-primary cursor-pointer"
                />
              </label>

              <div className="space-y-1.5">
                <Label htmlFor="google-client-id">{t('Google Client ID')}</Label>
                <Input
                  id="google-client-id"
                  value={clientId}
                  onChange={(e) => setClientId(e.target.value)}
                  placeholder="1234567890-xxxxxxxx.apps.googleusercontent.com"
                  className="font-mono text-xs"
                />
                {errors.client_id && <p className="text-xs text-destructive">{errors.client_id}</p>}
              </div>

              <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                  <Label htmlFor="google-client-secret">{t('Google Client Secret')}</Label>
                  {sso.has_client_secret && (
                    <span className="inline-flex items-center gap-1 text-xs text-emerald-600 dark:text-emerald-400">
                      <CheckCircle2 className="size-3.5" />
                      {t('Tersimpan & terenkripsi')}
                    </span>
                  )}
                </div>
                <Input
                  id="google-client-secret"
                  type="password"
                  value={clientSecret}
                  onChange={(e) => setClientSecret(e.target.value)}
                  placeholder={
                    sso.has_client_secret
                      ? t('Kosongkan jika tidak ingin mengubah Client Secret')
                      : 'GOCSPX-xxxxxxxxxxxxxxxxxxxx'
                  }
                  autoComplete="new-password"
                  className="font-mono text-xs"
                />
                {errors.client_secret && (
                  <p className="text-xs text-destructive">{errors.client_secret}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="google-allowed-domains">{t('Domain Google Workspace Diizinkan')}</Label>
                <Input
                  id="google-allowed-domains"
                  value={allowedDomains}
                  onChange={(e) => setAllowedDomains(e.target.value)}
                  placeholder="perusahaan.co.id, anakperusahaan.co.id"
                />
                <p className="text-xs text-muted-foreground">
                  {t('Pisahkan dengan koma jika lebih dari satu domain. Kosongkan untuk mengizinkan email terdaftar dari domain mana pun.')}
                </p>
                {errors.allowed_domains && (
                  <p className="text-xs text-destructive">{errors.allowed_domains}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="google-redirect-uri">{t('Redirect URI (Opsional)')}</Label>
                <Input
                  id="google-redirect-uri"
                  value={redirectUri}
                  onChange={(e) => setRedirectUri(e.target.value)}
                  placeholder={sso.default_callback_url}
                  className="font-mono text-xs"
                />
                <div className="flex items-center justify-between gap-2 rounded-md border border-border bg-muted/40 px-3 py-2 text-xs">
                  <span className="truncate font-mono text-muted-foreground">
                    {t('Callback URL:')} {effectiveCallback}
                  </span>
                  <Button type="button" size="sm" variant="ghost" className="h-7 px-2 shrink-0" onClick={copyCallback}>
                    {copied ? <Check className="size-3.5 text-emerald-600" /> : <Copy className="size-3.5" />}
                    <span className="ml-1">{copied ? t('Disalin') : t('Salin')}</span>
                  </Button>
                </div>
                <p className="text-xs text-muted-foreground">
                  {t('Daftarkan Callback URL di atas pada Authorized redirect URIs di Google Cloud Console.')}
                </p>
              </div>

              <div className="flex justify-end pt-2">
                <Button type="submit" disabled={saving}>
                  <Save className="size-4 mr-1.5" />
                  {saving ? t('Menyimpan...') : t('Simpan Pengaturan SSO')}
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
