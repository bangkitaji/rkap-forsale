import { Calendar } from 'lucide-react';
import type { PeriodItem } from '@/types/analytics';
import { Select } from '@/components/ui/select';
import { useTrans } from '@/lib/i18n';

interface PeriodSelectorProps {
  periods: PeriodItem[];
  activePeriod: PeriodItem | null;
  onChange: (periodId: number) => void;
  label?: string;
  allowUnlistedActive?: boolean;
}

export function PeriodSelector({
  periods,
  activePeriod,
  onChange,
  label,
  allowUnlistedActive = true,
}: PeriodSelectorProps) {
  const { t } = useTrans();

  if (periods.length === 0) return null;

  const isListed = activePeriod ? periods.some((p) => p.id === activePeriod.id) : true;

  return (
    <div className="inline-flex items-center gap-2 rounded-xl border border-border bg-card px-3 py-1.5 shadow-xs">
      <div className="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground whitespace-nowrap">
        <Calendar className="size-4 text-brand-primary" />
        <span>{label ?? t('Pilih Periode RKAP:')}</span>
      </div>
      <Select
        value={isListed && activePeriod ? String(activePeriod.id) : ''}
        onChange={(e) => {
          const val = Number(e.target.value);
          if (val) onChange(val);
        }}
        className="border-0 bg-transparent shadow-none font-semibold text-brand-primary h-8 pl-1 pr-7"
      >
        {!isListed && activePeriod && allowUnlistedActive && (
          <option value="" disabled>
            -- {t('Pilih Periode Finalized')} ({activePeriod.title}) --
          </option>
        )}
        {periods.map((p) => (
          <option key={p.id} value={String(p.id)}>
            {p.title} ({p.year})
          </option>
        ))}
      </Select>
    </div>
  );
}
