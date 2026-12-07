import { Fragment, useState } from 'react';
import { router } from '@inertiajs/react';
import { Building2, FileSpreadsheet, Table2, Wallet } from 'lucide-react';
import type { DepartmentItem, DirectorateItem, PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import {
  Card,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Select } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface CashflowGroupItem {
  id: number;
  code: string;
  name: string;
}

interface MetricCell {
  budget: number;
  realization: number;
  projection: number;
}

interface DeptCfTotal {
  net_budget: number;
  net_realization: number;
  net_projection: number;
}

interface ReportSection {
  id: number;
  label: string;
  rows: {
    code: string;
    name: string;
    is_inflow: boolean;
    budget: number;
    realization: number;
    projection: number;
  }[];
  subtotal: MetricCell;
}

interface SummaryDeptCashflowProps {
  activePeriod: PeriodItem | null;
  finalizedPeriods: PeriodItem[];
  directorates: DirectorateItem[];
  selectedDirectorateId: number | null;
  activeTab: 'matrix' | 'report';
  departments: DepartmentItem[];
  inflowGroups: CashflowGroupItem[];
  outflowGroups: CashflowGroupItem[];
  matrix: Record<number, Record<number, MetricCell>>;
  deptTotals: Record<number, DeptCfTotal>;
  groupTotals: Record<number, MetricCell>;
  reportData: ReportSection[];
  grandTotal: MetricCell;
}

const numFmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const fmtCell = (val: number) => (val !== 0 ? numFmt.format(val) : '-');

export default function SummaryDeptCashflow({
  activePeriod,
  finalizedPeriods,
  directorates,
  selectedDirectorateId,
  activeTab,
  departments,
  inflowGroups,
  outflowGroups,
  matrix,
  deptTotals,
  groupTotals,
  reportData,
  grandTotal,
}: SummaryDeptCashflowProps) {
  const { t } = useTrans();
  const { lvl1, lvl2 } = useOrgLabels();
  const [tab, setTab] = useState<'matrix' | 'report'>(activeTab);

  const navigateWith = (overrides: Record<string, string | number | null | undefined>) => {
    const params: Record<string, string | number> = {};
    const nextPeriod = overrides.period_id !== undefined ? overrides.period_id : activePeriod?.id;
    const nextDir =
      overrides.directorate_id !== undefined ? overrides.directorate_id : selectedDirectorateId;
    const nextTab = overrides.active_tab !== undefined ? overrides.active_tab : tab;

    if (nextPeriod) params.period_id = nextPeriod;
    if (nextDir) params.directorate_id = nextDir;
    if (nextTab) params.active_tab = nextTab;

    router.get('/analytics/summary-dept/cashflow', params, { preserveScroll: true });
  };

  let grandNetB = 0;
  let grandNetR = 0;
  let grandNetP = 0;
  departments.forEach((d) => {
    const dt = deptTotals[d.id];
    if (dt) {
      grandNetB += dt.net_budget;
      grandNetR += dt.net_realization;
      grandNetP += dt.net_projection;
    }
  });

  return (
    <AppLayout
      title={t('Laporan Cash Flow per :unit', { unit: lvl2 })}
      breadcrumb={[
        { label: t('Analytics') },
        { label: t('Summary :unit', { unit: lvl2 }) },
        { label: t('Cash Flow') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Cash Flow per :unit', { unit: lvl2 })}
            </h1>
            {activePeriod && (
              <p className="text-sm text-muted-foreground mt-0.5">
                {t('Periode:')} <strong className="text-foreground">{activePeriod.title}</strong>
              </p>
            )}
          </div>

          <div className="flex flex-wrap items-center gap-3">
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

            <PeriodSelector
              periods={finalizedPeriods}
              activePeriod={activePeriod}
              label={t('Periode:')}
              onChange={(nextPeriod) => navigateWith({ period_id: nextPeriod })}
            />
          </div>
        </div>

        {activePeriod && (
          <Tabs
            value={tab}
            onValueChange={(next) => {
              const valid = next === 'report' ? 'report' : 'matrix';
              setTab(valid);
            }}
          >
            <TabsList>
              <TabsTrigger value="matrix">
                <Table2 className="size-4" />
                <span>{t('Matriks per :unit', { unit: lvl2 })}</span>
              </TabsTrigger>
              <TabsTrigger value="report">
                <FileSpreadsheet className="size-4" />
                <span>{t('Laporan Arus Kas')}</span>
              </TabsTrigger>
            </TabsList>

            {/* Tab 1: Matrix per Departemen */}
            <TabsContent value="matrix">
              <Card className="overflow-hidden">
                <CardHeader className="border-b border-border">
                  <CardTitle>{t('Matriks Cash Flow per :unit (Side-by-Side)', { unit: lvl2 })}</CardTitle>
                  <CardDescription>
                    {t('Rincian Arus Masuk (CASH IN) dan Arus Keluar (CASH OUT) per :unit', { unit: lvl2 })}
                  </CardDescription>
                </CardHeader>
                <div className="max-h-[650px] overflow-auto">
                  <table className="w-full text-xs border-collapse">
                    <thead className="sticky top-0 z-20 bg-muted">
                      <tr>
                        <th
                          rowSpan={2}
                          className="sticky left-0 z-30 border-b border-r-2 border-border bg-muted px-4 py-3 text-left font-bold min-w-60"
                        >
                          {t('CASHFLOW GROUP')}
                        </th>
                        <th
                          rowSpan={2}
                          className="border-b border-border bg-muted px-3 py-3 text-center font-bold min-w-16"
                        >
                          {t('Tipe')}
                        </th>
                        {departments.map((dept) => (
                          <th
                            key={dept.id}
                            colSpan={3}
                            style={{ backgroundColor: 'var(--brand-primary)' }}
                            className="border-b border-l border-white/20 px-3 py-2 text-center font-bold text-white"
                          >
                            <div>{dept.code}</div>
                            <div className="text-[11px] font-normal opacity-85 truncate max-w-40 mx-auto">
                              {dept.name}
                            </div>
                          </th>
                        ))}
                        <th
                          colSpan={3}
                          className="border-b border-l border-border bg-brand-primary/15 px-3 py-2 text-center font-bold text-brand-primary"
                        >
                          {t('TOTAL KONSOLIDASI')}
                        </th>
                      </tr>
                      <tr className="border-b border-border bg-muted/90 font-bold">
                        {departments.map((dept) => (
                          <Fragment key={`cf-sub-${dept.id}`}>
                            <th className="border-l border-border px-2 py-2 text-right text-brand-primary min-w-24">
                              {t('B')}
                            </th>
                            <th className="px-2 py-2 text-right text-emerald-600 dark:text-emerald-400 min-w-24">
                              {t('R')}
                            </th>
                            <th className="px-2 py-2 text-right text-sky-600 dark:text-sky-400 min-w-24">
                              {t('P')}
                            </th>
                          </Fragment>
                        ))}
                        <th className="border-l border-border px-2 py-2 text-right text-brand-primary min-w-28">
                          {t('B')}
                        </th>
                        <th className="px-2 py-2 text-right text-emerald-600 dark:text-emerald-400 min-w-28">
                          {t('R')}
                        </th>
                        <th className="px-2 py-2 text-right text-sky-600 dark:text-sky-400 min-w-28">
                          {t('P')}
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      <tr className="bg-emerald-500/12 font-bold uppercase text-emerald-700 dark:text-emerald-300">
                        <td colSpan={departments.length * 3 + 5} className="px-4 py-2">
                          {t('ARUS KAS MASUK (CASH IN)')}
                        </td>
                      </tr>
                      {inflowGroups.map((g) => {
                        const gTot = groupTotals[g.id] ?? { budget: 0, realization: 0, projection: 0 };
                        return (
                          <tr key={g.id} className="hover:bg-muted/35">
                            <td className="sticky left-0 z-10 border-r-2 border-border bg-card px-4 py-2 font-semibold">
                              {g.code} - {g.name}
                            </td>
                            <td className="px-3 py-2 text-center">
                              <Badge variant="success">IN</Badge>
                            </td>
                            {departments.map((dept) => {
                              const cell = matrix[g.id]?.[dept.id] ?? {
                                budget: 0,
                                realization: 0,
                                projection: 0,
                              };
                              return (
                                <Fragment key={`${g.id}-${dept.id}`}>
                                  <td className="border-l border-border px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                                    {fmtCell(cell.budget)}
                                  </td>
                                  <td className="px-2 py-2 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                    {fmtCell(cell.realization)}
                                  </td>
                                  <td className="px-2 py-2 text-right font-mono tabular-nums text-sky-600 dark:text-sky-400 whitespace-nowrap">
                                    {fmtCell(cell.projection)}
                                  </td>
                                </Fragment>
                              );
                            })}
                            <td className="border-l border-border bg-muted/40 px-2 py-2 text-right font-mono tabular-nums font-bold text-brand-primary whitespace-nowrap">
                              {fmtCell(gTot.budget)}
                            </td>
                            <td className="bg-muted/40 px-2 py-2 text-right font-mono tabular-nums font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                              {fmtCell(gTot.realization)}
                            </td>
                            <td className="bg-muted/40 px-2 py-2 text-right font-mono tabular-nums font-bold text-sky-600 dark:text-sky-400 whitespace-nowrap">
                              {fmtCell(gTot.projection)}
                            </td>
                          </tr>
                        );
                      })}

                      <tr className="bg-red-500/12 font-bold uppercase text-red-700 dark:text-red-300">
                        <td colSpan={departments.length * 3 + 5} className="px-4 py-2">
                          {t('ARUS KAS KELUAR (CASH OUT)')}
                        </td>
                      </tr>
                      {outflowGroups.map((g) => {
                        const gTot = groupTotals[g.id] ?? { budget: 0, realization: 0, projection: 0 };
                        return (
                          <tr key={g.id} className="hover:bg-muted/35">
                            <td className="sticky left-0 z-10 border-r-2 border-border bg-card px-4 py-2 font-semibold">
                              {g.code} - {g.name}
                            </td>
                            <td className="px-3 py-2 text-center">
                              <Badge variant="destructive">OUT</Badge>
                            </td>
                            {departments.map((dept) => {
                              const cell = matrix[g.id]?.[dept.id] ?? {
                                budget: 0,
                                realization: 0,
                                projection: 0,
                              };
                              return (
                                <Fragment key={`${g.id}-${dept.id}`}>
                                  <td className="border-l border-border px-2 py-2 text-right font-mono tabular-nums whitespace-nowrap">
                                    {fmtCell(cell.budget)}
                                  </td>
                                  <td className="px-2 py-2 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                    {fmtCell(cell.realization)}
                                  </td>
                                  <td className="px-2 py-2 text-right font-mono tabular-nums text-sky-600 dark:text-sky-400 whitespace-nowrap">
                                    {fmtCell(cell.projection)}
                                  </td>
                                </Fragment>
                              );
                            })}
                            <td className="border-l border-border bg-muted/40 px-2 py-2 text-right font-mono tabular-nums font-bold text-brand-primary whitespace-nowrap">
                              {fmtCell(gTot.budget)}
                            </td>
                            <td className="bg-muted/40 px-2 py-2 text-right font-mono tabular-nums font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                              {fmtCell(gTot.realization)}
                            </td>
                            <td className="bg-muted/40 px-2 py-2 text-right font-mono tabular-nums font-bold text-sky-600 dark:text-sky-400 whitespace-nowrap">
                              {fmtCell(gTot.projection)}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                    <tfoot className="border-t-2 border-border bg-muted/70 font-bold">
                      <tr>
                        <td
                          colSpan={2}
                          className="sticky left-0 z-10 border-r-2 border-border bg-muted px-4 py-3 uppercase"
                        >
                          {t('NET CASH FLOW')}
                        </td>
                        {departments.map((dept) => {
                          const dTot = deptTotals[dept.id] ?? {
                            net_budget: 0,
                            net_realization: 0,
                            net_projection: 0,
                          };
                          return (
                            <Fragment key={`net-${dept.id}`}>
                              <td
                                className={`border-l border-border px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap ${
                                  dTot.net_budget >= 0
                                    ? 'text-brand-primary'
                                    : 'text-red-600 dark:text-red-400'
                                }`}
                              >
                                {numFmt.format(dTot.net_budget)}
                              </td>
                              <td
                                className={`px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap ${
                                  dTot.net_realization >= 0
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : 'text-red-600 dark:text-red-400'
                                }`}
                              >
                                {numFmt.format(dTot.net_realization)}
                              </td>
                              <td
                                className={`px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap ${
                                  dTot.net_projection >= 0
                                    ? 'text-sky-600 dark:text-sky-400'
                                    : 'text-red-600 dark:text-red-400'
                                }`}
                              >
                                {numFmt.format(dTot.net_projection)}
                              </td>
                            </Fragment>
                          );
                        })}
                        <td
                          className={`border-l border-border px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap ${
                            grandNetB >= 0 ? 'text-brand-primary' : 'text-red-600 dark:text-red-400'
                          }`}
                        >
                          {numFmt.format(grandNetB)}
                        </td>
                        <td
                          className={`px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap ${
                            grandNetR >= 0
                              ? 'text-emerald-600 dark:text-emerald-400'
                              : 'text-red-600 dark:text-red-400'
                          }`}
                        >
                          {numFmt.format(grandNetR)}
                        </td>
                        <td
                          className={`px-2 py-3 text-right font-mono tabular-nums whitespace-nowrap ${
                            grandNetP >= 0
                              ? 'text-sky-600 dark:text-sky-400'
                              : 'text-red-600 dark:text-red-400'
                          }`}
                        >
                          {numFmt.format(grandNetP)}
                        </td>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </Card>
            </TabsContent>

            {/* Tab 2: Laporan Arus Kas */}
            <TabsContent value="report">
              <Card className="overflow-hidden">
                <CardHeader className="border-b border-border">
                  <CardTitle>
                    {t('Laporan Arus Kas')} — {activePeriod.title}
                  </CardTitle>
                  <CardDescription>
                    {t('Berdasarkan inputan anggaran RKAP yang dipetakan ke Cashflow Group')}
                  </CardDescription>
                </CardHeader>
                <div className="overflow-x-auto">
                  <table className="w-full text-sm border-collapse">
                    <thead>
                      <tr className="bg-slate-900 text-white dark:bg-slate-800 text-xs uppercase">
                        <th className="px-4 py-3 text-left font-bold min-w-80">{t('KETERANGAN')}</th>
                        <th className="px-4 py-3 text-right font-bold text-blue-300">
                          {t('Anggaran (B)')}
                        </th>
                        <th className="px-4 py-3 text-right font-bold text-emerald-300">
                          {t('Realisasi (R)')}
                        </th>
                        <th className="px-4 py-3 text-right font-bold text-cyan-300">
                          {t('Proyeksi (P)')}
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {reportData.map((section) => (
                        <Fragment key={section.id}>
                          <tr
                            style={{ backgroundColor: 'var(--brand-dark)' }}
                            className="text-white font-bold uppercase text-xs"
                          >
                            <td colSpan={4} className="px-4 py-2.5">
                              <span className="inline-flex items-center gap-2">
                                <Wallet className="size-4" />
                                <span>{section.label}</span>
                              </span>
                            </td>
                          </tr>

                          {section.rows.length === 0 ? (
                            <tr>
                              <td colSpan={4} className="px-4 py-3 text-center text-xs text-muted-foreground">
                                {t('Tidak ada data untuk kategori ini.')}
                              </td>
                            </tr>
                          ) : (
                            section.rows.map((r) => (
                              <tr key={r.code} className="hover:bg-muted/35">
                                <td className="px-4 py-2.5 pl-8">
                                  <Badge
                                    variant={r.is_inflow ? 'success' : 'destructive'}
                                    className="mr-2"
                                  >
                                    {r.is_inflow ? 'IN' : 'OUT'}
                                  </Badge>
                                  <span className="font-mono text-xs text-muted-foreground mr-1.5">
                                    {r.code}
                                  </span>
                                  <span>{r.name}</span>
                                </td>
                                <td className="px-4 py-2.5 text-right font-mono tabular-nums text-brand-primary font-semibold whitespace-nowrap">
                                  {r.budget !== 0 ? formatIdr(r.budget) : '-'}
                                </td>
                                <td className="px-4 py-2.5 text-right font-mono tabular-nums text-emerald-600 dark:text-emerald-400 font-semibold whitespace-nowrap">
                                  {r.realization !== 0 ? formatIdr(r.realization) : '-'}
                                </td>
                                <td className="px-4 py-2.5 text-right font-mono tabular-nums text-sky-600 dark:text-sky-400 font-semibold whitespace-nowrap">
                                  {r.projection !== 0 ? formatIdr(r.projection) : '-'}
                                </td>
                              </tr>
                            ))
                          )}

                          <tr className="bg-muted/40 font-bold border-t border-border">
                            <td className="px-4 py-2.5 pl-6 text-xs uppercase">
                              {t('Netto')} {section.label}
                            </td>
                            <td
                              className={`px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap ${
                                section.subtotal.budget >= 0
                                  ? 'text-brand-primary'
                                  : 'text-red-600 dark:text-red-400'
                              }`}
                            >
                              {formatIdr(section.subtotal.budget)}
                            </td>
                            <td
                              className={`px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap ${
                                section.subtotal.realization >= 0
                                  ? 'text-emerald-600 dark:text-emerald-400'
                                  : 'text-red-600 dark:text-red-400'
                              }`}
                            >
                              {formatIdr(section.subtotal.realization)}
                            </td>
                            <td
                              className={`px-4 py-2.5 text-right font-mono tabular-nums whitespace-nowrap ${
                                section.subtotal.projection >= 0
                                  ? 'text-sky-600 dark:text-sky-400'
                                  : 'text-red-600 dark:text-red-400'
                              }`}
                            >
                              {formatIdr(section.subtotal.projection)}
                            </td>
                          </tr>
                        </Fragment>
                      ))}

                      <tr className="bg-slate-900 text-white dark:bg-slate-800 font-bold border-t-2 border-border">
                        <td className="px-4 py-3 uppercase">
                          {t('KENAIKAN / (PENURUNAN) NETTO KAS')}
                        </td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums text-blue-300 whitespace-nowrap">
                          {formatIdr(grandTotal.budget)}
                        </td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums text-emerald-300 whitespace-nowrap">
                          {formatIdr(grandTotal.realization)}
                        </td>
                        <td className="px-4 py-3 text-right font-mono tabular-nums text-cyan-300 whitespace-nowrap">
                          {formatIdr(grandTotal.projection)}
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </Card>
            </TabsContent>
          </Tabs>
        )}
      </div>
    </AppLayout>
  );
}
