import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { AlertCircle, GitCommit, Search, Wallet } from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import type { PeriodItem, PlSummaryMap } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { EChart } from '@/components/charts/EChart';
import { DrilldownModal, type DrilldownConfig } from '@/components/rkap/DrilldownModal';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';

interface ReconciliationItem {
  id: number;
  code: string;
  name: string;
  budget: number;
  realization: number;
  projection: number;
}

interface ReconciliationProps {
  activePeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  plSummary: PlSummaryMap;
  reconciliationItems: ReconciliationItem[];
}

export default function Reconciliation({
  activePeriod,
  finalizedPeriods,
  plSummary,
  reconciliationItems,
}: ReconciliationProps) {
  const { brand } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const [drilldown, setDrilldown] = useState<DrilldownConfig | null>(null);

  const handlePeriodChange = (periodId: number) => {
    router.get('/analytics/reconciliation', { period_id: periodId }, { preserveScroll: true });
  };

  const totals = useMemo(
    () =>
      reconciliationItems.reduce(
        (acc, r) => ({
          budget: acc.budget + r.budget,
          realization: acc.realization + r.realization,
          projection: acc.projection + r.projection,
        }),
        { budget: 0, realization: 0, projection: 0 },
      ),
    [reconciliationItems],
  );

  const netProfitBudget = plSummary.net_profit?.budget ?? 0;
  const netProfitReal = plSummary.net_profit?.realization ?? 0;

  const chartOption = useMemo(
    () => ({
      tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
        valueFormatter: (v: unknown) => formatIdr(Number(v ?? 0)),
      },
      legend: { top: 0 },
      grid: { left: 16, right: 16, bottom: 24, top: 40, containLabel: true },
      xAxis: {
        type: 'category',
        data: reconciliationItems.map((i) => `${i.code} - ${i.name}`),
        axisLabel: { interval: 0, rotate: reconciliationItems.length > 5 ? 18 : 0 },
      },
      yAxis: {
        type: 'value',
        axisLabel: { formatter: (v: number) => formatCompactIdr(v) },
      },
      series: [
        {
          name: t('Anggaran'),
          type: 'bar',
          data: reconciliationItems.map((i) => i.budget),
          itemStyle: { color: brand.theme_dark || '#1a1f5e', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Realisasi YTD'),
          type: 'bar',
          data: reconciliationItems.map((i) => i.realization),
          itemStyle: { color: '#10b981', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Proyeksi'),
          type: 'bar',
          data: reconciliationItems.map((i) => i.projection),
          itemStyle: { color: '#f59e0b', borderRadius: [4, 4, 0, 0] },
        },
      ],
    }),
    [reconciliationItems, brand.theme_dark, t],
  );

  return (
    <AppLayout
      title={t('Laporan - Rekonsiliasi Kas')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Laporan Rekonsiliasi Kas') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laporan Rekonsiliasi Kas')}
            </h1>
            {activePeriod ? (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Menampilkan Laporan Rekonsiliasi Kas (P&L vs Difference Groups) untuk periode:')}{' '}
                <strong className="text-foreground">{activePeriod.title}</strong>
              </p>
            ) : (
              <Alert variant="warning" className="mt-2">
                <AlertCircle className="size-4" />
                <AlertDescription>{t('Belum ada periode RKAP yang aktif.')}</AlertDescription>
              </Alert>
            )}
          </div>

          <PeriodSelector
            periods={finalizedPeriods}
            activePeriod={activePeriod}
            onChange={handlePeriodChange}
          />
        </div>

        {activePeriod && (
          <>
            <div className="grid gap-4 md:grid-cols-3">
              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">
                      {t('Laba Bersih (P&L)')}
                    </span>
                    <Wallet className="size-4 text-emerald-500" />
                  </div>
                  <div className="text-xl font-bold tabular-nums">{formatIdr(netProfitBudget)}</div>
                  <div className="text-xs text-emerald-600 dark:text-emerald-400 mt-1">
                    Real: {formatIdr(netProfitReal)}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {t('Berdasarkan Laporan Laba Rugi Akrual')}
                  </p>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">
                      {t('Total Pos Rekonsiliasi')}
                    </span>
                    <GitCommit className="size-4 text-sky-500" />
                  </div>
                  <div className="text-xl font-bold tabular-nums">{formatIdr(totals.budget)}</div>
                  <div className="text-xs text-sky-600 dark:text-sky-400 mt-1">
                    Real: {formatIdr(totals.realization)}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {t('Total Selisih dari Difference Groups')}
                  </p>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">
                      {t('Perkiraan Kas Bersih')}
                    </span>
                    <Wallet className="size-4 text-amber-500" />
                  </div>
                  <div className="text-xl font-bold tabular-nums">
                    {formatIdr(netProfitBudget + totals.budget)}
                  </div>
                  <div className="text-xs text-amber-600 dark:text-amber-400 mt-1">
                    Real: {formatIdr(netProfitReal + totals.realization)}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {t('Estimasi Kas (Laba Bersih + Selisih Pos)')}
                  </p>
                </CardContent>
              </Card>
            </div>

            <Card>
              <CardHeader>
                <CardTitle>{t('Komparasi Anggaran per Pos Rekonsiliasi')}</CardTitle>
                <CardDescription>
                  {t('Perbandingan Anggaran, Realisasi YTD, dan Proyeksi Akhir Tahun per Difference Group')}
                </CardDescription>
              </CardHeader>
              <CardContent>
                {reconciliationItems.length > 0 ? (
                  <EChart option={chartOption} height={340} />
                ) : (
                  <div className="py-10 text-center text-sm text-muted-foreground">
                    {t('Tidak ada data Difference Group yang terpetakan untuk periode ini.')}
                  </div>
                )}
              </CardContent>
            </Card>

            <Card>
              <CardHeader className="border-b border-border">
                <CardTitle>{t('Detail Pos Rekonsiliasi Kas')}</CardTitle>
                <CardDescription>
                  {t('Daftar Penyesuaian Arus Kas Berdasarkan Difference Group')}
                </CardDescription>
              </CardHeader>
              <div className="overflow-x-auto">
                <table className="w-full text-sm border-collapse">
                  <thead>
                    <tr className="border-b border-border bg-muted/60 text-xs uppercase text-muted-foreground">
                      <th className="px-4 py-3 text-left font-semibold">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left font-semibold">
                        {t('Pos Rekonsiliasi (Difference Group)')}
                      </th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Anggaran')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Realisasi YTD')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi Akhir Tahun')}</th>
                      <th className="px-4 py-3 text-center font-semibold">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {reconciliationItems.length === 0 ? (
                      <tr>
                        <td colSpan={6} className="px-4 py-8 text-center text-muted-foreground">
                          {t('Tidak ada data pos rekonsiliasi yang terpetakan untuk periode ini.')}
                        </td>
                      </tr>
                    ) : (
                      reconciliationItems.map((item) => (
                        <tr key={item.id} className="hover:bg-muted/35">
                          <td className="px-4 py-3">
                            <Badge variant="secondary" className="font-mono">
                              {item.code}
                            </Badge>
                          </td>
                          <td className="px-4 py-3 font-semibold">{item.name}</td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums font-bold">
                            {formatIdr(item.budget)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                            {formatIdr(item.realization)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums text-amber-600 dark:text-amber-400">
                            {formatIdr(item.projection)}
                          </td>
                          <td className="px-4 py-3 text-center">
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() =>
                                setDrilldown({
                                  title: `${item.code} - ${item.name}`,
                                  subtitle: activePeriod.title,
                                  fetchUrl: `/analytics/difference-group-detail?difference_group_id=${item.id}&period_id=${activePeriod.id}`,
                                })
                              }
                            >
                              <Search className="size-3.5" />
                              <span>{t('Detail')}</span>
                            </Button>
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
          </>
        )}
      </div>

      <DrilldownModal config={drilldown} onClose={() => setDrilldown(null)} />
    </AppLayout>
  );
}
