import { Fragment, useState } from 'react';
import { router } from '@inertiajs/react';
import { CheckCircle2, Loader2, RefreshCw, TrendingDown, TrendingUp, Wallet } from 'lucide-react';
import { toast } from 'sonner';
import type { PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select } from '@/components/ui/select';

interface VersionItem {
  version_id: number;
  name: string;
  year: number;
}

interface CfCategoryItem {
  category_id: number;
  name: string;
  line_items: { item_code: string; description: string }[];
}

interface CashflowMatrixProps {
  versions: VersionItem[];
  categories: CfCategoryItem[];
  matrix: Record<string, Record<number, number>>;
  categorySubtotals: Record<number, Record<number, number>>;
  netCashFlows: Record<number, number>;
  endingBalances: Record<number, number>;
  rkapPeriods: PeriodItem[];
}

const numFmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });

function formatCf(val: number | null | undefined): string {
  if (val == null || val === 0) return '-';
  if (val < 0) return `(${numFmt.format(Math.abs(val))})`;
  return numFmt.format(val);
}

function formatVersionHeader(v: VersionItem): string {
  if (v.name === 'Actual') return String(v.year);
  if (v.name === 'Audited') return `${v.year} ${v.name}`;
  return `${v.name} ${v.year}`;
}

export default function CashflowMatrix({
  versions,
  categories,
  matrix,
  categorySubtotals,
  netCashFlows,
  endingBalances,
  rkapPeriods,
}: CashflowMatrixProps) {
  const { t } = useTrans();
  const [syncOpen, setSyncOpen] = useState(false);
  const [selectedPeriodId, setSelectedPeriodId] = useState<string>(
    rkapPeriods[0] ? String(rkapPeriods[0].id) : '',
  );
  const [syncing, setSyncing] = useState(false);
  const [syncMessage, setSyncMessage] = useState<{ type: 'success' | 'error'; text: string } | null>(
    null,
  );

  const handleSync = async () => {
    if (!selectedPeriodId) {
      setSyncMessage({ type: 'error', text: t('Pilih periode RKAP terlebih dahulu.') });
      return;
    }

    setSyncing(true);
    setSyncMessage(null);

    try {
      const csrf =
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const res = await fetch('/analytics/cashflow-matrix/sync', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
        },
        credentials: 'same-origin',
        body: JSON.stringify({ period_id: selectedPeriodId }),
      });

      const json = (await res.json()) as { success?: boolean; message?: string };
      setSyncing(false);

      if (res.ok && json.success) {
        const msg = json.message ?? t('Sinkronisasi berhasil.');
        setSyncMessage({ type: 'success', text: msg });
        toast.success(msg);
        router.reload({ only: ['versions', 'categories', 'matrix', 'categorySubtotals', 'netCashFlows', 'endingBalances'] });
        setTimeout(() => setSyncOpen(false), 1200);
      } else {
        setSyncMessage({ type: 'error', text: json.message ?? t('Sinkronisasi gagal.') });
      }
    } catch {
      setSyncing(false);
      setSyncMessage({ type: 'error', text: t('Terjadi kesalahan jaringan. Silakan coba lagi.') });
    }
  };

  return (
    <AppLayout
      title={t('Laporan - Matrix Cash Flow')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Laporan Cash Flow') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laporan Cash Flow')}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Menampilkan Perbandingan Laporan Cash Flow Multi-Versi (Lintas Tahun dan Versi Anggaran)')}
            </p>
          </div>
        </div>

        <Card className="overflow-hidden">
          <CardHeader className="flex-row flex-wrap items-center justify-between gap-4 space-y-0 border-b border-border">
            <div>
              <CardTitle>{t('Matriks Laporan Arus Kas (Multi-Version Cash Flow)')}</CardTitle>
              <CardDescription>
                {t('Ikhtisar data historis, realisasi, dan prognosa arus kas secara komparatif')}
              </CardDescription>
            </div>
            <Button
              size="sm"
              onClick={() => {
                setSyncMessage(null);
                setSyncOpen(true);
              }}
            >
              <RefreshCw className="size-4" />
              <span>{t('Sinkronisasi dari RKAP')}</span>
            </Button>
          </CardHeader>

          <div className="overflow-x-auto">
            <table className="w-full text-xs sm:text-sm border-collapse">
              <thead>
                <tr className="border-b border-border bg-muted/60 text-xs uppercase text-muted-foreground">
                  <th className="px-4 py-3 text-left font-semibold sticky left-0 z-10 bg-muted min-w-72">
                    {t('GOLONGAN CASH FLOW')}
                  </th>
                  {versions.map((v) => (
                    <th
                      key={v.version_id}
                      className="px-4 py-3 text-right font-semibold whitespace-nowrap min-w-36"
                    >
                      {formatVersionHeader(v)}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {categories
                  .filter((c) => c.category_id < 4)
                  .map((cat) => (
                    <Fragment key={cat.category_id}>
                      <tr className="bg-muted/50 font-bold text-xs uppercase tracking-wider">
                        <td colSpan={1 + versions.length} className="px-4 py-2.5 text-foreground">
                          <span className="inline-flex items-center gap-2">
                            {cat.category_id === 1 && <TrendingUp className="size-4 text-emerald-500" />}
                            {cat.category_id === 3 && <TrendingDown className="size-4 text-red-500" />}
                            <span>{cat.name}</span>
                          </span>
                        </td>
                      </tr>

                      {cat.line_items.map((item) => {
                        let isOutflow =
                          !item.item_code.startsWith('CF0A') &&
                          item.item_code !== 'CF0B10' &&
                          !item.item_code.startsWith('CF0E') &&
                          item.item_code !== 'CF0F8';
                        if (item.item_code.startsWith('CF0E11')) isOutflow = true;

                        return (
                          <tr key={item.item_code} className="hover:bg-muted/35">
                            <td className="px-4 py-2.5 pl-7 sticky left-0 z-10 bg-card font-medium">
                              {t(item.description)}
                            </td>
                            {versions.map((v) => {
                              const val = matrix[item.item_code]?.[v.version_id] ?? 0;
                              const colorClass =
                                val < 0
                                  ? 'text-red-600 dark:text-red-400'
                                  : val > 0 && !isOutflow
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : '';
                              return (
                                <td
                                  key={v.version_id}
                                  className={`px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap ${colorClass}`}
                                >
                                  {formatCf(val)}
                                </td>
                              );
                            })}
                          </tr>
                        );
                      })}

                      <tr className="bg-muted/25 font-semibold">
                        <td className="px-4 py-2.5 pl-5 sticky left-0 z-10 bg-muted/25 text-muted-foreground">
                          {cat.category_id === 1
                            ? t('Kas Bersih Aktivitas Operasi')
                            : cat.category_id === 2
                              ? t('Kas Bersih Aktivitas Investasi')
                              : t('Kas Bersih Aktivitas Pendanaan')}
                        </td>
                        {versions.map((v) => {
                          const subVal = categorySubtotals[cat.category_id]?.[v.version_id] ?? 0;
                          const colorClass =
                            subVal < 0
                              ? 'text-red-600 dark:text-red-400'
                              : subVal > 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : '';
                          return (
                            <td
                              key={v.version_id}
                              className={`px-4 py-2.5 text-right font-mono tabular-nums font-bold whitespace-nowrap ${colorClass}`}
                            >
                              {formatCf(subVal)}
                            </td>
                          );
                        })}
                      </tr>
                    </Fragment>
                  ))}

                <tr className="bg-muted/60 font-bold text-[11px] uppercase tracking-wider border-t-2 border-border">
                  <td colSpan={1 + versions.length} className="px-4 py-2 text-muted-foreground">
                    {t('Ringkasan Akhir Kas')}
                  </td>
                </tr>

                <tr className="bg-brand-primary/8 font-bold text-brand-primary">
                  <td className="px-4 py-3 sticky left-0 z-10 bg-brand-primary/8">
                    {t('Perubahan Kas Bersih')}
                  </td>
                  {versions.map((v) => (
                    <td
                      key={v.version_id}
                      className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap"
                    >
                      {formatCf(netCashFlows[v.version_id] ?? 0)}
                    </td>
                  ))}
                </tr>

                <tr className="hover:bg-muted/35">
                  <td className="px-4 py-2.5 pl-7 sticky left-0 z-10 bg-card">{t('Selisih Kurs')}</td>
                  {versions.map((v) => {
                    const val = matrix['CF0D1']?.[v.version_id] ?? 0;
                    return (
                      <td
                        key={v.version_id}
                        className={`px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap ${
                          val < 0
                            ? 'text-red-600 dark:text-red-400'
                            : val > 0
                              ? 'text-emerald-600 dark:text-emerald-400'
                              : ''
                        }`}
                      >
                        {formatCf(val)}
                      </td>
                    );
                  })}
                </tr>

                <tr className="hover:bg-muted/35">
                  <td className="px-4 py-2.5 pl-7 sticky left-0 z-10 bg-card">{t('Saldo Awal')}</td>
                  {versions.map((v) => (
                    <td
                      key={v.version_id}
                      className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap"
                    >
                      {formatCf(matrix['CF_BEGINNING']?.[v.version_id] ?? 0)}
                    </td>
                  ))}
                </tr>

                <tr className="bg-slate-900 text-white dark:bg-slate-800 font-bold">
                  <td className="px-4 py-3 sticky left-0 z-10 bg-slate-900 dark:bg-slate-800 inline-flex items-center gap-2 w-full">
                    <Wallet className="size-4" />
                    <span>{t('Saldo Akhir')}</span>
                  </td>
                  {versions.map((v) => (
                    <td
                      key={v.version_id}
                      className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap"
                    >
                      {formatCf(endingBalances[v.version_id] ?? 0)}
                    </td>
                  ))}
                </tr>
              </tbody>
            </table>
          </div>
        </Card>
      </div>

      {/* Sync Dialog */}
      <Dialog open={syncOpen} onOpenChange={setSyncOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <RefreshCw className="size-4 text-brand-primary" />
              <span>{t('Sinkronisasi Arus Kas Aktivitas Operasi')}</span>
            </DialogTitle>
            <DialogDescription>
              {t(
                'Pilih periode RKAP sebagai sumber data. Sistem akan mengakumulasi nilai anggaran dan proyeksi per cashflow group ke matriks.',
              )}
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4 py-2">
            <div className="space-y-2">
              <Label htmlFor="sync-period-select">{t('Periode RKAP Sumber Data')}</Label>
              <Select
                id="sync-period-select"
                value={selectedPeriodId}
                onChange={(e) => setSelectedPeriodId(e.target.value)}
                className="w-full"
              >
                {rkapPeriods.length === 0 ? (
                  <option value="" disabled>
                    {t('Tidak ada periode RKAP tersedia')}
                  </option>
                ) : (
                  rkapPeriods.map((p) => (
                    <option key={p.id} value={String(p.id)}>
                      {p.title} ({p.year}) — {p.status}
                    </option>
                  ))
                )}
              </Select>
              <p className="text-xs text-muted-foreground">
                {t('Semua status pengajuan (draft hingga approved) akan diikutsertakan.')}
              </p>
            </div>

            {syncMessage && (
              <Alert variant={syncMessage.type === 'success' ? 'success' : 'destructive'}>
                <CheckCircle2 className="size-4" />
                <AlertDescription>{syncMessage.text}</AlertDescription>
              </Alert>
            )}
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setSyncOpen(false)}>
              {t('Batal')}
            </Button>
            <Button onClick={handleSync} disabled={syncing || !selectedPeriodId}>
              {syncing ? (
                <>
                  <Loader2 className="size-4 animate-spin" />
                  <span>{t('Memproses...')}</span>
                </>
              ) : (
                <>
                  <RefreshCw className="size-4" />
                  <span>{t('Sinkronisasi Sekarang')}</span>
                </>
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
