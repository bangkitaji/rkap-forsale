import '@fontsource-variable/plus-jakarta-sans';

import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from 'sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import type { ComponentType } from 'react';

type PageModule = { default: ComponentType<Record<string, unknown>> };

const pages = import.meta.glob<PageModule>('./pages/**/*.tsx');

createInertiaApp({
  title: (title) => (title ? `${title} — RKAP` : 'RKAP'),
  resolve: async (name) => {
    const pagePath = `./pages/${name}.tsx`;
    const loader = pages[pagePath];
    if (!loader) {
      throw new Error(`Inertia page not found: ${pagePath}`);
    }
    const mod = await loader();
    return mod.default;
  },
  setup({ el, App, props }) {
    if (!el) return;
    createRoot(el).render(
      <TooltipProvider delayDuration={200}>
        <App {...props} />
        <Toaster richColors position="top-right" closeButton />
      </TooltipProvider>,
    );
  },
  progress: {
    color: 'var(--brand-primary, #960b10)',
    showSpinner: false,
  },
});
