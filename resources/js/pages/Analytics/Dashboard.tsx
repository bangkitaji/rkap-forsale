import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
  AlertCircle,
  Calculator,
  CheckCircle2,
  LineChart,
  PieChart,
  Receipt,
  TrendingDown,
  TrendingUp,
  Wallet,
} from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import type {
  AnnualComparisonPoint,
  KpiStats,
  OrgComparisonPoint,
  PeriodItem,
} from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { EChart } from '@/components/charts/EChart';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';

interface DashboardProps {
  activePeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  stats: KpiStats;
  incomeStats: KpiStats;
  expenseStats: KpiStats;
  cumulativeBudget: number[];
  cumulativeRealization: (number | null)[];
  cumulativeProjection: number[];
  directorateData: OrgComparisonPoint[];
  departmentData: OrgComparisonPoint[];
  bureauData: OrgComparisonPoint[];
  comparisonData: AnnualComparisonPoint[];
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

export default function Dashboard({
  activePeriod,
  finalizedPeriods,
  stats,
  incomeStats,
  expenseStats,
  cumulativeBudget,
  cumulativeRealization,
  cumulativeProjection,
  directorateData,
  departmentData,
  bureauData,
  comparisonData,
}: DashboardProps) {
  const { auth, brand } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();
  const isKepalaDept = auth.user?.flags.is_kepala_departemen ?? false;

  const [orgLevel, setOrgLevel] = useState<'directorate' | 'department' | 'bureau'>(
    isKepalaDept ? 'department' : 'directorate',
  );

  const handlePeriodChange = (periodId: number) => {
    router.get('/analytics', { period_id: periodId }, { preserveScroll: true });
  };

  const incomeVariance = incomeStats.total_projection - incomeStats.total_budget;
  const isIncomeShort = incomeVariance < 0;

  const expenseVariance = expenseStats.total_budget - expenseStats.total_projection;
  const isExpenseOver = expenseVariance < 0;

  const annualComparisonOption = useMemo(
    () => ({
      tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
        valueFormatter: (v: unknown) => formatIdr(Number(v ?? 0)),
      },
      legend: { top: 0, textStyle: { fontSize: 12 } },
      grid: { left: 16, right: 16, bottom: 16, top: 44, containLabel: true },
      xAxis: {
        type: 'category',
        data: comparisonData.map((d) => d.label),
      },
      yAxis: {
        type: 'value',
        axisLabel: { formatter: (v: number) => formatCompactIdr(v) },
      },
      series: [
        {
          name: t('Pendapatan (Anggaran)'),
          type: 'bar',
          data: comparisonData.map((d) => d.income_budget),
          itemStyle: { color: '#10b981', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Pendapatan (Realisasi)'),
          type: 'bar',
          data: comparisonData.map((d) => d.income_realization),
          itemStyle: { color: '#059669', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Pendapatan (Proyeksi)'),
          type: 'bar',
          data: comparisonData.map((d) => d.income_projection),
          itemStyle: { color: '#34d399', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Beban (Anggaran)'),
          type: 'bar',
          data: comparisonData.map((d) => d.expense_budget),
          itemStyle: { color: brand.theme_primary || '#960b10', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Beban (Realisasi)'),
          type: 'bar',
          data: comparisonData.map((d) => d.expense_realization),
          itemStyle: { color: '#ef4444', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Beban (Proyeksi)'),
          type: 'bar',
          data: comparisonData.map((d) => d.expense_projection),
          itemStyle: { color: '#f59e0b', borderRadius: [4, 4, 0, 0] },
        },
      ],
    }),
    [comparisonData, brand.theme_primary, t],
  );

  const burnUpOption = useMemo(
    () => ({
      tooltip: {
        trigger: 'axis',
        valueFormatter: (v: unknown) => (v == null ? '-' : formatIdr(Number(v))),
      },
      legend: { top: 0 },
      grid: { left: 16, right: 16, bottom: 16, top: 40, containLabel: true },
      xAxis: { type: 'category', data: MONTHS },
      yAxis: {
        type: 'value',
        axisLabel: { formatter: (v: number) => formatCompactIdr(v) },
      },
      series: [
        {
          name: t('Pagu Anggaran'),
          type: 'line',
          smooth: true,
          data: cumulativeBudget,
          lineStyle: { width: 2, color: brand.theme_dark || '#1a1f5e' },
          itemStyle: { color: brand.theme_dark || '#1a1f5e' },
        },
        {
          name: t('Realisasi Kumulatif'),
          type: 'line',
          smooth: true,
          areaStyle: { opacity: 0.16, color: '#10b981' },
          data: cumulativeRealization,
          lineStyle: { width: 3, color: '#10b981' },
          itemStyle: { color: '#10b981' },
        },
        {
          name: t('Proyeksi Kumulatif'),
          type: 'line',
          smooth: true,
          data: cumulativeProjection,
          lineStyle: { width: 2, type: 'dashed', color: '#f59e0b' },
          itemStyle: { color: '#f59e0b' },
        },
      ],
    }),
    [cumulativeBudget, cumulativeRealization, cumulativeProjection, brand.theme_dark, t],
  );

  const gaugeOption = useMemo(
    () => ({
      tooltip: { formatter: '{a}<br/>{b}: {c}%' },
      series: [
        {
          name: t('Rasio Penyerapan'),
          type: 'gauge',
          startAngle: 200,
          endAngle: -20,
          min: 0,
          max: 120,
          progress: { show: true, width: 14, roundCap: true },
          pointer: { show: true, length: '55%' },
          axisLine: { lineStyle: { width: 14 } },
          axisTick: { show: false },
          splitLine: { length: 8, lineStyle: { width: 1.5 } },
          axisLabel: { distance: 18, fontSize: 10 },
          detail: {
            valueAnimation: true,
            formatter: '{value}%',
            fontSize: 22,
            fontWeight: 700,
            offsetCenter: [0, '68%'],
          },
          data: [
            {
              value: stats.absorption_rate,
              name: `${t('Outlook')}: ${stats.outlook_rate}%`,
              itemStyle: { color: brand.theme_primary || '#960b10' },
            },
          ],
        },
      ],
    }),
    [stats.absorption_rate, stats.outlook_rate, brand.theme_primary, t],
  );

  const activeOrgSeries =
    orgLevel === 'directorate'
      ? directorateData
      : orgLevel === 'bureau'
        ? bureauData
        : departmentData;

  const orgChartOption = useMemo(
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
        data: activeOrgSeries.map((d) => d.label),
        axisLabel: { interval: 0, rotate: activeOrgSeries.length > 6 ? 20 : 0 },
      },
      yAxis: {
        type: 'value',
        axisLabel: { formatter: (v: number) => formatCompactIdr(v) },
      },
      series: [
        {
          name: t('Anggaran'),
          type: 'bar',
          data: activeOrgSeries.map((d) => d.budget),
          itemStyle: { color: brand.theme_dark || '#1a1f5e', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Realisasi'),
          type: 'bar',
          data: activeOrgSeries.map((d) => d.realization),
          itemStyle: { color: '#10b981', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Proyeksi'),
          type: 'bar',
          data: activeOrgSeries.map((d) => d.projection),
          itemStyle: { color: '#f59e0b', borderRadius: [4, 4, 0, 0] },
        },
      ],
    }),
    [activeOrgSeries, brand.theme_dark, t],
  );

  return (
    <AppLayout
      title={t('Dashboard - Analytics')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Analytics') }]}
    >
      <div className="space-y-6">
        {/* Page Header */}
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Analytics Dashboard')}
            </h1>
            {activePeriod ? (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Menampilkan visualisasi data untuk periode:')}{' '}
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

        {activePeriod ? (
          <>
            {/* Section: Anggaran Pendapatan */}
            <section className="space-y-3">
              <div className="flex items-center gap-2">
                <span className="flex size-7 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                  <TrendingUp className="size-4" />
                </span>
                <h2 className="text-base font-semibold text-foreground">
                  {t('Anggaran Pendapatan')}
                </h2>
              </div>

              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Total Pendapatan')}
                      </span>
                      <span className="rounded-lg bg-brand-primary/10 p-2 text-brand-primary">
                        <Wallet className="size-4" />
                      </span>
                    </div>
                    <div className="text-xl font-bold tabular-nums">
                      {formatIdr(incomeStats.total_budget)}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('Pagu Rencana Kerja (RKAP)')}
                    </p>
                  </CardContent>
                </Card>

                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Realisasi (YTD)')}
                      </span>
                      <span className="rounded-lg bg-emerald-500/12 p-2 text-emerald-600 dark:text-emerald-400">
                        <CheckCircle2 className="size-4" />
                      </span>
                    </div>
                    <div className="text-xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                      {formatIdr(incomeStats.total_realization)}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('Penyerapan:')} <strong>{incomeStats.absorption_rate}%</strong>
                    </p>
                  </CardContent>
                </Card>

                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Proyeksi Akhir Tahun')}
                      </span>
                      <span className="rounded-lg bg-amber-500/15 p-2 text-amber-600 dark:text-amber-400">
                        <Calculator className="size-4" />
                      </span>
                    </div>
                    <div className="text-xl font-bold tabular-nums text-amber-600 dark:text-amber-400">
                      {formatIdr(incomeStats.total_projection)}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('Outlook Rate:')} <strong>{incomeStats.outlook_rate}%</strong>
                    </p>
                  </CardContent>
                </Card>

                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Selisih Target')}
                      </span>
                      <span
                        className={`rounded-lg p-2 ${
                          isIncomeShort
                            ? 'bg-red-500/12 text-red-600 dark:text-red-400'
                            : 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400'
                        }`}
                      >
                        <LineChart className="size-4" />
                      </span>
                    </div>
                    <div
                      className={`text-xl font-bold tabular-nums ${
                        isIncomeShort
                          ? 'text-red-600 dark:text-red-400'
                          : 'text-emerald-600 dark:text-emerald-400'
                      }`}
                    >
                      {formatIdr(Math.abs(incomeVariance))}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {isIncomeShort ? t('Kurang dari Target') : t('Melampaui Target')}
                    </p>
                  </CardContent>
                </Card>
              </div>
            </section>

            {/* Section: Anggaran Beban */}
            <section className="space-y-3">
              <div className="flex items-center gap-2">
                <span className="flex size-7 items-center justify-center rounded-full bg-red-500/15 text-red-600 dark:text-red-400">
                  <TrendingDown className="size-4" />
                </span>
                <h2 className="text-base font-semibold text-foreground">{t('Anggaran Beban')}</h2>
              </div>

              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Total Beban')}
                      </span>
                      <span className="rounded-lg bg-brand-primary/10 p-2 text-brand-primary">
                        <Wallet className="size-4" />
                      </span>
                    </div>
                    <div className="text-xl font-bold tabular-nums">
                      {formatIdr(expenseStats.total_budget)}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('Pagu Rencana Kerja (RKAP)')}
                    </p>
                  </CardContent>
                </Card>

                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Realisasi (YTD)')}
                      </span>
                      <span className="rounded-lg bg-red-500/12 p-2 text-red-600 dark:text-red-400">
                        <Receipt className="size-4" />
                      </span>
                    </div>
                    <div className="text-xl font-bold tabular-nums text-red-600 dark:text-red-400">
                      {formatIdr(expenseStats.total_realization)}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('Penyerapan:')} <strong>{expenseStats.absorption_rate}%</strong>
                    </p>
                  </CardContent>
                </Card>

                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Proyeksi Akhir Tahun')}
                      </span>
                      <span className="rounded-lg bg-amber-500/15 p-2 text-amber-600 dark:text-amber-400">
                        <Calculator className="size-4" />
                      </span>
                    </div>
                    <div className="text-xl font-bold tabular-nums text-amber-600 dark:text-amber-400">
                      {formatIdr(expenseStats.total_projection)}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('Outlook Rate:')} <strong>{expenseStats.outlook_rate}%</strong>
                    </p>
                  </CardContent>
                </Card>

                <Card>
                  <CardContent className="p-5">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Sisa Pagu / Efisiensi')}
                      </span>
                      <span
                        className={`rounded-lg p-2 ${
                          isExpenseOver
                            ? 'bg-red-500/12 text-red-600 dark:text-red-400'
                            : 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400'
                        }`}
                      >
                        <PieChart className="size-4" />
                      </span>
                    </div>
                    <div
                      className={`text-xl font-bold tabular-nums ${
                        isExpenseOver
                          ? 'text-red-600 dark:text-red-400'
                          : 'text-emerald-600 dark:text-emerald-400'
                      }`}
                    >
                      {formatIdr(Math.abs(expenseVariance))}
                    </div>
                    <p className="text-xs text-muted-foreground mt-1">
                      {isExpenseOver ? t('Melebihi Anggaran') : t('Sisa Alokasi Pagu')}
                    </p>
                  </CardContent>
                </Card>
              </div>
            </section>

            {/* Annual Comparison Chart */}
            <Card>
              <CardHeader>
                <CardTitle>{t('Komparasi RKAP Antar Tahun')}</CardTitle>
                <CardDescription>
                  {t(
                    'Perbandingan Anggaran, Realisasi YTD, dan Proyeksi Akhir Tahun untuk Pemasukan dan Pengeluaran (Tahun Lalu, Tahun Berjalan, dan Tahun Depan)',
                  )}
                </CardDescription>
              </CardHeader>
              <CardContent>
                <EChart option={annualComparisonOption} height={340} />
              </CardContent>
            </Card>

            {/* Burn-Up & Utilization Gauge */}
            <div className="grid gap-6 lg:grid-cols-12">
              <Card className="lg:col-span-8">
                <CardHeader>
                  <CardTitle>{t('Tren Kumulatif Realisasi & Proyeksi')}</CardTitle>
                  <CardDescription>
                    {t('Analisis Pacing Bulanan (Januari - Desember)')}
                  </CardDescription>
                </CardHeader>
                <CardContent>
                  <EChart option={burnUpOption} height={320} />
                </CardContent>
              </Card>

              <Card className="lg:col-span-4">
                <CardHeader>
                  <CardTitle>{t('Rasio Penyerapan')}</CardTitle>
                  <CardDescription>
                    {t('Realisasi YTD vs. Proyeksi Akhir Tahun')}
                  </CardDescription>
                </CardHeader>
                <CardContent className="flex items-center justify-center">
                  <EChart option={gaugeOption} height={300} />
                </CardContent>
              </Card>
            </div>

            {/* Unit Kerja Comparison */}
            <Card>
              <CardHeader className="flex-row flex-wrap items-center justify-between gap-4 space-y-0">
                <div>
                  <CardTitle>{t('Penyerapan Anggaran')}</CardTitle>
                  <CardDescription>{t('Komparasi Penyerapan per Unit Kerja')}</CardDescription>
                </div>
                <div className="inline-flex rounded-lg border border-border bg-muted p-1 gap-1">
                  {!isKepalaDept && (
                    <Button
                      size="sm"
                      variant={orgLevel === 'directorate' ? 'default' : 'ghost'}
                      onClick={() => setOrgLevel('directorate')}
                    >
                      {lvl1}
                    </Button>
                  )}
                  <Button
                    size="sm"
                    variant={orgLevel === 'department' ? 'default' : 'ghost'}
                    onClick={() => setOrgLevel('department')}
                  >
                    {lvl2}
                  </Button>
                  {isKepalaDept && (
                    <Button
                      size="sm"
                      variant={orgLevel === 'bureau' ? 'default' : 'ghost'}
                      onClick={() => setOrgLevel('bureau')}
                    >
                      {lvl3}
                    </Button>
                  )}
                </div>
              </CardHeader>
              <CardContent>
                <EChart option={orgChartOption} height={340} />
              </CardContent>
            </Card>
          </>
        ) : (
          <Card>
            <CardContent className="py-16 text-center space-y-2">
              <AlertCircle className="mx-auto size-10 text-amber-500" />
              <h3 className="text-lg font-semibold">{t('Belum Ada Data RKAP Aktif')}</h3>
              <p className="text-sm text-muted-foreground">
                {t('Sistem tidak menemukan periode RKAP yang aktif untuk divisualisasikan.')}
              </p>
            </CardContent>
          </Card>
        )}
      </div>
    </AppLayout>
  );
}
