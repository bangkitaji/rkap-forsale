import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Download, Edit3, History, Lock, Upload } from 'lucide-react';
import type { OrgOption } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { OrgFilterBar, type DynamicFilterLevel } from '@/components/rkap/OrgFilterBar';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface BudgetItemProj {
  id: number;
  account_code: string;
  description: string;
  total_price: number;
  total_realization: number;
  projection: number;
  input_mode: 'monthly' | 'yearly';
  mode_locked: boolean;
  monthly_plans: Record<number, number>;
  monthly_realizations: Record<number, number>;
  has_realization_months: Record<number, boolean>;
  monthly_projections: Record<number, number>;
  monthly_cash_outs: Record<number, number>;
}

interface ProjectionsProps {
  activeTab: 'input' | 'summary';
  activePeriod: { id: number; title: string; year: number } | null;
  prevPeriod: { id: number; title: string; year: number } | null;
  filters: {
    directorateId: number | null;
    departmentId: number | null;
    bureauId: number | null;
    unitFilters?: Record<number, number>;
    filterStatus: string[];
  };
  dynamicFilterLevels?: DynamicFilterLevel[];
  directorateOptions: OrgOption[];
  departmentOptions: OrgOption[];
  bureauOptions: OrgOption[];
  submissions: Array<{
    id: number;
    bureau_code: string;
    bureau_name: string;
    work_plans: Array<{
      id: number;
      program_code: string;
      program_name: string;
      budget_items: BudgetItemProj[];
    }>;
  }>;
  summaryData: {
    stats: Record<string, number>;
    rows: Array<{
      directorate: string;
      department: string;
      bureau_code: string;
      bureau_name: string;
      total_items: number;
      filled_items: number;
      unfilled_items: number;
      percentage: number;
      status: string;
    }>;
  };
  filteredTotals: {
    total_budget: number;
    total_realization: number;
    total_projection: number;
    variance: number;
    realization_percentage: number;
    projection_percentage: number;
  };
  isProjectionClosed: boolean;
  allowExceedBudget: boolean;
  closedMonths: Record<number, boolean>;
  currentMonth: number;
  canEdit: boolean;
  canUploadBulk: boolean;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

export default function Projections({
  activeTab,
  activePeriod,
  filters,
  dynamicFilterLevels = [],
  directorateOptions,
  departmentOptions,
  bureauOptions,
  submissions,
  summaryData,
  filteredTotals,
  isProjectionClosed,
  allowExceedBudget,
  closedMonths,
  currentMonth,
  canEdit,
  canUploadBulk,
}: ProjectionsProps) {
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();

  const [editingItem, setEditingItem] = useState<BudgetItemProj | null>(null);
  const [inputMode, setInputMode] = useState<'monthly' | 'yearly'>('monthly');
  const [yearlyVal, setYearlyVal] = useState<number>(0);
  const [monthlyVals, setMonthlyVals] = useState<Record<number, number>>({});
  const [cashOutVals, setCashOutVals] = useState<Record<number, number>>({});
  const [notes, setNotes] = useState('');
  const [saving, setSaving] = useState(false);

  const visitWith = (overrides: Record<string, unknown>) => {
    router.get(
      '/rkap/projections',
      {
        activeTab,
        directorateId: filters.directorateId ?? '',
        departmentId: filters.departmentId ?? '',
        bureauId: filters.bureauId ?? '',
        filterStatus: filters.filterStatus.join(','),
        ...overrides,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  const openEditModal = (bi: BudgetItemProj) => {
    setEditingItem(bi);
    setInputMode(bi.input_mode);
    const mVals: Record<number, number> = {};
    const cVals: Record<number, number> = {};
    for (let m = 1; m <= 12; m++) {
      if (bi.has_realization_months[m]) {
        mVals[m] = bi.monthly_realizations[m] ?? 0;
      } else if (closedMonths[m]) {
        mVals[m] = 0;
      } else {
        mVals[m] = bi.monthly_projections[m] ?? 0;
      }
      cVals[m] = bi.monthly_cash_outs[m] ?? 0;
    }
    setMonthlyVals(mVals);
    setCashOutVals(cVals);
    setYearlyVal(bi.projection || Object.values(mVals).reduce((a, b) => a + b, 0));
    setNotes('');
  };

  const monthlyTotal = Object.values(monthlyVals).reduce((a, b) => a + Number(b || 0), 0);

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingItem) return;
    setSaving(true);
    router.post(
      `/rkap/projections/${editingItem.id}/save`,
      {
        input_mode: inputMode,
        yearly_projection: yearlyVal,
        monthly_projections: monthlyVals,
        monthly_cash_outs: cashOutVals,
        notes,
      },
      {
        preserveScroll: true,
        onSuccess: () => setEditingItem(null),
        onFinish: () => setSaving(false),
      },
    );
  };

  return (
    <AppLayout
      title={t('Proyeksi RKAP')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Proyeksi') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Proyeksi RKAP')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {activePeriod ? `${t('Periode Aktif:')} ${activePeriod.title}` : t('Belum ada periode Finalized tahun ini.')}
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {canUploadBulk && (
              <Button asChild size="sm" variant="outline">
                <Link href="/rkap/projections/upload">
                  <Upload className="size-4" />
                  {t('Upload Excel Proyeksi')}
                </Link>
              </Button>
            )}
            <Button asChild size="sm" variant="outline">
              <a
                href={`/rkap/projections/export?directorateId=${filters.directorateId ?? ''}&departmentId=${filters.departmentId ?? ''}&bureauId=${filters.bureauId ?? ''}`}
              >
                <Download className="size-4" />
                {t('Ekspor Excel')}
              </a>
            </Button>
          </div>
        </div>

        {isProjectionClosed && (
          <Alert variant="warning">
            <Lock className="size-4" />
            <AlertDescription>{t('Penginputan dan perubahan proyeksi saat ini sedang ditutup.')}</AlertDescription>
          </Alert>
        )}

        {/* Totals KPI */}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Total Anggaran')}</div>
              <div className="mt-1 text-lg font-bold font-mono">{formatCompactIdr(filteredTotals.total_budget)}</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Realisasi')}</div>
              <div className="mt-1 text-lg font-bold font-mono text-emerald-600 dark:text-emerald-400">
                {formatCompactIdr(filteredTotals.total_realization)} ({filteredTotals.realization_percentage}%)
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Total Proyeksi')}</div>
              <div className="mt-1 text-lg font-bold font-mono text-brand-primary">
                {formatCompactIdr(filteredTotals.total_projection)} ({filteredTotals.projection_percentage}%)
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Selisih (Budget − Proyeksi)')}</div>
              <div className="mt-1 text-lg font-bold font-mono">{formatCompactIdr(filteredTotals.variance)}</div>
            </CardContent>
          </Card>
        </div>

        {/* Filters */}
        <Card>
          <CardContent className="p-4 flex flex-wrap items-center gap-3">
            {dynamicFilterLevels.length > 0 ? (
              <OrgFilterBar
                levels={dynamicFilterLevels}
                values={filters.unitFilters ?? {}}
                onChange={(nextUnitFilters) =>
                  visitWith({
                    directorateId: '',
                    departmentId: '',
                    bureauId: '',
                    unitFilters: nextUnitFilters,
                  })
                }
              />
            ) : (
              <>
                <select
                  value={filters.directorateId ?? ''}
                  onChange={(e) => visitWith({ directorateId: e.target.value, departmentId: '', bureauId: '' })}
                  className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
                >
                  <option value="">{t('Semua :unit', { unit: lvl1 })}</option>
                  {directorateOptions.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name}
                    </option>
                  ))}
                </select>
                <select
                  value={filters.departmentId ?? ''}
                  onChange={(e) => visitWith({ departmentId: e.target.value, bureauId: '' })}
                  className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
                >
                  <option value="">{t('Semua :unit', { unit: lvl2 })}</option>
                  {departmentOptions.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name}
                    </option>
                  ))}
                </select>
                <select
                  value={filters.bureauId ?? ''}
                  onChange={(e) => visitWith({ bureauId: e.target.value })}
                  className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
                >
                  <option value="">{t('Semua :unit', { unit: lvl3 })}</option>
                  {bureauOptions.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </>
            )}
          </CardContent>
        </Card>

        <Tabs value={activeTab} onValueChange={(v) => visitWith({ activeTab: v })}>
          <TabsList>
            <TabsTrigger value="input">{t('Input & Daftar Proyeksi')}</TabsTrigger>
            <TabsTrigger value="summary">{t('Ringkasan Progres per :unit', { unit: lvl3 })}</TabsTrigger>
          </TabsList>

          <TabsContent value="input" className="space-y-4">
            {submissions.length === 0 ? (
              <Card>
                <CardContent className="py-12 text-center text-sm text-muted-foreground">
                  {t('Pilih :unit atau filter organisasi untuk menampilkan item proyeksi.', { unit: lvl3.toLowerCase() })}
                </CardContent>
              </Card>
            ) : (
              submissions.map((sub) => (
                <Card key={sub.id}>
                  <CardHeader className="bg-muted/40 border-b border-border py-3">
                    <CardTitle className="text-base">
                      {sub.bureau_code} — {sub.bureau_name}
                    </CardTitle>
                  </CardHeader>
                  <CardContent className="p-0 divide-y divide-border">
                    {sub.work_plans.map((wp) => (
                      <div key={wp.id}>
                        <div className="bg-muted/20 px-4 py-2 text-xs font-semibold">
                          {wp.program_code} — {wp.program_name}
                        </div>
                        <div className="overflow-x-auto">
                          <table className="w-full text-xs">
                            <thead>
                              <tr className="border-b border-border text-muted-foreground">
                                <th className="px-4 py-2 text-left">{t('COA / Uraian')}</th>
                                <th className="px-4 py-2 text-right">{t('Anggaran')}</th>
                                <th className="px-4 py-2 text-right">{t('Realisasi')}</th>
                                <th className="px-4 py-2 text-right">{t('Proyeksi')}</th>
                                <th className="px-4 py-2 text-right">{t('Aksi')}</th>
                              </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                              {wp.budget_items.map((bi) => (
                                <tr key={bi.id} className="hover:bg-muted/25">
                                  <td className="px-4 py-2.5">
                                    <span className="font-mono font-semibold mr-2">{bi.account_code}</span>
                                    <span>{bi.description}</span>
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-mono">{formatIdr(bi.total_price)}</td>
                                  <td className="px-4 py-2.5 text-right font-mono text-emerald-600">
                                    {formatIdr(bi.total_realization)}
                                  </td>
                                  <td className="px-4 py-2.5 text-right font-mono font-semibold text-brand-primary">
                                    {formatIdr(bi.projection)}
                                  </td>
                                  <td className="px-4 py-2.5 text-right">
                                    <div className="inline-flex items-center gap-1">
                                      {canEdit && (
                                        <Button size="sm" variant="outline" onClick={() => openEditModal(bi)}>
                                          <Edit3 className="size-3.5" />
                                        </Button>
                                      )}
                                      <Button asChild size="sm" variant="ghost">
                                        <Link href={`/rkap/projections/${bi.id}/history`}>
                                          <History className="size-3.5" />
                                        </Link>
                                      </Button>
                                    </div>
                                  </td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                        </div>
                      </div>
                    ))}
                  </CardContent>
                </Card>
              ))
            )}
          </TabsContent>

          <TabsContent value="summary">
            <Card>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <thead>
                      <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                        <th className="px-4 py-3 text-left font-semibold">{`${lvl3} / ${lvl2}`}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Item')}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Terisi')}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Progres')}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Status')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {summaryData.rows.map((r) => (
                        <tr key={r.bureau_code}>
                          <td className="px-4 py-3">
                            <div className="font-medium">
                              {r.bureau_code} — {r.bureau_name}
                            </div>
                            <div className="text-xs text-muted-foreground">
                              {r.department} • {r.directorate}
                            </div>
                          </td>
                          <td className="px-4 py-3 text-center font-mono">{r.total_items}</td>
                          <td className="px-4 py-3 text-center font-mono">{r.filled_items}</td>
                          <td className="px-4 py-3 text-center font-mono">{r.percentage}%</td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant={r.status === 'Selesai' ? 'success' : 'warning'}>{r.status}</Badge>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>

      {/* Edit Modal */}
      <Dialog open={Boolean(editingItem)} onOpenChange={(o) => !o && setEditingItem(null)}>
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
          {editingItem && (
            <form onSubmit={handleSave} className="space-y-4">
              <DialogHeader>
                <DialogTitle>
                  {editingItem.account_code} — {editingItem.description}
                </DialogTitle>
                <div className="text-xs text-muted-foreground">
                  {t('Budget Disetujui:')} <strong>{formatIdr(editingItem.total_price)}</strong>
                </div>
              </DialogHeader>

              <div className="flex items-center gap-3">
                <Label>{t('Mode Input:')}</Label>
                <Button
                  type="button"
                  size="sm"
                  variant={inputMode === 'monthly' ? 'default' : 'outline'}
                  disabled={editingItem.mode_locked}
                  onClick={() => setInputMode('monthly')}
                >
                  {t('Bulanan')}
                </Button>
                <Button
                  type="button"
                  size="sm"
                  variant={inputMode === 'yearly' ? 'default' : 'outline'}
                  disabled={editingItem.mode_locked}
                  onClick={() => setInputMode('yearly')}
                >
                  {t('Tahunan')}
                </Button>
              </div>

              {inputMode === 'yearly' ? (
                <div className="space-y-1.5">
                  <Label>{t('Proyeksi Tahunan (Rp)')}</Label>
                  <Input
                    type="number"
                    value={yearlyVal}
                    onChange={(e) => setYearlyVal(Number(e.target.value))}
                  />
                </div>
              ) : (
                <div className="space-y-2">
                  <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    {MONTHS.map((label, idx) => {
                      const m = idx + 1;
                      const locked = editingItem.has_realization_months[m] || closedMonths[m];
                      const coLocked = m < currentMonth || closedMonths[m];
                      return (
                        <div key={m} className="rounded-lg border border-border p-2.5 space-y-1.5 text-xs">
                          <div className="flex items-center justify-between font-semibold">
                            <span>{label}</span>
                            {locked && <Lock className="size-3 text-amber-500" />}
                          </div>
                          <div>
                            <div className="text-[10px] text-muted-foreground">{t('Proyeksi')}</div>
                            <Input
                              type="number"
                              disabled={locked}
                              value={monthlyVals[m] ?? 0}
                              onChange={(e) =>
                                setMonthlyVals((prev) => ({ ...prev, [m]: Number(e.target.value) }))
                              }
                              className="h-8 text-xs font-mono"
                            />
                          </div>
                          <div>
                            <div className="text-[10px] text-muted-foreground">{t('Cash Out')}</div>
                            <Input
                              type="number"
                              disabled={coLocked}
                              value={cashOutVals[m] ?? 0}
                              onChange={(e) =>
                                setCashOutVals((prev) => ({ ...prev, [m]: Number(e.target.value) }))
                              }
                              className="h-8 text-xs font-mono"
                            />
                          </div>
                        </div>
                      );
                    })}
                  </div>
                  <div className="text-xs font-mono">
                    {t('Total Proyeksi Bulanan:')} <strong>{formatIdr(monthlyTotal)}</strong>
                    {!allowExceedBudget && monthlyTotal > editingItem.total_price && (
                      <span className="ml-2 text-destructive font-sans">
                        ({t('Melebihi anggaran disetujui!')})
                      </span>
                    )}
                  </div>
                </div>
              )}

              <div className="space-y-1.5">
                <Label>{t('Catatan Audit (Opsional)')}</Label>
                <Input value={notes} onChange={(e) => setNotes(e.target.value)} />
              </div>

              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setEditingItem(null)}>
                  {t('Batal')}
                </Button>
                <Button
                  type="submit"
                  disabled={
                    saving ||
                    (!allowExceedBudget &&
                      (inputMode === 'yearly'
                        ? yearlyVal > editingItem.total_price
                        : monthlyTotal > editingItem.total_price))
                  }
                >
                  {saving ? t('Menyimpan...') : t('Simpan Proyeksi')}
                </Button>
              </DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
