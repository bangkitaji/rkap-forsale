import { useEffect, useMemo, useState } from 'react';
import { Download, ExternalLink, Loader2, Search } from 'lucide-react';
import type { DrilldownRow } from '@/types/analytics';
import { formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

export interface DrilldownConfig {
  title: string;
  subtitle?: string;
  fetchUrl: string;
  exportUrl?: string;
}

interface DrilldownModalProps {
  config: DrilldownConfig | null;
  onClose: () => void;
}

export function DrilldownModal({ config, onClose }: DrilldownModalProps) {
  const { t } = useTrans();
  const { lvl3 } = useOrgLabels();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [rows, setRows] = useState<DrilldownRow[]>([]);
  const [search, setSearch] = useState('');

  useEffect(() => {
    if (!config) return;
    let cancelled = false;
    setLoading(true);
    setError(null);
    setRows([]);
    setSearch('');

    fetch(config.fetchUrl, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then((res) => (res.ok ? res.json() : Promise.reject(new Error(`HTTP ${res.status}`))))
      .then((json: { data?: DrilldownRow[] }) => {
        if (!cancelled) {
          setRows(Array.isArray(json.data) ? json.data : []);
          setLoading(false);
        }
      })
      .catch(() => {
        if (!cancelled) {
          setError(t('Gagal memuat data. Silakan coba lagi.'));
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [config, t]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.coa_code.toLowerCase().includes(q) ||
        r.coa_title.toLowerCase().includes(q) ||
        (r.program_name ?? '').toLowerCase().includes(q) ||
        (r.program_code ?? '').toLowerCase().includes(q) ||
        (r.bureau_code ?? '').toLowerCase().includes(q),
    );
  }, [rows, search]);

  const totals = useMemo(
    () =>
      filtered.reduce(
        (acc, r) => ({
          budget: acc.budget + Number(r.budget || 0),
          realization: acc.realization + Number(r.realization || 0),
          projection: acc.projection + Number(r.projection || 0),
        }),
        { budget: 0, realization: 0, projection: 0 },
      ),
    [filtered],
  );

  return (
    <Dialog open={Boolean(config)} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-w-5xl p-0 flex flex-col max-h-[88vh]">
        <DialogHeader className="border-b border-border px-6 py-4 pr-12 bg-muted/40">
          <div className="flex items-start justify-between gap-4 flex-wrap">
            <div>
              <DialogTitle>{config?.title ?? ''}</DialogTitle>
              <DialogDescription className="mt-1">
                {config?.subtitle
                  ? `${config.subtitle} • ${rows.length} ${t('item')}`
                  : `${rows.length} ${t('item')}`}
              </DialogDescription>
            </div>
            {config?.exportUrl && rows.length > 0 && (
              <Button size="sm" variant="outline" asChild className="shrink-0">
                <a href={config.exportUrl}>
                  <Download className="size-4" />
                  <span>{t('Export Excel')}</span>
                </a>
              </Button>
            )}
          </div>
        </DialogHeader>

        {rows.length > 5 && (
          <div className="border-b border-border px-6 py-2.5 bg-card">
            <div className="relative max-w-sm">
              <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder={t('Cari kode COA, program, atau :unit...', { unit: lvl3.toLowerCase() })}
                className="h-8 pl-9 text-xs"
              />
            </div>
          </div>
        )}

        <div className="flex-1 overflow-auto">
          {loading ? (
            <div className="flex flex-col items-center justify-center py-16 text-muted-foreground gap-2">
              <Loader2 className="size-6 animate-spin text-brand-primary" />
              <span className="text-sm">{t('Memuat data...')}</span>
            </div>
          ) : error ? (
            <div className="p-6 text-center text-sm text-destructive">{error}</div>
          ) : filtered.length === 0 ? (
            <div className="p-10 text-center text-sm text-muted-foreground">
              {t('Tidak ada data untuk ditampilkan.')}
            </div>
          ) : (
            <table className="w-full text-xs border-collapse">
              <thead className="sticky top-0 z-10 bg-muted/90 backdrop-blur-xs border-b border-border text-muted-foreground">
                <tr>
                  <th className="px-4 py-2.5 text-left font-semibold">{t('COA')}</th>
                  <th className="px-4 py-2.5 text-left font-semibold">
                    {t('Program Kerja & Kegiatan')}
                  </th>
                  <th className="px-4 py-2.5 text-right font-semibold whitespace-nowrap">
                    {t('Anggaran')}
                  </th>
                  <th className="px-4 py-2.5 text-right font-semibold whitespace-nowrap">
                    {t('Realisasi YTD')}
                  </th>
                  <th className="px-4 py-2.5 text-right font-semibold whitespace-nowrap">
                    {t('Proyeksi')}
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {filtered.map((row, idx) => {
                  const programDisplay = row.program_code
                    ? `${row.program_code} - ${row.program_name ?? ''}`
                    : (row.program_name ?? '-');
                  const activityDisplay =
                    row.activity_code && row.activity_code !== row.program_code
                      ? `${row.activity_code} - ${row.activity_title ?? ''}`
                      : (row.activity_title ?? row.program_name ?? '-');
                  const reviewUrl = row.submission_id
                    ? `/rkap/submissions/${row.submission_id}/review#kegiatan-${row.rkap_work_plan_id ?? ''}`
                    : null;

                  return (
                    <tr key={`${row.coa_code}-${idx}`} className="hover:bg-muted/40">
                      <td className="px-4 py-2.5 align-top min-w-44">
                        <Badge variant="outline" className="font-mono text-[11px] mb-1">
                          {row.coa_code}
                        </Badge>
                        <div className="text-muted-foreground leading-snug">{row.coa_title}</div>
                      </td>
                      <td className="px-4 py-2.5 align-top min-w-56">
                        <div className="text-[11px] font-semibold text-muted-foreground mb-0.5">
                          {row.directorate_code ?? '-'} • {row.department_code ?? '-'} •{' '}
                          {row.bureau_code ?? '-'}
                        </div>
                        <div className="font-semibold text-foreground">{programDisplay}</div>
                        {reviewUrl ? (
                          <a
                            href={reviewUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 text-brand-primary hover:underline mt-0.5"
                          >
                            <span>{activityDisplay}</span>
                            <ExternalLink className="size-3" />
                          </a>
                        ) : (
                          <div className="text-muted-foreground mt-0.5">{activityDisplay}</div>
                        )}
                      </td>
                      <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap font-semibold">
                        {formatIdr(row.budget)}
                      </td>
                      <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-emerald-600 dark:text-emerald-400">
                        {formatIdr(row.realization)}
                      </td>
                      <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-amber-600 dark:text-amber-400">
                        {formatIdr(row.projection)}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
              <tfoot className="sticky bottom-0 border-t-2 border-border bg-muted/95 font-bold">
                <tr>
                  <td colSpan={2} className="px-4 py-2.5">
                    {t('TOTAL')}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                    {formatIdr(totals.budget)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-emerald-600 dark:text-emerald-400">
                    {formatIdr(totals.realization)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-amber-600 dark:text-amber-400">
                    {formatIdr(totals.projection)}
                  </td>
                </tr>
              </tfoot>
            </table>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
