import { Fragment, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
  AlertCircle,
  BarChart3,
  Calculator,
  Calendar,
  ChevronDown,
  ChevronUp,
  Info,
  List,
  Lock,
  TrendingUp,
  Wallet,
} from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import type {
  PeriodItem,
  PlGroup,
  PlMonthlyGroup,
  PlSummaryEntry,
  PlSummaryMap,
  PlSummaryMonthlyEntry,
} from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { DrilldownModal, type DrilldownConfig } from '@/components/rkap/DrilldownModal';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { formatIdr } from '@/lib/currency';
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

interface ProfitLossProps {
  activePeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  restricted?: boolean;
  restrictedTitle?: string;
  restrictedMessage?: string;
  plGroups: Record<string, PlGroup>;
  plSummary: PlSummaryMap;
  plGroupsMonthly: Record<string, PlMonthlyGroup>;
  plSummaryMonthly: Record<string, PlSummaryMonthlyEntry>;
}

const MONTH_LABELS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

function VarianceCell({ variance }: { variance: number }) {
  if (variance > 0) {
    return (
      <span className="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 font-medium">
        <ChevronUp className="size-3.5" />
        {formatIdr(variance)}
      </span>
    );
  }
  if (variance < 0) {
    return (
      <span className="inline-flex items-center gap-1 text-red-600 dark:text-red-400 font-medium">
        <ChevronDown className="size-3.5" />
        ({formatIdr(Math.abs(variance))})
      </span>
    );
  }
  return <span className="text-muted-foreground">-</span>;
}

