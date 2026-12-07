import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
  AlertCircle,
  Calculator,
  CheckCircle2,
  Search,
  TrendingDown,
  TrendingUp,
  Wallet,
} from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import type { KpiStats, PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { EChart } from '@/components/charts/EChart';
import { DrilldownModal, type DrilldownConfig } from '@/components/rkap/DrilldownModal';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface CoaGroupSummary {
  id: number;
  code: string;
  name: string;
  budget: number;
  realization: number;
  projection: number;
  variance: number;
  absorption_rate: number;
}

interface DetailedCoa {
  code: string;
  title: string;
  group_name: string;
  group_id: number;
  budget: number;
  realization: number;
  projection: number;
  variance: number;
  absorption_rate: number;
}

interface CapexProps {
  activePeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  stats: KpiStats & { variance: number };
  coaGroupSummary: CoaGroupSummary[];
  detailedCoas: DetailedCoa[];
}

export default function Capex({
  activePeriod,
  finalizedPeriods,
  stats,
  coaGroupSummary,
  detailedCoas,
}: CapexProps) {
  const { brand } = usePage<AppPageProps>().props;
  const { t } = useTrans();

  const [onlyActive, setOnlyActive] = useState(false);
  const [search, setSearch] = useState('');
  const [drilldown, setDrilldown] = useState<DrilldownConfig | null>(null);

  const handlePeriodChange = (periodId: number) => {
    router.get('/analytics/capex', { period_id: periodId }, { preserveScroll: true });
  };

  const isOverBudget = stats.variance < 0;

  const filteredCoas = useMemo(() => {
    const q = search.trim().toLowerCase();
    return detailedCoas.filter((c) => {
      if (onlyActive && c.budget <= 0 && c.realization <= 0 && c.projection <= 0) {
        return false;
      }
      if (q && !c.code.toLowerCase().includes(q) && !c.title.toLowerCase().includes(q) && !c.group_name.toLowerCase().includes(q)) {
        return false;
      }
      return true;
    });
  }, [detailedCoas, onlyActive, search]);

  const barOption = useMemo(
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
        data: coaGroupSummary.map((g) => g.name),
        axisLabel: { interval: 0, rotate: coaGroupSummary.length > 4 ? 18 : 0 },
      },
      yAxis: {
        type: 'value',
        axisLabel: { formatter: (v: number) => formatCompactIdr(v) },
      },
      series: [
        {
          name: t('Anggaran'),
          type: 'bar',
          data: coaGroupSummary.map((g) => g.budget),
          itemStyle: { color: brand.theme_dark || '#1a1f5e', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Realisasi YTD'),
          type: 'bar',
          data: coaGroupSummary.map((g) => g.realization),
          itemStyle: { color: '#10b981', borderRadius: [4, 4, 0, 0] },
        },
        {
          name: t('Proyeksi'),
          type: 'bar',
          data: coaGroupSummary.map((g) => g.projection),
          itemStyle: { color: '#f59e0b', borderRadius: [4, 4, 0, 0] },
        },
      ],
    }),
    [coaGroupSummary, brand.theme_dark, t],
  );

  const gaugeOption = useMemo(
    () => ({
      tooltip: { formatter: '{a}<br/>{b}: {c}%' },
      series: [
        {
          name: t('Rasio Penyerapan Capex'),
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
              itemStyle: { color: '#10b981' },
            },
          ],
        },
      ],
    }),
    [stats.absorption_rate, stats.outlook_rate, t],
  );

  return (
    <AppLayout
      title={t('Laporan - Capex')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Laporan Capex') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laporan Capex')}
            </h1>
            {activePeriod ? (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Menampilkan Laporan Belanja Modal (Capex) untuk periode:')}{' '}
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
            {/* KPI Summary Cards */}
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">
                      {t('Anggaran Capex')}
                    </span>
                    <span className="rounded-lg bg-brand-primary/10 p-2 text-brand-primary">
                      <Wallet className="size-4" />
                    </span>
                  </div>
                  <div className="text-xl font-bold tabular-nums">
                    {formatIdr(stats.total_budget)}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">{t('Pagu Alokasi Capex')}</p>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">
                      {t('Realisasi Capex YTD')}
                    </span>
                    <span className="rounded-lg bg-emerald-500/12 p-2 text-emerald-600 dark:text-emerald-400">
                      <CheckCircle2 className="size-4" />
                    </span>
                  </div>
                  <div className="text-xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                    {formatIdr(stats.total_realization)}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {t('Penyerapan:')} <strong>{stats.absorption_rate}%</strong>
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
                    {formatIdr(stats.total_projection)}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {t('Outlook Rate:')} <strong>{stats.outlook_rate}%</strong>
                  </p>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">
                      {t('Sisa Pagu Capex')}
                    </span>
                    <span
                      className={`rounded-lg p-2 ${
                        isOverBudget
                          ? 'bg-red-500/12 text-red-600 dark:text-red-400'
                          : 'bg-sky-500/12 text-sky-600 dark:text-sky-400'
                      }`}
                    >
                      {isOverBudget ? (
                        <TrendingUp className="size-4" />
                      ) : (
                        <TrendingDown className="size-4" />
                      )}
                    </span>
                  </div>
                  <div
                    className={`text-xl font-bold tabular-nums ${
                      isOverBudget
                        ? 'text-red-600 dark:text-red-400'
                        : 'text-sky-600 dark:text-sky-400'
                    }`}
                  >
                    {formatIdr(Math.abs(stats.variance))}
                  </div>
                  <p className="text-xs text-muted-foreground mt-1">
                    {isOverBudget ? t('Melebihi Anggaran') : t('Sisa Alokasi Pagu')}
                  </p>
                </CardContent>
              </Card>
            </div>

            {/* Charts */}
            <div className="grid gap-6 lg:grid-cols-12">
              <Card className="lg:col-span-8">
                <CardHeader>
                  <CardTitle>{t('Komparasi Capex per Golongan COA')}</CardTitle>
                  <CardDescription>
                    {t('Perbandingan Anggaran, Realisasi YTD, dan Proyeksi Akhir Tahun per Kelompok')}
                  </CardDescription>
                </CardHeader>
                <CardContent>
                  {coaGroupSummary.length > 0 ? (
                    <EChart option={barOption} height={320} />
                  ) : (
                    <div className="py-12 text-center text-sm text-muted-foreground">
                      {t('Tidak ada data kelompok COA yang terpetakan untuk periode ini.')}
                    </div>
                  )}
                </CardContent>
              </Card>

              <Card className="lg:col-span-4">
                <CardHeader>
                  <CardTitle>{t('Rasio Penyerapan Capex')}</CardTitle>
                  <CardDescription>{t('Rasio Realisasi Terhadap Total Anggaran')}</CardDescription>
                </CardHeader>
                <CardContent className="flex items-center justify-center">
                  <EChart option={gaugeOption} height={300} />
                </CardContent>
              </Card>
            </div>

            {/* Group Summary Table */}
            <Card>
              <CardHeader className="border-b border-border">
                <CardTitle>{t('Ringkasan Capex Berdasarkan Golongan Akun')}</CardTitle>
                <CardDescription>
                  {t('Rekapitulasi total anggaran dan realisasi belanja modal berdasarkan golongan COA')}
                </CardDescription>
              </CardHeader>
              <div className="overflow-x-auto">
                <table className="w-full text-sm border-collapse">
                  <thead>
                    <tr className="border-b border-border bg-muted/60 text-xs uppercase text-muted-foreground">
                      <th className="px-4 py-3 text-left font-semibold">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left font-semibold">
                        {t('Golongan Akun (COA Group)')}
                      </th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Anggaran (Budget)')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Realisasi (YTD)')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi (Outlook)')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Selisih / Sisa Pagu')}</th>
                      <th className="px-4 py-3 text-center font-semibold">{t('Penyerapan')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {coaGroupSummary.length === 0 ? (
                      <tr>
                        <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                          {t('Tidak ada data ringkasan golongan COA untuk periode ini.')}
                        </td>
                      </tr>
                    ) : (
                      coaGroupSummary.map((cg) => (
                        <tr key={cg.id} className="hover:bg-muted/35">
                          <td className="px-4 py-3">
                            <Badge variant="secondary" className="font-mono">
                              {cg.code}
                            </Badge>
                          </td>
                          <td className="px-4 py-3 font-semibold">{cg.name}</td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
                            {formatIdr(cg.budget)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                            {formatIdr(cg.realization)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums text-amber-600 dark:text-amber-400 whitespace-nowrap">
                            {formatIdr(cg.projection)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
                            {cg.variance > 0 ? (
                              <span className="text-emerald-600 dark:text-emerald-400">
                                {formatIdr(cg.variance)}
                              </span>
                            ) : cg.variance < 0 ? (
                              <span className="text-red-600 dark:text-red-400">
                                ({formatIdr(Math.abs(cg.variance))})
                              </span>
                            ) : (
                              <span className="text-muted-foreground">-</span>
                            )}
                          </td>
                          <td className="px-4 py-3 text-center font-mono font-bold">
                            {cg.absorption_rate}%
                          </td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </Card>

            {/* Detailed COA Table */}
            <Card>
              <CardHeader className="flex-row flex-wrap items-center justify-between gap-4 space-y-0 border-b border-border">
                <div>
                  <CardTitle>{t('Rincian Detail Akun COA Capex')}</CardTitle>
                  <CardDescription>
                    {t('Menampilkan')} {filteredCoas.length} / {detailedCoas.length} {t('akun')}
                  </CardDescription>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                  <label className="inline-flex items-center gap-2 text-xs font-semibold text-muted-foreground cursor-pointer select-none">
                    <input
                      type="checkbox"
                      checked={onlyActive}
                      onChange={(e) => setOnlyActive(e.target.checked)}
                      className="size-4 accent-brand-primary cursor-pointer"
                    />
                    <span>{t('Tampilkan Hanya yang Aktif')}</span>
                  </label>
                  <div className="relative w-64">
                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                      value={search}
                      onChange={(e) => setSearch(e.target.value)}
                      placeholder={t('Cari kode atau nama akun...')}
                      className="h-9 pl-9 text-xs"
                    />
                  </div>
                </div>
              </CardHeader>

              <div className="max-h-[520px] overflow-auto">
                <table className="w-full text-sm border-collapse">
                  <thead className="sticky top-0 z-10 bg-muted/95 backdrop-blur-xs border-b border-border text-xs uppercase text-muted-foreground">
                    <tr>
                      <th className="px-4 py-3 text-left font-semibold">{t('Akun COA')}</th>
                      <th className="px-4 py-3 text-left font-semibold">
                        {t('Golongan (COA Group)')}
                      </th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Anggaran')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Realisasi YTD')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi')}</th>
                      <th className="px-4 py-3 text-right font-semibold">{t('Selisih / Sisa')}</th>
                      <th className="px-4 py-3 text-center font-semibold">{t('Penyerapan')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {filteredCoas.length === 0 ? (
                      <tr>
                        <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                          {t('Tidak ada rincian akun COA untuk periode ini.')}
                        </td>
                      </tr>
                    ) : (
                      filteredCoas.map((coa) => (
                        <tr key={coa.code} className="hover:bg-muted/35">
                          <td className="px-4 py-2.5">
                            <button
                              type="button"
                              onClick={() =>
                                setDrilldown({
                                  title: `${coa.code} - ${coa.title}`,
                                  subtitle: activePeriod.title,
                                  fetchUrl: `/analytics/coa-detail?coa_code=${encodeURIComponent(coa.code)}&period_id=${activePeriod.id}`,
                                })
                              }
                              className="text-left group cursor-pointer"
                            >
                              <Badge variant="default" className="font-mono text-[11px] mb-1">
                                {coa.code}
                              </Badge>
                              <div className="font-semibold text-brand-primary group-hover:underline max-w-xs leading-snug">
                                {coa.title}
                              </div>
                            </button>
                          </td>
                          <td className="px-4 py-2.5 text-xs text-muted-foreground">
                            {coa.group_name}
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                            {formatIdr(coa.budget)}
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                            {formatIdr(coa.realization)}
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums text-amber-600 dark:text-amber-400 whitespace-nowrap">
                            {formatIdr(coa.projection)}
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                            {coa.variance > 0 ? (
                              <span className="text-emerald-600 dark:text-emerald-400">
                                {formatIdr(coa.variance)}
                              </span>
                            ) : coa.variance < 0 ? (
                              <span className="text-red-600 dark:text-red-400">
                                ({formatIdr(Math.abs(coa.variance))})
                              </span>
                            ) : (
                              <span className="text-muted-foreground">-</span>
                            )}
                          </td>
                          <td className="px-4 py-2.5 text-center font-mono font-bold">
                            {coa.absorption_rate}%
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
