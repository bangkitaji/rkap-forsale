import type { ReactNode } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Globe } from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';

interface AuthLayoutProps {
  title?: string;
  children: ReactNode;
}

export function AuthLayout({ title, children }: AuthLayoutProps) {
  const { brand, locale } = usePage<AppPageProps>().props;
  const nextLocale = locale === 'id' ? 'en' : 'id';

  return (
    <div className="min-h-screen grid lg:grid-cols-12 bg-background text-foreground">
      {title && <Head title={title} />}

      {/* Left Brand Hero Panel */}
      <div className="relative hidden lg:flex lg:col-span-7 xl:col-span-7 flex-col justify-between overflow-hidden p-10 xl:p-14 text-white">
        <img
          src={brand.logos.login_hero}
          alt={brand.company_name}
          className="absolute inset-0 h-full w-full object-cover"
        />
        <div
          className="absolute inset-0"
          style={{
            background:
              'linear-gradient(145deg, rgba(var(--brand-dark-rgb), 0.90) 0%, rgba(15, 23, 42, 0.78) 55%, rgba(var(--brand-primary-rgb), 0.72) 100%)',
          }}
        />

        {/* Top Badge */}
        <div className="relative z-10 flex items-center justify-between">
          <div className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-1.5 text-xs font-semibold tracking-wide backdrop-blur-md">
            <span
              className="size-2 rounded-full"
              style={{ backgroundColor: 'var(--brand-primary)' }}
            />
            {brand.company_name}
          </div>
        </div>

        {/* Bottom Brand Headline */}
        <div className="relative z-10 max-w-xl space-y-4">
          <h1 className="text-4xl xl:text-5xl font-extrabold tracking-tight leading-tight">
            {brand.company_short_name}
            <span style={{ color: 'var(--brand-accent)' }}>.</span>
          </h1>
          <p className="text-base xl:text-lg text-white/80 leading-relaxed">
            {brand.company_tagline}
          </p>
        </div>
      </div>

      {/* Right Auth Form Panel */}
      <div className="relative flex flex-col justify-between lg:col-span-5 xl:col-span-5 px-6 py-8 sm:px-10 bg-card">
        {/* Top bar (mobile brand + locale toggle) */}
        <div className="flex items-center justify-between">
          <span className="text-xs font-semibold text-muted-foreground lg:invisible">
            {brand.company_name}
          </span>
          <a
            href={`/lang/${nextLocale}`}
            className="inline-flex items-center gap-1.5 rounded-full border border-border px-3 py-1 text-xs font-semibold text-muted-foreground hover:bg-accent hover:text-foreground transition-colors"
          >
            <Globe className="size-3.5" />
            <span className="uppercase">{locale}</span>
          </a>
        </div>

        {/* Centered Form Card */}
        <div className="mx-auto w-full max-w-md py-8">
          <div className="mb-8 flex justify-center">
            <img
              src={brand.logos.login}
              alt={brand.company_name}
              className="h-12 max-w-[220px] object-contain"
            />
          </div>
          {children}
        </div>

        {/* Footer */}
        <div className="text-center text-xs text-muted-foreground">
          &copy; {new Date().getFullYear()}{' '}
          <strong className="font-semibold text-foreground">{brand.company_name}</strong>. All
          rights reserved.
        </div>
      </div>
    </div>
  );
}
