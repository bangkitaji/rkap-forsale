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

export default function Login() {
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
      </div>
    </AuthLayout>
  );
}
