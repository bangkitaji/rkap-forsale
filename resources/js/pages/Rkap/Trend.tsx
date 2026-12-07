import { Fragment, useState } from 'react';
import { router } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Download, Save, Search } from 'lucide-react';
import type { OrgOption } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { OrgFilterBar, type DynamicFilterLevel } from '@/components/rkap/OrgFilterBar';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface TrendItem {
  work_plan_id: number;
  code: string;
  name: string;
  program_name: string;
  bureau_id: number;
  bureau_name: string;
  rkap_current: number;
  projection_current: number;
  dev_projection: number;
  rkap_proposed: number;
  dev_proposal: number;
  is_filled: boolean;
  justification_projection: string;
  justification_proposal: string;
  can_edit: boolean;
  item_type: 'matched' | 'new' | 'discontinued';
}

interface TrendProps {
  activeTab: 'trend' | 'summary';
  currentPeriod: { id: number; title: string; year: number } | null;
  proposalPeriod: { id: number; title: string; year: number } | null;
  filters: {
    directorateId: number | null;
    departmentId: number | null;
    bureauId: number | null;
    unitFilters?: Record<number, number>;
    search: string;
    filterStatus: 'all' | 'filled' | 'unfilled';
    filterSummaryStatus: string[];
  };
  dynamicFilterLevels?: DynamicFilterLevel[];
  directorateOptions: OrgOption[];
  departmentOptions: OrgOption[];
  bureauOptions: OrgOption[];
  trendData: {
    items: TrendItem[];
    summary: {
      total_activities: number;
      filled_count: number;
      unfilled_count: number;
      percentage: number;
      total_rkap_current: number;
      total_proj_current: number;
      total_dev_proj: number;
      total_rkap_proposed: number;
      total_dev_prop: number;
    };
  };
  summaryData: {
    stats: {
      total_bureaus: number;
      total_activities: number;
      filled_activities: number;
      unfilled_activities: number;
      percentage: number;
    };
    rows: Array<{
      bureau_id: number;
      directorate: string;
      department: string;
      bureau_code: string;
      bureau_name: string;
      total_activities: number;
      filled_activities: number;
      unfilled_activities: number;
      percentage: number;
      status: string;
    }>;
  };
}