export default function ProfitLoss({
  activePeriod,
  finalizedPeriods,
  restricted = false,
  restrictedTitle,
  restrictedMessage,
  plGroups,
  plSummary,
  plGroupsMonthly,
  plSummaryMonthly,
}: ProfitLossProps) {
  const { auth } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const isKepalaDept = restricted || (auth.user?.flags.is_kepala_departemen ?? false);

  const [viewMode, setViewMode] = useState<'cumulative' | 'monthly'>('cumulative');
  const [monthlyType, setMonthlyType] = useState<'budget' | 'realization' | 'projection'>('budget');
  const [drilldown, setDrilldown] = useState<DrilldownConfig | null>(null);

  const handlePeriodChange = (periodId: number) => {
    router.get('/analytics/report', { period_id: periodId }, { preserveScroll: true });
  };

  const openCoaGroupDetail = (id: number | string, label: string) => {
    if (!activePeriod) return;
    setDrilldown({
      title: label,
      subtitle: activePeriod.title,
      fetchUrl: `/analytics/coa-group-detail?coa_group_id=${encodeURIComponent(String(id))}&period_id=${activePeriod.id}`,
      exportUrl: `/analytics/coa-group-detail?coa_group_id=${encodeURIComponent(String(id))}&period_id=${activePeriod.id}&export=excel`,
    });
  };

  const summaryRow = (entry: PlSummaryEntry | undefined, bgClass: string, labelClass: string) => {
    if (!entry) return null;
    const variance = entry.projection - entry.budget;
    return (
      <tr className={`font-bold ${bgClass}`}>
        <td className={`px-4 py-3 ${labelClass}`}>{entry.label}</td>
        <td className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
          {formatIdr(entry.budget)}
        </td>
        <td className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
          {formatIdr(entry.realization)}
        </td>
        <td className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
          {formatIdr(entry.projection)}
        </td>
        <td className="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
          <VarianceCell variance={variance} />
        </td>
      </tr>
    );
  };

  const monthlySummaryRow = (key: string, bgClass: string, labelClass: string) => {
    const entry = plSummaryMonthly[key];
    if (!entry) return null;
    const values = entry[monthlyType] ?? {};
    const rowTotal = Array.from({ length: 12 }, (_, i) => values[i + 1] ?? 0).reduce((a, b) => a + b, 0);

    return (
      <tr className={`font-bold ${bgClass}`}>
        <td className={`px-4 py-2.5 sticky left-0 z-10 bg-inherit ${labelClass}`}>{entry.label}</td>
        {MONTH_LABELS.map((_, idx) => (
          <td key={idx} className="px-3 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
            {formatIdr(values[idx + 1] ?? 0)}
          </td>
        ))}
        <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
          {formatIdr(rowTotal)}
        </td>
      </tr>
    );
  };

  return (
    <AppLayout
      title={t('Laporan - Laba Rugi')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Laporan Laba Rugi') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laporan Laba Rugi')}
            </h1>
            {activePeriod ? (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Menampilkan Laporan Laba Rugi untuk periode:')}{' '}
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

        {activePeriod && isKepalaDept && (
          <Card>
            <CardContent className="py-16 text-center space-y-2">
              <Lock className="mx-auto size-10 text-amber-500" />
              <h3 className="text-lg font-semibold">{restrictedTitle || t('Akses Dibatasi')}</h3>
              <p className="text-sm text-muted-foreground">
                {restrictedMessage ||
                  t('Kepala Departemen tidak memiliki hak akses untuk melihat Laporan Laba Rugi.')}
              </p>
            </CardContent>
          </Card>
        )}

        {activePeriod && !isKepalaDept && (
          <>
            {/* P&L Summary KPI Cards */}
            <Card>
              <CardHeader>
                <CardTitle>{t('Ringkasan Laba Rugi (P&L Summary)')}</CardTitle>
                <CardDescription>{t('Ikhtisar Pendapatan & Beban Periode ini')}</CardDescription>
              </CardHeader>
              <CardContent className="space-y-6">
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                  <div className="rounded-xl bg-emerald-500/10 p-4 border border-emerald-500/20">
                    <div className="flex items-center gap-2 text-xs font-semibold text-emerald-700 dark:text-emerald-400 mb-2">
                      <TrendingUp className="size-4" />
                      <span>{t('Revenue')}</span>
                    </div>
                    <div className="text-lg font-bold tabular-nums text-emerald-700 dark:text-emerald-300">
                      {formatIdr(plSummary.revenue?.budget)}
                    </div>
                    <div className="text-xs text-muted-foreground mt-1 tabular-nums">
                      Real: {formatIdr(plSummary.revenue?.realization)}
                    </div>
                  </div>

                  <div className="rounded-xl bg-blue-500/10 p-4 border border-blue-500/20">
                    <div className="flex items-center gap-2 text-xs font-semibold text-blue-700 dark:text-blue-400 mb-2">
                      <Calculator className="size-4" />
                      <span>{t('Gross Profit')}</span>
                    </div>
                    <div className="text-lg font-bold tabular-nums text-blue-700 dark:text-blue-300">
                      {formatIdr(plSummary.gross_profit?.budget)}
                    </div>
                    <div className="text-xs text-muted-foreground mt-1 tabular-nums">
                      Real: {formatIdr(plSummary.gross_profit?.realization)}
                    </div>
                  </div>

                  <div className="rounded-xl bg-brand-primary/10 p-4 border border-brand-primary/20">
                    <div className="flex items-center gap-2 text-xs font-semibold text-brand-primary mb-2">
                      <BarChart3 className="size-4" />
                      <span>{t('EBITDA')}</span>
                    </div>
                    <div className="text-lg font-bold tabular-nums text-brand-primary">
                      {formatIdr(plSummary.ebitda?.budget)}
                    </div>
                    <div className="text-xs text-muted-foreground mt-1 tabular-nums">
                      Real: {formatIdr(plSummary.ebitda?.realization)}
                    </div>
                  </div>

                  <div
                    className="rounded-xl p-4 text-white shadow-sm"
                    style={{ background: 'linear-gradient(135deg, #059669 0%, #10b981 100%)' }}
                  >
                    <div className="flex items-center gap-2 text-xs font-semibold text-white/90 mb-2">
                      <Wallet className="size-4" />
                      <span>{t('Net Profit')}</span>
                    </div>
                    <div className="text-lg font-bold tabular-nums">
                      {formatIdr(plSummary.net_profit?.budget)}
                    </div>
                    <div className="text-xs text-white/80 mt-1 tabular-nums">
                      Real: {formatIdr(plSummary.net_profit?.realization)}
                    </div>
                  </div>
                </div>

                {/* Statement Flow Highlights */}
                <div className="grid gap-4 md:grid-cols-2 pt-2 border-t border-border">
                  <div className="space-y-2.5">
                    {[
                      { key: 'revenue', title: t('Pendapatan'), sub: t('Revenue') },
                      { key: 'direct_cost', title: t('Beban Langsung'), sub: t('Direct Cost') },
                      { key: 'gross_profit', title: t('Laba Kotor'), sub: t('Gross Profit'), highlight: true },
                      { key: 'indirect_cost', title: t('Beban Tidak Langsung'), sub: t('Indirect Cost') },
                    ].map((row) => {
                      const entry = plSummary[row.key as keyof PlSummaryMap];
                      return (
                        <div
                          key={row.key}
                          className={`flex items-center justify-between rounded-lg px-3 py-2.5 ${
                            row.highlight ? 'bg-muted/70 font-semibold' : ''
                          }`}
                        >
                          <div>
                            <div className="text-sm font-semibold">{row.title}</div>
                            <div className="text-xs text-muted-foreground">{row.sub}</div>
                          </div>
                          <div className="text-right font-mono tabular-nums">
                            <div className="text-sm font-bold">{formatIdr(entry?.budget)}</div>
                            <div className="text-xs text-muted-foreground">
                              Real: {formatIdr(entry?.realization)}
                            </div>
                          </div>
                        </div>
                      );
                    })}
                  </div>

                  <div className="space-y-2.5">
                    {[
                      { key: 'operating_profit', title: t('Laba (Rugi) Usaha'), sub: t('Operating Profit'), highlight: true },
                      { key: 'other_income', title: t('Pendapatan Lainnya'), sub: t('Other Income') },
                      { key: 'other_expense', title: t('Beban Lainnya'), sub: t('Other Expense') },
                      { key: 'net_profit', title: t('Laba Bersih'), sub: t('Net Profit'), net: true },
                    ].map((row) => {
                      const entry = plSummary[row.key as keyof PlSummaryMap];
                      return (
                        <div
                          key={row.key}
                          className={`flex items-center justify-between rounded-lg px-3 py-2.5 ${
                            row.net
                              ? 'bg-emerald-500/12 text-emerald-800 dark:text-emerald-300 font-bold'
                              : row.highlight
                                ? 'bg-muted/70 font-semibold'
                                : ''
                          }`}
                        >
                          <div>
                            <div className="text-sm font-semibold">{row.title}</div>
                            <div className="text-xs opacity-75">{row.sub}</div>
                          </div>
                          <div className="text-right font-mono tabular-nums">
                            <div className="text-sm font-bold">{formatIdr(entry?.budget)}</div>
                            <div className="text-xs opacity-80">
                              Real: {formatIdr(entry?.realization)}
                            </div>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              </CardContent>
            </Card>

            {/* Detailed P&L Table */}
            <Card>
              <CardHeader className="flex-row flex-wrap items-center justify-between gap-4 space-y-0 border-b border-border">
                <div>
                  <CardTitle>{t('Laporan Laba Rugi (Profit & Loss Statement)')}</CardTitle>
                  <CardDescription>
                    {t('Akumulasi anggaran, realisasi, dan proyeksi berdasarkan pemetaan kategori P&L')}
                  </CardDescription>
                </div>

                <div className="inline-flex rounded-lg border border-border bg-muted p-1 gap-1">
                  <Button
                    size="sm"
                    variant={viewMode === 'cumulative' ? 'default' : 'ghost'}
                    onClick={() => setViewMode('cumulative')}
                  >
                    <List className="size-3.5" />
                    <span>{t('Ringkasan Kumulatif')}</span>
                  </Button>
                  <Button
                    size="sm"
                    variant={viewMode === 'monthly' ? 'default' : 'ghost'}
                    onClick={() => setViewMode('monthly')}
                  >
                    <Calendar className="size-3.5" />
                    <span>{t('Rincian Bulanan')}</span>
                  </Button>
                </div>
              </CardHeader>

              {viewMode === 'cumulative' ? (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm border-collapse">
                    <thead>
                      <tr className="border-b border-border bg-muted/60 text-xs uppercase text-muted-foreground">
                        <th className="px-4 py-3 text-left font-semibold">{t('Kategori / Golongan')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Anggaran (Budget)')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Realisasi YTD')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi (Outlook)')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Selisih (Variance)')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {Object.entries(plGroups).map(([groupKey, group]) => {
                        const isGroupExpense =
                          groupKey === 'Direct Cost' || groupKey === 'Indirect Cost';
                        const subVariance = isGroupExpense
                          ? group.budget_subtotal - group.projection_subtotal
                          : group.projection_subtotal - group.budget_subtotal;

                        return (
                          <Fragment key={groupKey}>
                            <tr className="bg-muted/50 font-bold text-xs uppercase tracking-wider">
                              <td colSpan={5} className="px-4 py-2.5 text-foreground">
                                {group.label}
                              </td>
                            </tr>

                            {group.items.map((item) => {
                              const isExpense =
                                groupKey === 'Direct Cost' ||
                                groupKey === 'Indirect Cost' ||
                                ['7000', '7001', '7001A', '7002', '7002A', '7004', '7005'].includes(
                                  item.key,
                                );
                              const itemVariance = isExpense
                                ? item.budget - item.projection
                                : item.projection - item.budget;

                              return (
                                <tr key={`${groupKey}-${item.id}`} className="hover:bg-muted/35">
                                  <td className="px-4 py-2.5 pl-7">
                                    <button
                                      type="button"
                                      onClick={() => openCoaGroupDetail(item.id, item.label)}
                                      className="inline-flex items-center gap-1.5 font-medium text-brand-primary hover:underline cursor-pointer text-left"
                                    >
                                      <span>{item.label}</span>
                                      <Info className="size-3.5 text-muted-foreground" />
                                    </button>
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                                    {formatIdr(item.budget)}
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                                    {formatIdr(item.realization)}
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                                    {formatIdr(item.projection)}
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                                    <VarianceCell variance={itemVariance} />
                                  </td>
                                </tr>
                              );
                            })}

                            <tr className="bg-muted/25 font-semibold">
                              <td className="px-4 py-2.5 pl-5 text-muted-foreground">
                                {t('Subtotal')} {group.label}
                              </td>
                              <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                                {formatIdr(group.budget_subtotal)}
                              </td>
                              <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-emerald-600 dark:text-emerald-400">
                                {formatIdr(group.realization_subtotal)}
                              </td>
                              <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap text-amber-600 dark:text-amber-400">
                                {formatIdr(group.projection_subtotal)}
                              </td>
                              <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                                <VarianceCell variance={subVariance} />
                              </td>
                            </tr>

                            {groupKey === 'Direct Cost' &&
                              summaryRow(
                                plSummary.gross_profit,
                                'bg-blue-500/10',
                                'text-blue-700 dark:text-blue-300',
                              )}
                            {groupKey === 'Indirect Cost' &&
                              summaryRow(
                                plSummary.operating_profit,
                                'bg-sky-500/10',
                                'text-sky-700 dark:text-sky-300',
                              )}
                          </Fragment>
                        );
                      })}

                      {summaryRow(
                        plSummary.net_profit,
                        'bg-emerald-500/12 border-t-2 border-emerald-500/30',
                        'text-emerald-700 dark:text-emerald-300',
                      )}
                      {summaryRow(
                        plSummary.ebitda,
                        'bg-brand-primary/8 border-t border-brand-primary/25',
                        'text-brand-primary',
                      )}
                    </tbody>
                  </table>
                </div>
              ) : (
                <div>
                  <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-muted/40 px-4 py-3">
                    <div className="flex items-center gap-2">
                      <span className="text-xs font-semibold text-muted-foreground">
                        {t('Pilih Tipe Data:')}
                      </span>
                      <div className="inline-flex rounded-lg border border-border bg-card p-0.5 gap-1">
                        {(
                          [
                            ['budget', t('Anggaran (Budget)')],
                            ['realization', t('Realisasi (Realization)')],
                            ['projection', t('Proyeksi (Outlook)')],
                          ] as const
                        ).map(([type, label]) => (
                          <Button
                            key={type}
                            size="sm"
                            variant={monthlyType === type ? 'default' : 'ghost'}
                            onClick={() => setMonthlyType(type)}
                          >
                            {label}
                          </Button>
                        ))}
                      </div>
                    </div>
                    <span className="text-xs text-muted-foreground">
                      {t('Menampilkan rincian nominal per bulan dari Januari hingga Desember')}
                    </span>
                  </div>

                  <div className="overflow-x-auto">
                    <table className="w-full text-xs border-collapse">
                      <thead>
                        <tr className="border-b border-border bg-muted/60 text-muted-foreground">
                          <th className="px-4 py-2.5 text-left font-semibold sticky left-0 z-10 bg-muted min-w-56">
                            {t('Kategori / Golongan')}
                          </th>
                          {MONTH_LABELS.map((m) => (
                            <th key={m} className="px-3 py-2.5 text-right font-semibold whitespace-nowrap">
                              {t(m)}
                            </th>
                          ))}
                          <th className="px-4 py-2.5 text-right font-semibold whitespace-nowrap">
                            {t('Total')}
                          </th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {Object.entries(plGroupsMonthly).map(([groupKey, group]) => {
                          const subMap =
                            group[`${monthlyType}_subtotal` as const] ?? {};
                          const subTotal = Array.from(
                            { length: 12 },
                            (_, i) => subMap[i + 1] ?? 0,
                          ).reduce((a, b) => a + b, 0);

                          return (
                            <Fragment key={groupKey}>
                              <tr className="bg-muted/50 font-bold uppercase tracking-wider">
                                <td colSpan={14} className="px-4 py-2 text-foreground">
                                  {group.label}
                                </td>
                              </tr>
                              {group.items.map((item) => {
                                const vals = item[monthlyType] ?? {};
                                const rowTotal = Array.from(
                                  { length: 12 },
                                  (_, i) => vals[i + 1] ?? 0,
                                ).reduce((a, b) => a + b, 0);

                                return (
                                  <tr key={`${groupKey}-m-${item.id}`} className="hover:bg-muted/35">
                                    <td className="px-4 py-2 pl-6 sticky left-0 z-10 bg-card">
                                      <button
                                        type="button"
                                        onClick={() => openCoaGroupDetail(item.id, item.label)}
                                        className="inline-flex items-center gap-1 text-brand-primary font-medium hover:underline cursor-pointer"
                                      >
                                        <span>{item.label}</span>
                                        <Info className="size-3 text-muted-foreground" />
                                      </button>
                                    </td>
                                    {MONTH_LABELS.map((_, idx) => (
                                      <td
                                        key={idx}
                                        className="px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap"
                                      >
                                        {formatIdr(vals[idx + 1] ?? 0)}
                                      </td>
                                    ))}
                                    <td className="px-4 py-2 text-right font-mono tabular-nums font-bold whitespace-nowrap">
                                      {formatIdr(rowTotal)}
                                    </td>
                                  </tr>
                                );
                              })}
                              <tr className="bg-muted/25 font-semibold">
                                <td className="px-4 py-2 pl-5 sticky left-0 z-10 bg-muted/25 text-muted-foreground">
                                  {t('Subtotal')} {group.label}
                                </td>
                                {MONTH_LABELS.map((_, idx) => (
                                  <td
                                    key={idx}
                                    className="px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap"
                                  >
                                    {formatIdr(subMap[idx + 1] ?? 0)}
                                  </td>
                                ))}
                                <td className="px-4 py-2 text-right font-mono tabular-nums font-bold text-brand-primary whitespace-nowrap">
                                  {formatIdr(subTotal)}
                                </td>
                              </tr>

                              {groupKey === 'Direct Cost' &&
                                monthlySummaryRow(
                                  'gross_profit',
                                  'bg-blue-500/10',
                                  'text-blue-700 dark:text-blue-300',
                                )}
                              {groupKey === 'Indirect Cost' &&
                                monthlySummaryRow(
                                  'operating_profit',
                                  'bg-sky-500/10',
                                  'text-sky-700 dark:text-sky-300',
                                )}
                            </Fragment>
                          );
                        })}

                        {monthlySummaryRow(
                          'net_profit',
                          'bg-emerald-500/12 border-t-2 border-emerald-500/30',
                          'text-emerald-700 dark:text-emerald-300',
                        )}
                        {monthlySummaryRow(
                          'ebitda',
                          'bg-brand-primary/8 border-t border-brand-primary/25',
                          'text-brand-primary',
                        )}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}
            </Card>
          </>
        )}
      </div>

      <DrilldownModal config={drilldown} onClose={() => setDrilldown(null)} />
    </AppLayout>
  );
}
