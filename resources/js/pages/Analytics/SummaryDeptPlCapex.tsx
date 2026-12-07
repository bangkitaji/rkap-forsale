import { Fragment, useState } from 'react';
import { router } from '@inertiajs/react';
import { Building2, Calculator, Calendar, CheckCircle2, FileText, LineChart, Wallet } from 'lucide-react';
import type { DepartmentItem, DirectorateItem, PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { DrilldownModal, type DrilldownConfig } from '@/components/rkap/DrilldownModal';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Select } from '@/components/ui/select';

interface ReportGroupItem {
  id: number;
  code: string;
  name: string;
}

interface CellMetric {
  budget: number;
  realization: number;
  projection: number;
}

interface SummaryDeptPlCapexProps {
  budgetPeriod: PeriodItem | null;
  realizationPeriod: PeriodItem | null;
  projectionPeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  directorates: DirectorateItem[];
  selectedDirectorateId: number | null;
  departments: DepartmentItem[];
  plReportGroups: ReportGroupItem[];
  matrix: Record<number, Record<number, CellMetric>>;
  deptTotals: Record<number, CellMetric>;
  capexMatrix: Record<number, CellMetric>;
}

const numFmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const fmtCell = (val: number) => (val !== 0 ? numFmt.format(val) : '-');

