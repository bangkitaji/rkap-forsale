import { useState, type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { AlertCircle, ArrowRight, Eye, EyeOff, Loader2, Lock, Mail } from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import { AuthLayout } from '@/layouts/AuthLayout';
import { useTrans } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Alert, AlertDescription } from '@/components/ui/alert';

interface LoginProps {
  googleSsoEnabled?: boolean;
  googleWorkspaceDomains?: string[];
}

export default function Login({ googleSsoEnabled = false, googleWorkspaceDomains = [] }: LoginProps) {
  const { brand, flash } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const [showPassword, setShowPassword] = useState(false);

  const { data, setData, post, processing, errors } = useForm({
    email: '',
    password: '',
    remember: false,
  });

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    post('/login', {
      onFinish: () => setData('password', ''),
    });
  };

  return (
    <AuthLayout title={t('Login')}>
      <div className="space-y-6">
        <div className="space-y-1.5 text-center">
          <h2 className="text-2xl font-bold tracking-tight text-foreground">
            {t('Selamat datang!')}
          </h2>
          <p className="text-sm text-muted-foreground">
            {t('Silakan masuk ke akun Anda untuk melanjutkan.')}
          </p>
        </div>

        {flash.error && (
          <Alert variant="destructive">
            <AlertCircle className="size-4" />
            <AlertDescription>{flash.error}</AlertDescription>
          </Alert>
        )}

        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
          <div className="space-y-2">
            <Label htmlFor="email">{t('Alamat Email')}</Label>
            <div className="relative">
              <Mail className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                id="email"
                type="email"
                value={data.email}
                onChange={(e) => setData('email', e.target.value)}
                placeholder={`nama@${brand.email_domain || 'perusahaan.com'}`}
                autoComplete="email"
                autoFocus
                className={errors.email ? 'pl-9 border-destructive focus-visible:ring-destructive/30' : 'pl-9'}
              />
            </div>
            {errors.email && (
              <p className="flex items-center gap-1.5 text-xs font-medium text-destructive">
                <AlertCircle className="size-3.5 shrink-0" />
                {errors.email}
              </p>
            )}
          </div>

          <div className="space-y-2">
            <Label htmlFor="password">Password</Label>
            <div className="relative">
              <Lock className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                id="password"
                type={showPassword ? 'text' : 'password'}
                value={data.password}
                onChange={(e) => setData('password', e.target.value)}
                placeholder="••••••••••••"
                autoComplete="current-password"
                className={
                  errors.password
                    ? 'pl-9 pr-10 border-destructive focus-visible:ring-destructive/30'
                    : 'pl-9 pr-10'
                }
              />
              <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-md p-1 text-muted-foreground hover:text-foreground transition-colors cursor-pointer"
                aria-label="Toggle password visibility"
              >
                {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
              </button>
            </div>
            {errors.password && (
              <p className="flex items-center gap-1.5 text-xs font-medium text-destructive">
                <AlertCircle className="size-3.5 shrink-0" />
                {errors.password}
              </p>
            )}
          </div>

          <div className="flex items-center justify-between pt-1">
            <label
              htmlFor="remember-me"
              className="flex items-center gap-2 text-sm text-muted-foreground select-none cursor-pointer"
            >
              <input
                id="remember-me"
                type="checkbox"
                checked={data.remember}
                onChange={(e) => setData('remember', e.target.checked)}
                className="size-4 rounded border-input accent-brand-primary cursor-pointer"
              />
              <span>{t('Ingat saya')}</span>
            </label>
          </div>

          <Button type="submit" size="lg" className="w-full" disabled={processing}>
            {processing ? (
              <>
                <Loader2 className="size-4 animate-spin" />
                <span>{t('Memproses...')}</span>
              </>
            ) : (
              <>
                <span>{t('Masuk')}</span>
                <ArrowRight className="size-4" />
              </>
            )}
          </Button>
        </form>

        {googleSsoEnabled && (
          <div className="space-y-3">
            <div className="relative flex items-center py-1">
              <div className="grow border-t border-border" />
              <span className="mx-3 shrink text-xs uppercase tracking-wider text-muted-foreground">
                {t('atau')}
              </span>
              <div className="grow border-t border-border" />
            </div>

            <Button asChild type="button" variant="outline" size="lg" className="w-full">
              <a href="/auth/google/redirect">
                <svg className="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                  <path
                    fill="#4285F4"
                    d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"
                  />
                  <path
                    fill="#34A853"
                    d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"
                  />
                  <path
                    fill="#FBBC05"
                    d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"
                  />
                  <path
                    fill="#EA4335"
                    d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"
                  />
                </svg>
                <span>{t('Masuk dengan Google Workspace')}</span>
              </a>
            </Button>

            {googleWorkspaceDomains.length > 0 && (
              <p className="text-center text-[11px] text-muted-foreground">
                {t('Khusus akun terdaftar (:domains)', {
                  domains: googleWorkspaceDomains.map((d) => `@${d}`).join(', '),
                })}
              </p>
            )}
          </div>
        )}
      </div>
    </AuthLayout>
  );
}
