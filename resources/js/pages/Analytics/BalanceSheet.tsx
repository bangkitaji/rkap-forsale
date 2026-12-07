import { Fragment, useState } from 'react';
import { router } from '@inertiajs/react';
import { CheckCircle2, ChevronDown, ChevronRight, Minus, XCircle } from 'lucide-react';
import type { PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { useTrans } from '@/lib/i18n';
import { Card } from '@/components/ui/card';

interface BsCoa {
  id: number;
  code: string;
  name: string;
  opening: number;
  budget: number;
  realization: number;
  projection: number;
}

interface BsCoaGroup {
  id: number | string;
  code: string;
  name: string;
  opening: number;
  budget: number;
  realization: number;
  projection: number;
  coas: BsCoa[];
}

interface BsReportGroup {
  id: number;
  code: string;
  name: string;
  type: 'aset' | 'liabilitas_ekuitas';
  opening: number;
  budget: number;
  realization: number;
  projection: number;
  groups: BsCoaGroup[];
}

interface BsTotalsBucket {
  opening: number;
  budget: number;
  realization: number;
  projection: number;
}

interface BalanceSheetProps {
  periodId: number | null;
  availablePeriods: PeriodItem[];
  bsData: BsReportGroup[];
  totals: {
    aset: BsTotalsBucket;
    liabilitas_ekuitas: BsTotalsBucket;
  };
}

const numFmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const pctFmt = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function fmtPct(real: number, budget: number): string {
  if (budget === 0) return '-';
  return `${pctFmt.format((real / budget) * 100)}%`;
}

export default function BalanceSheet({
  periodId,
  availablePeriods,
  bsData,
  totals,
}: BalanceSheetProps) {
  const { t } = useTrans();
  const [expanded, setExpanded] = useState<Record<string, boolean>>({});

  const activePeriod = availablePeriods.find((p) => p.id === periodId) ?? null;

  const toggle = (key: string) => {
    setExpanded((prev) => ({ ...prev, [key]: !prev[key] }));
  };

  const balOpening = totals.aset.opening - totals.liabilitas_ekuitas.opening;
  const balBudget = totals.aset.budget - totals.liabilitas_ekuitas.budget;
  const balReal = totals.aset.realization - totals.liabilitas_ekuitas.realization;
  const balProj = totals.aset.projection - totals.liabilitas_ekuitas.projection;
  const isBalanced =
    Math.abs(balOpening) < 0.01 &&
    Math.abs(balBudget) < 0.01 &&
    Math.abs(balReal) < 0.01 &&
    Math.abs(balProj) < 0.01;

  return (
    <AppLayout
      title={t('Laporan Neraca (Balance Sheet)')}
      breadcrumb={[{ label: t('Analytics') }, { label: t('Laporan Neraca') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laporan Neraca (Balance Sheet)')}
            </h1>
            {activePeriod && (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Periode:')} <strong className="text-foreground">{activePeriod.title}</strong>
              </p>
            )}
          </div>

          <PeriodSelector
            periods={availablePeriods}
            activePeriod={activePeriod}
            label={t('Tahun / Periode RKAP')}
            onChange={(nextId) =>
              router.get('/analytics/balance-sheet', { period_id: nextId }, { preserveScroll: true })
            }
          />
        </div>

        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm border-collapse">
              <thead className="sticky top-0 z-10 bg-muted/90 backdrop-blur-xs border-b border-border text-xs uppercase text-muted-foreground">
                <tr>
                  <th className="px-4 py-3 text-left font-semibold">{t('Akun')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('Saldo Awal')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('Anggaran (RKAP)')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('Realisasi YTD')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi Akhir')}</th>
                  <th className="px-4 py-3 text-center font-semibold">{t('Pencapaian (%)')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {bsData.map((rg) => {
                  const rgKey = `rg_${rg.code}`;
                  const rgOpen = Boolean(expanded[rgKey]);

                  return (
                    <Fragment key={rgKey}>
                      <tr
                        onClick={() => toggle(rgKey)}
                        className="bg-muted/60 font-bold cursor-pointer hover:bg-muted transition-colors"
                      >
                        <td className="px-4 py-2.5">
                          <span className="inline-flex items-center gap-2">
                            {rgOpen ? (
                              <ChevronDown className="size-4" />
                            ) : (
                              <ChevronRight className="size-4" />
                            )}
                            <span>{t(rg.name)}</span>
                          </span>
                        </td>
                        <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                          {numFmt.format(rg.opening)}
                        </td>
                        <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                          {numFmt.format(rg.budget)}
                        </td>
                        <td className="px-4 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                          {numFmt.format(rg.realization)}
                        </td>
                        <td className="px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap">
                          {numFmt.format(rg.projection)}
                        </td>
                        <td className="px-4 py-2.5 text-center font-mono">
                          {fmtPct(rg.realization, rg.budget)}
                        </td>
                      </tr>

                      {rgOpen &&
                        rg.groups.map((cg) => {
                          const cgKey = `cg_${rg.code}_${cg.code}_${cg.id}`;
                          const cgOpen = Boolean(expanded[cgKey]);

                          return (
                            <Fragment key={cgKey}>
                              <tr
                                onClick={() => toggle(cgKey)}
                                className="bg-muted/25 font-semibold cursor-pointer hover:bg-muted/40 transition-colors"
                              >
                                <td className="px-4 py-2 pl-8">
                                  <span className="inline-flex items-center gap-2">
                                    {cg.coas.length > 0 ? (
                                      cgOpen ? (
                                        <ChevronDown className="size-3.5" />
                                      ) : (
                                        <ChevronRight className="size-3.5" />
                                      )
                                    ) : (
                                      <Minus className="size-3.5 text-muted-foreground" />
                                    )}
                                    <span>{t(cg.name)}</span>
                                  </span>
                                </td>
                                <td className="px-4 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                                  {numFmt.format(cg.opening)}
                                </td>
                                <td className="px-4 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                                  {numFmt.format(cg.budget)}
                                </td>
                                <td className="px-4 py-2 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                  {numFmt.format(cg.realization)}
                                </td>
                                <td className="px-4 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                                  {numFmt.format(cg.projection)}
                                </td>
                                <td className="px-4 py-2 text-center font-mono">
                                  {fmtPct(cg.realization, cg.budget)}
                                </td>
                              </tr>

                              {cgOpen &&
                                cg.coas.map((coa) => (
                                  <tr key={coa.id} className="hover:bg-muted/20 text-xs">
                                    <td className="px-4 py-2 pl-14 text-muted-foreground">
                                      <span className="font-mono">{coa.code}</span> - {coa.name}
                                    </td>
                                    <td className="px-4 py-2 text-right font-mono tabular-nums text-muted-foreground whitespace-nowrap">
                                      {numFmt.format(coa.opening)}
                                    </td>
                                    <td className="px-4 py-2 text-right font-mono tabular-nums text-muted-foreground whitespace-nowrap">
                                      {numFmt.format(coa.budget)}
                                    </td>
                                    <td className="px-4 py-2 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                      {numFmt.format(coa.realization)}
                                    </td>
                                    <td className="px-4 py-2 text-right font-mono tabular-nums text-muted-foreground whitespace-nowrap">
                                      {numFmt.format(coa.projection)}
                                    </td>
                                    <td className="px-4 py-2 text-center font-mono text-muted-foreground">
                                      {fmtPct(coa.realization, coa.budget)}
                                    </td>
                                  </tr>
                                ))}
                            </Fragment>
                          );
                        })}
                    </Fragment>
                  );
                })}
              </tbody>
              <tfoot className="border-t-2 border-border bg-muted/50 font-bold">
                <tr>
                  <td className="px-4 py-2.5 text-right">{t('TOTAL ASET')}</td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                    {numFmt.format(totals.aset.opening)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                    {numFmt.format(totals.aset.budget)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                    {numFmt.format(totals.aset.realization)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                    {numFmt.format(totals.aset.projection)}
                  </td>
                  <td />
                </tr>
                <tr>
                  <td className="px-4 py-2.5 text-right">{t('TOTAL LIABILITAS & EKUITAS')}</td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                    {numFmt.format(totals.liabilitas_ekuitas.opening)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                    {numFmt.format(totals.liabilitas_ekuitas.budget)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400">
                    {numFmt.format(totals.liabilitas_ekuitas.realization)}
                  </td>
                  <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                    {numFmt.format(totals.liabilitas_ekuitas.projection)}
                  </td>
                  <td />
                </tr>
                <tr
                  className={
                    isBalanced
                      ? 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-300'
                      : 'bg-red-500/15 text-red-800 dark:text-red-300'
                  }
                >
                  <td className="px-4 py-3 text-right">{t('CHECK BALANCE (Selisih)')}</td>
                  <td className="px-4 py-3 text-right font-mono tabular-nums">
                    {numFmt.format(balOpening)}
                  </td>
                  <td className="px-4 py-3 text-right font-mono tabular-nums">
                    {numFmt.format(balBudget)}
                  </td>
                  <td className="px-4 py-3 text-right font-mono tabular-nums">
                    {numFmt.format(balReal)}
                  </td>
                  <td className="px-4 py-3 text-right font-mono tabular-nums">
                    {numFmt.format(balProj)}
                  </td>
                  <td className="px-4 py-3 text-center">
                    {isBalanced ? (
                      <CheckCircle2 className="mx-auto size-5 text-emerald-600" />
                    ) : (
                      <XCircle className="mx-auto size-5 text-red-600" />
                    )}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </Card>
      </div>
    </AppLayout>
  );
}
