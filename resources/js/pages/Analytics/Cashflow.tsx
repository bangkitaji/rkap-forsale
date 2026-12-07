import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Calendar, Info, List, Lock, TrendingDown, TrendingUp, Wallet } from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import type { PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { DrilldownModal, type DrilldownConfig } from '@/components/rkap/DrilldownModal';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';

interface CfGroupRow {
  id: number;
  code: string;
  name: string;
  color: string;
  budget: number;
  realization: number;
  projection: number;
}

interface CfMonthlyRow {
  id: number;
  code: string;
  name: string;
  budget: Record<number, number>;
  realization: Record<number, number>;
  projection: Record<number, number>;
}

interface CfSideMonthly {
  items: CfMonthlyRow[];
  budget_subtotal: Record<number, number>;
  realization_subtotal: Record<number, number>;
  projection_subtotal: Record<number, number>;
}

interface CashflowProps {
  activePeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  restricted?: boolean;
  restrictedTitle?: string;
  restrictedMessage?: string;
  inflowGroups: CfGroupRow[];
  outflowGroups: CfGroupRow[];
  cfSummary: {
    inflow: { budget: number; realization: number; projection: number };
    outflow: { budget: number; realization: number; projection: number };
    net: { budget: number; realization: number; projection: number };
  };
  cfGroupsMonthly: {
    inflow: CfSideMonthly;
    outflow: CfSideMonthly;
  };
  cfSummaryMonthly: {
    net: {
      budget: Record<number, number>;
      realization: Record<number, number>;
      projection: Record<number, number>;
    };
  };
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

export default function Cashflow({
  activePeriod,
  finalizedPeriods,
  restricted = false,
  restrictedTitle,
  restrictedMessage,
  inflowGroups,
  outflowGroups,
  cfSummary,
  cfGroupsMonthly,
  cfSummaryMonthly,
}: CashflowProps) {
  const { auth } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const isRestricted = restricted || (auth.user?.flags.is_kepala_departemen ?? false);
  const [viewMode, setViewMode] = useState<'cumulative' | 'monthly'>('cumulative');
  const [monthlyType, setMonthlyType] = useState<'budget' | 'realization' | 'projection'>('budget');
  const [drilldown, setDrilldown] = useState<DrilldownConfig | null>(null);

  const handlePeriodChange = (periodId: number) => {
    router.get('/analytics/cashflow', { period_id: periodId }, { preserveScroll: true });
  };

  const openDetail = (id: number, label: string) => {
    if (!activePeriod) return;
    setDrilldown({
      title: label,
      subtitle: activePeriod.title,
      fetchUrl: `/analytics/cashflow-group-detail?cashflow_group_id=${id}&period_id=${activePeriod.id}`,
    });
  };

  return (
    <AppLayout
      title={t('Laporan - Cash Flow')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Cash Flow') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">{t('Cash Flow')}</h1>
            {activePeriod && isRestricted && (
          <Card>
            <CardContent className="py-16 text-center space-y-2">
              <Lock className="mx-auto size-10 text-amber-500" />
              <h3 className="text-lg font-semibold">{restrictedTitle || t('Akses Dibatasi')}</h3>
              <p className="text-sm text-muted-foreground">
                {restrictedMessage ||
                  t('Kepala Departemen tidak memiliki hak akses untuk melihat Laporan Cash Flow.')}
              </p>
            </CardContent>
          </Card>
        )}

        {activePeriod && !isRestricted && (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Periode:')} <strong className="text-foreground">{activePeriod.title}</strong>
              </p>
            )}
          </div>
          <PeriodSelector
            periods={finalizedPeriods}
            activePeriod={activePeriod}
            onChange={handlePeriodChange}
          />
        </div>

        {activePeriod && isRestricted && (
          <Card>
            <CardContent className="py-16 text-center space-y-2">
              <Lock className="mx-auto size-10 text-amber-500" />
              <h3 className="text-lg font-semibold">{restrictedTitle || t('Akses Dibatasi')}</h3>
              <p className="text-sm text-muted-foreground">
                {restrictedMessage ||
                  t('Kepala Departemen tidak memiliki hak akses untuk melihat Laporan Cash Flow.')}
              </p>
            </CardContent>
          </Card>
        )}

        {activePeriod && !isRestricted && (
          <>
            <div className="grid gap-4 md:grid-cols-3">
              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">{t('Total Cash Inflow')}</span>
                    <TrendingUp className="size-4 text-emerald-500" />
                  </div>
                  <div className="text-xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                    {formatIdr(cfSummary.inflow.budget)}
                  </div>
                  <div className="text-xs text-muted-foreground mt-1">
                    Real: {formatIdr(cfSummary.inflow.realization)} • Proj:{' '}
                    {formatIdr(cfSummary.inflow.projection)}
                  </div>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">{t('Total Cash Outflow')}</span>
                    <TrendingDown className="size-4 text-red-500" />
                  </div>
                  <div className="text-xl font-bold tabular-nums text-red-600 dark:text-red-400">
                    {formatIdr(cfSummary.outflow.budget)}
                  </div>
                  <div className="text-xs text-muted-foreground mt-1">
                    Real: {formatIdr(cfSummary.outflow.realization)} • Proj:{' '}
                    {formatIdr(cfSummary.outflow.projection)}
                  </div>
                </CardContent>
              </Card>

              <Card>
                <CardContent className="p-5">
                  <div className="flex items-center justify-between mb-2">
                    <span className="text-xs font-semibold text-muted-foreground">{t('Net Cash Flow')}</span>
                    <Wallet className="size-4 text-brand-primary" />
                  </div>
                  <div className="text-xl font-bold tabular-nums text-brand-primary">
                    {formatIdr(cfSummary.net.budget)}
                  </div>
                  <div className="text-xs text-muted-foreground mt-1">
                    Real: {formatIdr(cfSummary.net.realization)} • Proj:{' '}
                    {formatIdr(cfSummary.net.projection)}
                  </div>
                </CardContent>
              </Card>
            </div>

            <Card>
              <CardHeader className="flex-row flex-wrap items-center justify-between gap-4 space-y-0 border-b border-border">
                <div>
                  <CardTitle>{t('Rincian Arus Kas')}</CardTitle>
                  <CardDescription>{t('Berdasarkan pemetaan Cashflow Group')}</CardDescription>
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
                        <th className="px-4 py-3 text-left font-semibold">{t('Golongan Cash Flow')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Anggaran')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Realisasi YTD')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      <tr className="bg-emerald-500/10 font-bold text-xs uppercase text-emerald-700 dark:text-emerald-300">
                        <td colSpan={4} className="px-4 py-2.5">
                          {t('ARUS KAS MASUK (CASH IN)')}
                        </td>
                      </tr>
                      {inflowGroups.map((g) => (
                        <tr key={g.id} className="hover:bg-muted/35">
                          <td className="px-4 py-2.5 pl-7">
                            <button
                              type="button"
                              onClick={() => openDetail(g.id, `${g.code} - ${g.name}`)}
                              className="inline-flex items-center gap-1.5 font-medium text-brand-primary hover:underline cursor-pointer"
                            >
                              <span>
                                {g.code} - {g.name}
                              </span>
                              <Info className="size-3.5 text-muted-foreground" />
                            </button>
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatIdr(g.budget)}</td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatIdr(g.realization)}</td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatIdr(g.projection)}</td>
                        </tr>
                      ))}

                      <tr className="bg-red-500/10 font-bold text-xs uppercase text-red-700 dark:text-red-300">
                        <td colSpan={4} className="px-4 py-2.5">
                          {t('ARUS KAS KELUAR (CASH OUT)')}
                        </td>
                      </tr>
                      {outflowGroups.map((g) => (
                        <tr key={g.id} className="hover:bg-muted/35">
                          <td className="px-4 py-2.5 pl-7">
                            <button
                              type="button"
                              onClick={() => openDetail(g.id, `${g.code} - ${g.name}`)}
                              className="inline-flex items-center gap-1.5 font-medium text-brand-primary hover:underline cursor-pointer"
                            >
                              <span>
                                {g.code} - {g.name}
                              </span>
                              <Info className="size-3.5 text-muted-foreground" />
                            </button>
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatIdr(g.budget)}</td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatIdr(g.realization)}</td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatIdr(g.projection)}</td>
                        </tr>
                      ))}

                      <tr className="bg-brand-primary/10 font-bold text-brand-primary border-t-2 border-brand-primary/30">
                        <td className="px-4 py-3">{t('NET CASH FLOW')}</td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums">{formatIdr(cfSummary.net.budget)}</td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums">{formatIdr(cfSummary.net.realization)}</td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums">{formatIdr(cfSummary.net.projection)}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              ) : (
                <div>
                  <div className="flex flex-wrap items-center gap-2 border-b border-border bg-muted/40 px-4 py-3">
                    {(
                      [
                        ['budget', t('Anggaran')],
                        ['realization', t('Realisasi')],
                        ['projection', t('Proyeksi')],
                      ] as const
                    ).map(([type, label]) => (
                      <Button
                        key={type}
                        size="sm"
                        variant={monthlyType === type ? 'default' : 'outline'}
                        onClick={() => setMonthlyType(type)}
                      >
                        {label}
                      </Button>
                    ))}
                  </div>
                  <div className="overflow-x-auto">
                    <table className="w-full text-xs border-collapse">
                      <thead>
                        <tr className="border-b border-border bg-muted/60 text-muted-foreground">
                          <th className="px-4 py-2.5 text-left font-semibold sticky left-0 bg-muted min-w-56">
                            {t('Golongan')}
                          </th>
                          {MONTHS.map((m) => (
                            <th key={m} className="px-3 py-2.5 text-right font-semibold whitespace-nowrap">
                              {m}
                            </th>
                          ))}
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {(['inflow', 'outflow'] as const).map((side) =>
                          cfGroupsMonthly[side].items.map((item) => (
                            <tr key={`${side}-${item.id}`} className="hover:bg-muted/35">
                              <td className="px-4 py-2 sticky left-0 bg-card font-medium">
                                {item.code} - {item.name}
                              </td>
                              {MONTHS.map((_, idx) => (
                                <td
                                  key={idx}
                                  className="px-3 py-2 text-right font-mono tabular-nums whitespace-nowrap"
                                >
                                  {formatIdr(item[monthlyType]?.[idx + 1] ?? 0)}
                                </td>
                              ))}
                            </tr>
                          )),
                        )}
                        <tr className="bg-brand-primary/10 font-bold text-brand-primary">
                          <td className="px-4 py-2.5 sticky left-0 bg-brand-primary/10">{t('NET CASH FLOW')}</td>
                          {MONTHS.map((_, idx) => (
                            <td key={idx} className="px-3 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                              {formatIdr(cfSummaryMonthly.net[monthlyType]?.[idx + 1] ?? 0)}
                            </td>
                          ))}
                        </tr>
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