export default function Trend({
  activeTab,
  currentPeriod,
  proposalPeriod,
  filters,
  dynamicFilterLevels = [],
  directorateOptions,
  departmentOptions,
  bureauOptions,
  trendData,
  summaryData,
}: TrendProps) {
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();

  const [search, setSearch] = useState(filters.search);
  const [expanded, setExpanded] = useState<Record<number, boolean>>({});
  const [forms, setForms] = useState<Record<number, { projection: string; proposal: string }>>(() => {
    const map: Record<number, { projection: string; proposal: string }> = {};
    for (const item of trendData.items) {
      map[item.work_plan_id] = {
        projection: item.justification_projection ?? '',
        proposal: item.justification_proposal ?? '',
      };
    }
    return map;
  });
  const [savingId, setSavingId] = useState<number | null>(null);

  const visitWith = (overrides: Record<string, unknown>) => {
    router.get(
      '/rkap/trend',
      {
        activeTab,
        directorateId: filters.directorateId ?? '',
        departmentId: filters.departmentId ?? '',
        bureauId: filters.bureauId ?? '',
        search,
        filterStatus: filters.filterStatus,
        filterSummaryStatus: filters.filterSummaryStatus.join(','),
        ...overrides,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  const toggleExpand = (wpId: number) => {
    setExpanded((prev) => ({ ...prev, [wpId]: !prev[wpId] }));
  };

  const saveJustification = (wpId: number) => {
    if (!currentPeriod || !proposalPeriod) return;
    const f = forms[wpId] ?? { projection: '', proposal: '' };
    setSavingId(wpId);
    router.post(
      '/rkap/trend/justification',
      {
        work_plan_id: wpId,
        current_period_id: currentPeriod.id,
        proposal_period_id: proposalPeriod.id,
        justification_projection: f.projection,
        justification_proposal: f.proposal,
      },
      { preserveScroll: true, onFinish: () => setSavingId(null) },
    );
  };

  const exportUrl = `/rkap/trend/export?activeTab=${activeTab}&directorateId=${filters.directorateId ?? ''}&departmentId=${filters.departmentId ?? ''}&bureauId=${filters.bureauId ?? ''}&search=${encodeURIComponent(search)}&filterStatus=${filters.filterStatus}`;

  return (
    <AppLayout
      title={t('Trend & Justifikasi RKAP')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Trend') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Analisis Trend & Justifikasi Deviasi')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {currentPeriod?.title ?? '-'} → {proposalPeriod?.title ?? '-'}
            </p>
          </div>
          <Button asChild variant="outline" size="sm">
            <a href={exportUrl}>
              <Download className="size-4" />
              {t('Ekspor Excel')}
            </a>
          </Button>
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
                  onChange={(e) =>
                    visitWith({ directorateId: e.target.value, departmentId: '', bureauId: '' })
                  }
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
            <TabsTrigger value="trend">{t('Detail Trend & Justifikasi')}</TabsTrigger>
            <TabsTrigger value="summary">{t('Ringkasan Progres per :unit', { unit: lvl3 })}</TabsTrigger>
          </TabsList>

          <TabsContent value="trend" className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <Card>
                <CardContent className="p-4">
                  <div className="text-xs text-muted-foreground">{t('Total Kegiatan')}</div>
                  <div className="mt-1 text-2xl font-bold">{trendData.summary.total_activities}</div>
                  <div className="text-xs text-muted-foreground">
                    {trendData.summary.filled_count} {t('terisi')} ({trendData.summary.percentage}%)
                  </div>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="p-4">
                  <div className="text-xs text-muted-foreground">{currentPeriod?.title ?? t('RKAP Berjalan')}</div>
                  <div className="mt-1 text-lg font-bold font-mono">
                    {formatCompactIdr(trendData.summary.total_rkap_current)}
                  </div>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="p-4">
                  <div className="text-xs text-muted-foreground">{t('Proyeksi Berjalan')}</div>
                  <div className="mt-1 text-lg font-bold font-mono">
                    {formatCompactIdr(trendData.summary.total_proj_current)}
                  </div>
                </CardContent>
              </Card>
              <Card>
                <CardContent className="p-4">
                  <div className="text-xs text-muted-foreground">{proposalPeriod?.title ?? t('RKAP Usulan')}</div>
                  <div className="mt-1 text-lg font-bold font-mono text-brand-primary">
                    {formatCompactIdr(trendData.summary.total_rkap_proposed)}
                  </div>
                </CardContent>
              </Card>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-2">
                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    visitWith({ search });
                  }}
                  className="flex items-center gap-2"
                >
                  <div className="relative">
                    <Search className="size-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                    <Input
                      value={search}
                      onChange={(e) => setSearch(e.target.value)}
                      placeholder={t('Cari kegiatan / justifikasi...')}
                      className="h-9 pl-8 w-64"
                    />
                  </div>
                  <Button type="submit" size="sm" variant="outline">
                    {t('Cari')}
                  </Button>
                </form>

                <select
                  value={filters.filterStatus}
                  onChange={(e) => visitWith({ filterStatus: e.target.value })}
                  className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
                >
                  <option value="all">{t('Semua Status')}</option>
                  <option value="filled">{t('Sudah Diisi')}</option>
                  <option value="unfilled">{t('Belum Diisi')}</option>
                </select>
              </div>

              <div className="flex items-center gap-2">
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    const all: Record<number, boolean> = {};
                    trendData.items.forEach((i) => {
                      all[i.work_plan_id] = true;
                    });
                    setExpanded(all);
                  }}
                >
                  {t('Expand All')}
                </Button>
                <Button size="sm" variant="outline" onClick={() => setExpanded({})}>
                  {t('Collapse All')}
                </Button>
              </div>
            </div>

            <Card>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-xs">
                    <thead>
                      <tr className="border-b border-border bg-muted/50 text-muted-foreground">
                        <th className="px-3 py-3 text-left font-semibold">{t('Kegiatan / :unit', { unit: lvl3 })}</th>
                        <th className="px-3 py-3 text-right font-semibold">{t('RKAP Berjalan')}</th>
                        <th className="px-3 py-3 text-right font-semibold">{t('Proyeksi')}</th>
                        <th className="px-3 py-3 text-right font-semibold">{t('RKAP Usulan')}</th>
                        <th className="px-3 py-3 text-center font-semibold">{t('Status')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {trendData.items.map((item) => {
                        const isOpen = Boolean(expanded[item.work_plan_id]);
                        const f = forms[item.work_plan_id] ?? {
                          projection: item.justification_projection,
                          proposal: item.justification_proposal,
                        };
                        return (
                          <Fragment key={item.work_plan_id}>
                            <tr
                              className="hover:bg-muted/30 cursor-pointer"
                              onClick={() => toggleExpand(item.work_plan_id)}
                            >
                              <td className="px-3 py-2.5">
                                <div className="flex items-start gap-2">
                                  {isOpen ? (
                                    <ChevronDown className="size-4 shrink-0 mt-0.5" />
                                  ) : (
                                    <ChevronRight className="size-4 shrink-0 mt-0.5" />
                                  )}
                                  <div>
                                    <div className="font-semibold text-foreground">
                                      {item.code} — {item.name}
                                    </div>
                                    <div className="text-muted-foreground">
                                      {item.bureau_name}
                                      {item.item_type !== 'matched' && (
                                        <Badge variant="outline" className="ml-2">
                                          {item.item_type === 'new' ? t('Baru') : t('Dihentikan')}
                                        </Badge>
                                      )}
                                    </div>
                                  </div>
                                </div>
                              </td>
                              <td className="px-3 py-2.5 text-right font-mono">{formatIdr(item.rkap_current)}</td>
                              <td className="px-3 py-2.5 text-right font-mono">
                                {formatIdr(item.projection_current)}
                              </td>
                              <td className="px-3 py-2.5 text-right font-mono font-semibold">
                                {formatIdr(item.rkap_proposed)}
                              </td>
                              <td className="px-3 py-2.5 text-center">
                                <Badge variant={item.is_filled ? 'success' : 'warning'}>
                                  {item.is_filled ? t('Terisi') : t('Belum')}
                                </Badge>
                              </td>
                            </tr>
                            {isOpen && (
                              <tr className="bg-muted/20">
                                <td colSpan={5} className="px-6 py-4 space-y-3">
                                  <div className="grid gap-4 md:grid-cols-2">
                                    <div>
                                      <div className="font-semibold mb-1">
                                        {t('Justifikasi Deviasi RKAP vs Proyeksi')} (
                                        {formatIdr(item.dev_projection)})
                                      </div>
                                      <textarea
                                        rows={3}
                                        disabled={!item.can_edit}
                                        value={f.projection}
                                        onChange={(e) =>
                                          setForms((prev) => ({
                                            ...prev,
                                            [item.work_plan_id]: { ...f, projection: e.target.value },
                                          }))
                                        }
                                        className="w-full rounded-lg border border-border bg-card p-2.5 text-xs"
                                      />
                                    </div>
                                    <div>
                                      <div className="font-semibold mb-1">
                                        {t('Justifikasi Deviasi Proyeksi vs Usulan')} (
                                        {formatIdr(item.dev_proposal)})
                                      </div>
                                      <textarea
                                        rows={3}
                                        disabled={!item.can_edit}
                                        value={f.proposal}
                                        onChange={(e) =>
                                          setForms((prev) => ({
                                            ...prev,
                                            [item.work_plan_id]: { ...f, proposal: e.target.value },
                                          }))
                                        }
                                        className="w-full rounded-lg border border-border bg-card p-2.5 text-xs"
                                      />
                                    </div>
                                  </div>
                                  {item.can_edit && (
                                    <div className="flex justify-end">
                                      <Button
                                        size="sm"
                                        disabled={savingId === item.work_plan_id}
                                        onClick={() => saveJustification(item.work_plan_id)}
                                      >
                                        <Save className="size-3.5" />
                                        {t('Simpan Justifikasi')}
                                      </Button>
                                    </div>
                                  )}
                                </td>
                              </tr>
                            )}
                          </Fragment>
                        );
                      })}
                      {trendData.items.length === 0 && (
                        <tr>
                          <td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">
                            {t('Tidak ada data trend untuk filter ini.')}
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="summary" className="space-y-4">
            <Card>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <thead>
                      <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                        <th className="px-4 py-3 text-left font-semibold">{`${lvl3} / ${lvl2}`}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Kegiatan')}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Terisi')}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Progres')}</th>
                        <th className="px-4 py-3 text-center font-semibold">{t('Status')}</th>
                        <th className="px-4 py-3 text-right font-semibold">{t('Detail')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {summaryData.rows.map((r) => (
                        <tr key={r.bureau_id} className="hover:bg-muted/30">
                          <td className="px-4 py-3">
                            <div className="font-medium">
                              {r.bureau_code} — {r.bureau_name}
                            </div>
                            <div className="text-xs text-muted-foreground">
                              {r.department} • {r.directorate}
                            </div>
                          </td>
                          <td className="px-4 py-3 text-center font-mono">{r.total_activities}</td>
                          <td className="px-4 py-3 text-center font-mono">{r.filled_activities}</td>
                          <td className="px-4 py-3 text-center font-mono">{r.percentage}%</td>
                          <td className="px-4 py-3 text-center">
                            <Badge
                              variant={
                                r.status === 'Selesai'
                                  ? 'success'
                                  : r.status === 'Sedang Diisi'
                                    ? 'warning'
                                    : 'secondary'
                              }
                            >
                              {r.status}
                            </Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <Button
                              size="sm"
                              variant="outline"
                              onClick={() => visitWith({ activeTab: 'trend', bureauId: r.bureau_id })}
                            >
                              {t('Lihat')}
                            </Button>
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
    </AppLayout>
  );
}
