import { useTrans } from '@/lib/i18n';

export interface DynamicFilterLevel {
  level_id: number;
  depth: number;
  name: string;
  options: Array<{ id: number; code: string; name: string; parent_id: number | null }>;
}

interface OrgFilterBarProps {
  levels: DynamicFilterLevel[];
  values: Record<number, number | string | null | undefined>;
  onChange: (nextValues: Record<number, number | string>) => void;
}

export function OrgFilterBar({ levels, values, onChange }: OrgFilterBarProps) {
  const { t } = useTrans();

  return (
    <>
      {levels.map((lvl) => {
        const currentVal = values[lvl.depth] ? String(values[lvl.depth]) : '';
        return (
          <select
            key={lvl.level_id}
            value={currentVal}
            onChange={(e) => {
              const nextVal = e.target.value;
              const updated: Record<number, number | string> = {};
              for (const l of levels) {
                if (l.depth < lvl.depth && values[l.depth]) {
                  updated[l.depth] = String(values[l.depth]);
                }
              }
              if (nextVal) {
                updated[lvl.depth] = nextVal;
              }
              onChange(updated);
            }}
            className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
          >
            <option value="">{t('Semua :unit', { unit: lvl.name })}</option>
            {lvl.options.map((opt) => (
              <option key={opt.id} value={opt.id}>
                {opt.name}
              </option>
            ))}
          </select>
        );
      })}
    </>
  );
}