export default function SummaryDeptPlCapex({
  budgetPeriod,
  realizationPeriod,
  projectionPeriod,
  finalizedPeriods,
  directorates,
  selectedDirectorateId,
  departments,
  plReportGroups,
  matrix,
  deptTotals,
  capexMatrix,
}: SummaryDeptPlCapexProps) {
  const { t } = useTrans();
  const { lvl1, lvl2 } = useOrgLabels();
  const [drilldown, setDrilldown] = useState<DrilldownConfig | null>(null);

  const navigateWith = (overrides: Record<string, string | number | null | undefined>) => {
    const params: Record<string, string | number> = {};
    const nextB = overrides.budget_period_id !== undefined ? overrides.budget_period_id : budgetPeriod?.id;
    const nextR =
      overrides.realization_period_id !== undefined
        ? overrides.realization_period_id
        : realizationPeriod?.id;
    const nextP =
      overrides.projection_period_id !== undefined
        ? overrides.projection_period_id
        : projectionPeriod?.id;
    const nextDir =
      overrides.directorate_id !== undefined ? overrides.directorate_id : selectedDirectorateId;

    if (nextB) params.budget_period_id = nextB;
    if (nextR) params.realization_period_id = nextR;
    if (nextP) params.projection_period_id = nextP;
    if (nextDir) params.directorate_id = nextDir;

    router.get('/analytics/summary-dept/pl-capex', params, { preserveScroll: true });
  };

  const openCellDetail = (
    dept: DepartmentItem,
    reportGroupId: number | 'capex',
    periodId: number | undefined,
    groupLabel: string,
  ) => {
    if (!periodId) return;
    setDrilldown({
      title: groupLabel,
      subtitle: `${dept.code} - ${dept.name}`,
      fetchUrl: `/analytics/summary-dept/detail?period_id=${periodId}&department_id=${dept.id}&report_group_id=${reportGroupId}`,
    });
  };

  return (
    <AppLayout
      title={t('Laporan Laba Rugi & Capex per :unit', { unit: lvl2 })}
      breadcrumb={[
        { label: t('Analytics') },
        { label: t('Summary :unit', { unit: lvl2 }) },
        { label: t('Laba Rugi & Capex') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laba Rugi & Capex per :unit', { unit: lvl2 })}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t(
                'Menampilkan Laporan Laba Rugi dan Belanja Modal (Capex) per :unit dengan Perbandingan Lintas Periode.',
                { unit: lvl2 },
              )}
            </p>
          </div>

          <div className="inline-flex items-center gap-2 rounded-xl border border-border bg-card px-3 py-1.5 shadow-xs">
            <Building2 className="size-4 text-brand-primary" />
            <span className="text-xs font-semibold text-muted-foreground">{`${lvl1}:`}</span>
            <Select
              value={selectedDirectorateId ? String(selectedDirectorateId) : ''}
              onChange={(e) =>
                navigateWith({
                  directorate_id: e.target.value ? Number(e.target.value) : null,
                })
              }
              className="border-0 bg-transparent shadow-none font-semibold text-brand-primary h-8 pl-1 pr-7"
            >
              <option value="">-- {t('Semua :unit', { unit: lvl2 })} --</option>
              {directorates.map((dir) => (
                <option key={dir.id} value={String(dir.id)}>
                  {dir.code} - {dir.name}
                </option>
              ))}
            </Select>
          </div>
        </div>

        {budgetPeriod && (
          <Card className="overflow-hidden">
            <CardHeader className="border-b border-border">
              <CardTitle>{t('Matriks Laba Rugi & Capex per :unit', { unit: lvl2 })}</CardTitle>
              <CardDescription>
                {t(
                  'Perbandingan alokasi anggaran (B), realisasi (R), dan proyeksi (P) operasional serta belanja modal',
                )}
              </CardDescription>
            </CardHeader>

            {/* 3-Period Comparison Filter Bar */}
            <CardContent className="border-b border-border bg-muted/40 py-4">
              <div className="grid gap-3 md:grid-cols-3">
                <div className="flex items-center gap-3 rounded-lg border border-border bg-card px-3 py-2">
                  <span className="rounded-md bg-brand-primary/10 p-2 text-brand-primary">
                    <Calendar className="size-4" />
                  </span>
                  <div className="min-w-0 flex-1">
                    <div className="text-[11px] font-semibold uppercase text-muted-foreground">
                      {t('Periode Anggaran (B)')}
                    </div>
                    <Select
                      value={String(budgetPeriod.id)}
                      onChange={(e) => navigateWith({ budget_period_id: Number(e.target.value) })}
                      className="border-0 bg-transparent shadow-none font-semibold text-brand-primary h-7 pl-0 pr-6 w-full"
                    >
                      {finalizedPeriods.map((p) => (
                        <option key={p.id} value={String(p.id)}>
                          {p.title} ({p.year})
                        </option>
                      ))}
                    </Select>
                  </div>
                </div>

                <div className="flex items-center gap-3 rounded-lg border border-border bg-card px-3 py-2">
                  <span className="rounded-md bg-emerald-500/12 p-2 text-emerald-600 dark:text-emerald-400">
                    <CheckCircle2 className="size-4" />
                  </span>
                  <div className="min-w-0 flex-1">
                    <div className="text-[11px] font-semibold uppercase text-muted-foreground">
                      {t('Periode Realisasi (R)')}
                    </div>
                    <Select
                      value={realizationPeriod ? String(realizationPeriod.id) : ''}
                      onChange={(e) =>
                        navigateWith({ realization_period_id: Number(e.target.value) })
                      }
                      className="border-0 bg-transparent shadow-none font-semibold text-emerald-600 dark:text-emerald-400 h-7 pl-0 pr-6 w-full"
                    >
                      {finalizedPeriods.map((p) => (
                        <option key={p.id} value={String(p.id)}>
                          {p.title} ({p.year})
                        </option>
                      ))}
                    </Select>
                  </div>
                </div>

                <div className="flex items-center gap-3 rounded-lg border border-border bg-card px-3 py-2">
                  <span className="rounded-md bg-sky-500/12 p-2 text-sky-600 dark:text-sky-400">
                    <LineChart className="size-4" />
                  </span>
                  <div className="min-w-0 flex-1">
                    <div className="text-[11px] font-semibold uppercase text-muted-foreground">
                      {t('Periode Proyeksi (P)')}
                    </div>
                    <Select
                      value={projectionPeriod ? String(projectionPeriod.id) : ''}
                      onChange={(e) =>
                        navigateWith({ projection_period_id: Number(e.target.value) })
                      }
                      className="border-0 bg-transparent shadow-none font-semibold text-sky-600 dark:text-sky-400 h-7 pl-0 pr-6 w-full"
                    >
                      {finalizedPeriods.map((p) => (
                        <option key={p.id} value={String(p.id)}>
                          {p.title} ({p.year})
                        </option>
                      ))}
                    </Select>
                  </div>
                </div>
              </div>
            </CardContent>

            <div className="max-h-[680px] overflow-auto">
              <table className="w-full text-xs border-collapse">
                <thead className="sticky top-0 z-20 bg-muted">
                  <tr>
                    <th
                      rowSpan={2}
                      className="sticky left-0 z-30 border-b border-r-2 border-border bg-muted px-4 py-3 text-left font-bold min-w-60"
                    >
                      {t('GOLONGAN REPORT GROUP')}
                    </th>
                    {departments.map((dept) => (
                      <th
                        key={dept.id}
                        colSpan={3}
                        style={{ backgroundColor: 'var(--brand-primary)' }}
                        className="border-b border-r border-white/20 px-3 py-2 text-center font-bold text-white"
                      >
                        <div>{dept.code}</div>
                        <div className="text-[11px] font-normal opacity-85 truncate max-w-44 mx-auto">
                          {dept.name}
                        </div>
                      </th>
                    ))}
                  </tr>
                  <tr className="border-b border-border bg-muted/90 font-bold">
                    {departments.map((dept) => (
                      <Fragment key={`subhdr-${dept.id}`}>
                        <th className="px-2 py-2 text-right text-brand-primary min-w-24 whitespace-nowrap border-l border-border">
                          {t('B')} ({budgetPeriod.year})
                        </th>
                        <th className="px-2 py-2 text-right text-emerald-600 dark:text-emerald-400 min-w-24 whitespace-nowrap">
                          {t('R')} ({realizationPeriod?.year ?? '-'})
                        </th>
                        <th className="px-2 py-2 text-right text-sky-600 dark:text-sky-400 min-w-24 whitespace-nowrap">
                          {t('P')} ({projectionPeriod?.year ?? '-'})
                        </th>
                      </Fragment>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {/* P&L Section */}
                  <tr className="bg-brand-primary/10 font-bold uppercase text-brand-primary">
                    <td colSpan={departments.length * 3 + 1} className="px-4 py-2">
                      <span className="inline-flex items-center gap-1.5">
                        <FileText className="size-3.5" />
                        <span>{t('LABA RUGI (OPERASIONAL)')}</span>
                      </span>
                    </td>
                  </tr>

                  {plReportGroups.map((group) => (
                    <tr key={group.id} className="hover:bg-muted/35">
                      <td className="sticky left-0 z-10 border-r-2 border-border bg-card px-4 py-2.5 font-semibold">
                        {group.code} - {group.name}
                      </td>
                      {departments.map((dept) => {
                        const cell = matrix[group.id]?.[dept.id] ?? {
                          budget: 0,
                          realization: 0,
                          projection: 0,
                        };
                        return (
                          <Fragment key={`${group.id}-${dept.id}`}>
                            <td className="border-l border-border px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                              {cell.budget !== 0 ? (
                                <button
                                  type="button"
                                  onClick={() =>
                                    openCellDetail(
                                      dept,
                                      group.id,
                                      budgetPeriod.id,
                                      `${group.code} - ${group.name} (Budget)`,
                                    )
                                  }
                                  className="text-brand-primary hover:underline cursor-pointer"
                                >
                                  {fmtCell(cell.budget)}
                                </button>
                              ) : (
                                '-'
                              )}
                            </td>
                            <td className="px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap text-emerald-600 dark:text-emerald-400">
                              {cell.realization !== 0 ? (
                                <button
                                  type="button"
                                  onClick={() =>
                                    openCellDetail(
                                      dept,
                                      group.id,
                                      realizationPeriod?.id,
                                      `${group.code} - ${group.name} (Realisasi)`,
                                    )
                                  }
                                  className="hover:underline cursor-pointer"
                                >
                                  {fmtCell(cell.realization)}
                                </button>
                              ) : (
                                '-'
                              )}
                            </td>
                            <td className="px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap text-sky-600 dark:text-sky-400">
                              {cell.projection !== 0 ? (
                                <button
                                  type="button"
                                  onClick={() =>
                                    openCellDetail(
                                      dept,
                                      group.id,
                                      projectionPeriod?.id,
                                      `${group.code} - ${group.name} (Proyeksi)`,
                                    )
                                  }
                                  className="hover:underline cursor-pointer"
                                >
                                  {fmtCell(cell.projection)}
                                </button>
                              ) : (
                                '-'
                              )}
                            </td>
                          </Fragment>
                        );
                      })}
                    </tr>
                  ))}

                  <tr className="bg-muted/70 font-bold">
                    <td className="sticky left-0 z-10 border-r-2 border-border bg-muted px-4 py-2.5 uppercase">
                      <span className="inline-flex items-center gap-1.5">
                        <Calculator className="size-3.5" />
                        <span>{t('TOTAL LABA RUGI')}</span>
                      </span>
                    </td>
                    {departments.map((dept) => {
                      const dTot = deptTotals[dept.id] ?? {
                        budget: 0,
                        realization: 0,
                        projection: 0,
                      };
                      return (
                        <Fragment key={`pltot-${dept.id}`}>
                          <td className="border-l border-border px-2 py-2.5 text-right font-mono tabular-nums text-brand-primary whitespace-nowrap">
                            {numFmt.format(dTot.budget)}
                          </td>
                          <td className="px-2 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                            {numFmt.format(dTot.realization)}
                          </td>
                          <td className="px-2 py-2.5 text-right font-mono tabular-nums text-sky-600 dark:text-sky-400 whitespace-nowrap">
                            {numFmt.format(dTot.projection)}
                          </td>
                        </Fragment>
                      );
                    })}
                  </tr>

                  {/* Capex Section */}
                  <tr className="bg-sky-500/12 font-bold uppercase text-sky-700 dark:text-sky-300">
                    <td colSpan={departments.length * 3 + 1} className="px-4 py-2">
                      <span className="inline-flex items-center gap-1.5">
                        <Wallet className="size-3.5" />
                        <span>{t('BELANJA MODAL (CAPEX)')}</span>
                      </span>
                    </td>
                  </tr>

                  <tr className="hover:bg-muted/35">
                    <td className="sticky left-0 z-10 border-r-2 border-border bg-card px-4 py-2.5 font-semibold">
                      {t('Total Belanja Modal (Capex)')}
                    </td>
                    {departments.map((dept) => {
                      const cell = capexMatrix[dept.id] ?? {
                        budget: 0,
                        realization: 0,
                        projection: 0,
                      };
                      return (
                        <Fragment key={`capex-${dept.id}`}>
                          <td className="border-l border-border px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                            {cell.budget !== 0 ? (
                              <button
                                type="button"
                                onClick={() =>
                                  openCellDetail(
                                    dept,
                                    'capex',
                                    budgetPeriod.id,
                                    t('Total Belanja Modal (Capex) - Anggaran'),
                                  )
                                }
                                className="text-brand-primary hover:underline cursor-pointer"
                              >
                                {fmtCell(cell.budget)}
                              </button>
                            ) : (
                              '-'
                            )}
                          </td>
                          <td className="px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap text-emerald-600 dark:text-emerald-400">
                            {cell.realization !== 0 ? (
                              <button
                                type="button"
                                onClick={() =>
                                  openCellDetail(
                                    dept,
                                    'capex',
                                    realizationPeriod?.id,
                                    t('Total Belanja Modal (Capex) - Realisasi'),
                                  )
                                }
                                className="hover:underline cursor-pointer"
                              >
                                {fmtCell(cell.realization)}
                              </button>
                            ) : (
                              '-'
                            )}
                          </td>
                          <td className="px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap text-sky-600 dark:text-sky-400">
                            {cell.projection !== 0 ? (
                              <button
                                type="button"
                                onClick={() =>
                                  openCellDetail(
                                    dept,
                                    'capex',
                                    projectionPeriod?.id,
                                    t('Total Belanja Modal (Capex) - Proyeksi'),
                                  )
                                }
                                className="hover:underline cursor-pointer"
                              >
                                {fmtCell(cell.projection)}
                              </button>
                            ) : (
                              '-'
                            )}
                          </td>
                        </Fragment>
                      );
                    })}
                  </tr>

                  <tr className="bg-muted/70 font-bold">
                    <td className="sticky left-0 z-10 border-r-2 border-border bg-muted px-4 py-2.5 uppercase">
                      {t('TOTAL KONSOLIDASI CAPEX')}
                    </td>
                    {departments.map((dept) => {
                      const cell = capexMatrix[dept.id] ?? {
                        budget: 0,
                        realization: 0,
                        projection: 0,
                      };
                      return (
                        <Fragment key={`capex-tot-${dept.id}`}>
                          <td className="border-l border-border px-2 py-2.5 text-right font-mono tabular-nums text-brand-primary whitespace-nowrap">
                            {numFmt.format(cell.budget)}
                          </td>
                          <td className="px-2 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                            {numFmt.format(cell.realization)}
                          </td>
                          <td className="px-2 py-2.5 text-right font-mono tabular-nums text-sky-600 dark:text-sky-400 whitespace-nowrap">
                            {numFmt.format(cell.projection)}
                          </td>
                        </Fragment>
                      );
                    })}
                  </tr>

                  {/* Grand Total Consolidation */}
                  <tr
                    style={{ backgroundColor: 'var(--brand-primary)' }}
                    className="font-bold text-white"
                  >
                    <td
                      style={{ backgroundColor: 'var(--brand-primary)' }}
                      className="sticky left-0 z-10 border-r-2 border-white/25 px-4 py-3 uppercase"
                    >
                      {t('TOTAL KONSOLIDASI (LABA RUGI + CAPEX)')}
                    </td>
                    {departments.map((dept) => {
                      const dTot = deptTotals[dept.id] ?? {
                        budget: 0,
                        realization: 0,
                        projection: 0,
                      };
                      const cTot = capexMatrix[dept.id] ?? {
                        budget: 0,
                        realization: 0,
                        projection: 0,
                      };
                      return (
                        <Fragment key={`grand-${dept.id}`}>
                          <td className="border-l border-white/20 px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap">
                            {numFmt.format(dTot.budget + cTot.budget)}
                          </td>
                          <td className="px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap">
                            {numFmt.format(dTot.realization + cTot.realization)}
                          </td>
                          <td className="px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap">
                            {numFmt.format(dTot.projection + cTot.projection)}
                          </td>
                        </Fragment>
                      );
                    })}
                  </tr>
                </tbody>
              </table>
            </div>
          </Card>
        )}
      </div>

      <DrilldownModal config={drilldown} onClose={() => setDrilldown(null)} />
    </AppLayout>
  );
}
