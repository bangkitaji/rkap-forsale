import { usePage } from '@inertiajs/react';
import type { AppPageProps } from '@/types/inertia';

export function useOrgLabels() {
  const { rkapConfig } = usePage<AppPageProps>().props;
  const lvl1 = rkapConfig?.org_labels?.level_1?.trim() || 'Direktorat';
  const lvl2 = rkapConfig?.org_labels?.level_2?.trim() || 'Departemen';
  const lvl3 = rkapConfig?.org_labels?.level_3?.trim() || 'Biro';

  return { lvl1, lvl2, lvl3 };
}
