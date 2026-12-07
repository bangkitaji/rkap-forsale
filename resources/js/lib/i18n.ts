import { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import type { AppPageProps } from '@/types/inertia';

type Dictionary = Record<string, string>;

const dictionaryCache = new Map<string, Dictionary>();
const inFlightRequests = new Map<string, Promise<Dictionary>>();

async function loadDictionary(locale: string, version: string): Promise<Dictionary> {
  const cacheKey = `${locale}:${version}`;
  const cached = dictionaryCache.get(cacheKey);
  if (cached) {
    return cached;
  }

  const pending = inFlightRequests.get(cacheKey);
  if (pending) {
    return pending;
  }

  const req = fetch(`/i18n/${encodeURIComponent(locale)}.json?v=${encodeURIComponent(version)}`, {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
  })
    .then((res) => (res.ok ? (res.json() as Promise<Dictionary>) : {}))
    .then((dict) => {
      dictionaryCache.set(cacheKey, dict);
      inFlightRequests.delete(cacheKey);
      return dict;
    })
    .catch(() => {
      inFlightRequests.delete(cacheKey);
      return {};
    });

  inFlightRequests.set(cacheKey, req);
  return req;
}

export function useTrans() {
  const { locale, i18nVersion } = usePage<AppPageProps>().props;
  const cacheKey = `${locale}:${i18nVersion}`;
  const [dict, setDict] = useState<Dictionary>(() => dictionaryCache.get(cacheKey) ?? {});

  useEffect(() => {
    let active = true;
    loadDictionary(locale, i18nVersion).then((loaded) => {
      if (active) {
        setDict(loaded);
      }
    });
    return () => {
      active = false;
    };
  }, [locale, i18nVersion]);

  const t = useCallback(
    (key: string, replacements?: Record<string, string | number>): string => {
      let text = dict[key] ?? key;
      if (replacements) {
        for (const [k, v] of Object.entries(replacements)) {
          text = text.replaceAll(`:${k}`, String(v));
        }
      }
      return text;
    },
    [dict],
  );

  return { t, locale };
}
