import { useMemo } from 'react';
import { Link, usePage } from '@inertiajs/react';
import {
  AlertCircle,
  ArrowRight,
  Calendar,
  CheckCircle2,
  Clock,
  FileCheck2,
  FileEdit,
  FolderKanban,
} from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import type { RkapSubmissionSummaryRow } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { EChart } from '@/components/charts/EChart';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface DeptSubmissionSummary {
  department_id: number;
  department_code: string;
  department_name: string;
  total_budget: number;
  total_bureaus: number;
  submitted_bureaus: number;
  presentation_percent: number;
  status: string;
}

interface DashboardProps {
  activePeriod: {
    id: number;
    title: string;
    year: number;
    status: string;
    submission_start: string | null;
    submission_end: string | null;
  } | null;
  stats: {
    total: number;
    draft: number;
    pending: number;
    revision: number;
    approved: number;
    total_budget: number;
  };
  myActions: RkapSubmissionSummaryRow[];
  budgetByDirectorate: Array<{ directorate: string; total: number }>;
  recentActivity: RkapSubmissionSummaryRow[];
  submissionsByStatus: {
    verified: RkapSubmissionSummaryRow[];
    review: RkapSubmissionSummaryRow[];
    draft: RkapSubmissionSummaryRow[];
  };
  departmentsSubmissions: DeptSubmissionSummary[];
  verifiedDeptCount: number;
  totalDeptCount: number;
  averagePresentation: number;
}

export default function Dashboard({
  activePeriod,
  stats,
  myActions,
  budgetByDirectorate,
  recentActivity,
  submissionsByStatus,
  departmentsSubmissions,
  verifiedDeptCount,
  totalDeptCount,
  averagePresentation,
}: DashboardProps) {
  const { auth, brand } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();

  const flags = auth.user?.flags;
  const showExecMonitor = Boolean(
    flags?.is_admin || flags?.is_verifikator || flags?.is_direktur_utama || flags?.is_direktur_finance,
  );

  const dirChartOption = useMemo(
    () => ({
      tooltip: { trigger: 'axis' as const },
      grid: { left: 16, right: 16, top: 20, bottom: 24, containLabel: true },
      xAxis: {
        type: 'category' as const,
        data: budgetByDirectorate.map((d) => d.directorate),
        axisLabel: { fontSize: 11, interval: 0, rotate: budgetByDirectorate.length > 4 ? 15 : 0 },
      },
      yAxis: {
        type: 'value' as const,
        axisLabel: {
          fontSize: 11,
          formatter: (v: number) => formatCompactIdr(v).replace('Rp ', ''),
        },
      },
      series: [
        {
          name: t('Total Anggaran'),
          type: 'bar' as const,
          data: budgetByDirectorate.map((d) => d.total),
          barMaxWidth: 44,
          itemStyle: { color: brand.theme_primary || '#960b10', borderRadius: [6, 6, 0, 0] },
        },
      ],
    }),
    [budgetByDirectorate, brand.theme_primary, t],
  );

  return (
    <AppLayout
      title={t('Dashboard RKAP')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Dashboard') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">{t('Dashboard RKAP')}</h1>
            {activePeriod ? (
              <p className="text-sm text-muted-foreground mt-0.5 flex items-center gap-2">
                <Calendar className="size-4 text-brand-primary" />
                <span>
                  {t('Periode Aktif:')} <strong className="text-foreground">{activePeriod.title}</strong>
                  {activePeriod.submission_end ? ` (${t('Batas:')} ${activePeriod.submission_end})` : ''}
                </span>
              </p>
            ) : (
              <p className="text-sm text-amber-600 dark:text-amber-400 mt-0.5">
                {t('Belum ada periode RKAP berstatus Open.')}
              </p>
            )}
          </div>

          <div className="flex items-center gap-2">
            <Button asChild variant="outline" size="sm">
              <Link href="/rkap/submissions">{t('Lihat Semua Pengajuan')}</Link>
            </Button>
            {activePeriod && (
              <Button asChild size="sm">
                <Link href={`/rkap/submissions/create/${activePeriod.id}`}>{t('Buat Pengajuan')}</Link>
              </Button>
            )}
          </div>
        </div>

        {/* Summary KPI Cards */}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <Card>
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>{t('Total Pengajuan')}</span>
                <FolderKanban className="size-4 text-brand-primary" />
              </div>
              <div className="mt-2 text-2xl font-bold tabular-nums">{stats.total}</div>
              <div className="mt-1 text-xs text-muted-foreground tabular-nums">
                {formatCompactIdr(stats.total_budget)}
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>{t('Draf')}</span>
                <FileEdit className="size-4 text-slate-500" />
              </div>
              <div className="mt-2 text-2xl font-bold tabular-nums">{stats.draft}</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>{t('Sedang Direview')}</span>
                <Clock className="size-4 text-blue-500" />
              </div>
              <div className="mt-2 text-2xl font-bold tabular-nums text-blue-600 dark:text-blue-400">
                {stats.pending}
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>{t('Perlu Revisi')}</span>
                <AlertCircle className="size-4 text-amber-500" />
              </div>
              <div className="mt-2 text-2xl font-bold tabular-nums text-amber-600 dark:text-amber-400">
                {stats.revision}
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>{t('Disetujui')}</span>
                <CheckCircle2 className="size-4 text-emerald-500" />
              </div>
              <div className="mt-2 text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                {stats.approved}
              </div>
            </CardContent>
          </Card>
        </div>

        <div className="grid gap-6 lg:grid-cols-2">
          {/* Tugas Saya */}
          <Card>
            <CardHeader>
              <CardTitle>{t('Tugas Saya')}</CardTitle>
              <CardDescription>{t('Pengajuan yang memerlukan tindakan Anda')}</CardDescription>
            </CardHeader>
            <CardContent className="p-0">
              {myActions.length === 0 ? (
                <div className="px-6 py-10 text-center text-sm text-muted-foreground">
                  {t('Tidak ada tugas tertunda saat ini.')}
                </div>
              ) : (
                <div className="divide-y divide-border">
                  {myActions.map((item) => {
                    const targetUrl = flags?.is_kepala_biro
                      ? `/rkap/submissions/${item.id}/edit`
                      : `/rkap/submissions/${item.id}/approval-review`;
                    return (
                      <div key={item.id} className="flex items-center justify-between gap-4 px-6 py-3.5">
                        <div className="min-w-0">
                          <div className="font-medium text-sm truncate">
                            {item.bureau_code} — {item.bureau_name}
                          </div>
                          <div className="text-xs text-muted-foreground flex items-center gap-2 mt-0.5">
                            <span>{item.period_title}</span>
                            <span>•</span>
                            <span className="font-mono">{formatCompactIdr(item.total_budget)}</span>
                          </div>
                        </div>
                        <div className="flex items-center gap-2 shrink-0">
                          <StatusBadge label={item.status_label} color={item.status_color} />
                          <Button asChild size="sm" variant="ghost">
                            <Link href={targetUrl}>
                              <ArrowRight className="size-4" />
                            </Link>
                          </Button>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </CardContent>
          </Card>

          {/* Budget by Directorate or Recent Activity */}
          {budgetByDirectorate.length > 0 ? (
            <Card>
              <CardHeader>
                <CardTitle>{t('Anggaran per :unit', { unit: lvl1 })}</CardTitle>
                <CardDescription>{activePeriod?.title ?? t('Semua Periode')}</CardDescription>
              </CardHeader>
              <CardContent>
                <EChart option={dirChartOption} height={260} />
              </CardContent>
            </Card>
          ) : (
            <Card>
              <CardHeader>
                <CardTitle>{t('Aktivitas Terkini')}</CardTitle>
                <CardDescription>{t('Pembaruan pengajuan RKAP terbaru')}</CardDescription>
              </CardHeader>
              <CardContent className="p-0">
                <div className="divide-y divide-border">
                  {recentActivity.slice(0, 6).map((item) => (
                    <div key={item.id} className="flex items-center justify-between gap-4 px-6 py-3">
                      <div className="min-w-0">
                        <div className="text-sm font-medium truncate">{item.bureau_name}</div>
                        <div className="text-xs text-muted-foreground">
                          {item.period_title} • {item.updated_at}
                        </div>
                      </div>
                      <StatusBadge label={item.status_label} color={item.status_color} />
                    </div>
                  ))}
                  {recentActivity.length === 0 && (
                    <div className="px-6 py-10 text-center text-sm text-muted-foreground">
                      {t('Belum ada aktivitas terbaru.')}
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          )}
        </div>

        {/* Exec / Verifier / Admin Monitoring */}
        {showExecMonitor && (
          <div className="grid gap-6 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <div className="flex items-center justify-between">
                  <div>
                    <CardTitle>{t('Progres Kompilasi :unit', { unit: lvl2 })}</CardTitle>
                    <CardDescription>
                      {verifiedDeptCount}/{totalDeptCount} {t(':unit terverifikasi', { unit: lvl2.toLowerCase() })} •{' '}
                      {t('Rata-rata pengisian:')} {averagePresentation}%
                    </CardDescription>
                  </div>
                  <FileCheck2 className="size-5 text-brand-primary" />
                </div>
              </CardHeader>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-xs">
                    <thead>
                      <tr className="border-b border-border bg-muted/50 text-muted-foreground">
                        <th className="px-4 py-2.5 text-left font-semibold">{lvl2}</th>
                        <th className="px-4 py-2.5 text-center font-semibold">{lvl3}</th>
                        <th className="px-4 py-2.5 text-right font-semibold">{t('Anggaran')}</th>
                        <th className="px-4 py-2.5 text-center font-semibold">{t('Status')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {departmentsSubmissions.map((d) => (
                        <tr key={d.department_id} className="hover:bg-muted/30">
                          <td className="px-4 py-2.5 font-medium">{d.department_name}</td>
                          <td className="px-4 py-2.5 text-center tabular-nums">
                            {d.submitted_bureaus}/{d.total_bureaus} ({d.presentation_percent}%)
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                            {formatIdr(d.total_budget)}
                          </td>
                          <td className="px-4 py-2.5 text-center">
                            <Badge
                              variant={
                                d.status === 'Terverifikasi'
                                  ? 'success'
                                  : d.status === 'Draf / Revisi'
                                    ? 'warning'
                                    : 'secondary'
                              }
                            >
                              {d.status}
                            </Badge>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>{t('Status Pengajuan Periode Aktif')}</CardTitle>
              </CardHeader>
              <CardContent>
                <Tabs defaultValue="review">
                  <TabsList className="grid w-full grid-cols-3">
                    <TabsTrigger value="verified">
                      {t('Terverifikasi')} ({submissionsByStatus.verified.length})
                    </TabsTrigger>
                    <TabsTrigger value="review">
                      {t('Review')} ({submissionsByStatus.review.length})
                    </TabsTrigger>
                    <TabsTrigger value="draft">
                      {t('Draf/Revisi')} ({submissionsByStatus.draft.length})
                    </TabsTrigger>
                  </TabsList>
                  {(['verified', 'review', 'draft'] as const).map((tabKey) => (
                    <TabsContent key={tabKey} value={tabKey} className="max-h-72 overflow-y-auto divide-y divide-border">
                      {submissionsByStatus[tabKey].length === 0 ? (
                        <div className="py-8 text-center text-xs text-muted-foreground">
                          {t('Tidak ada data.')}
                        </div>
                      ) : (
                        submissionsByStatus[tabKey].map((s) => (
                          <div key={s.id} className="flex items-center justify-between py-2.5 text-xs">
                            <div>
                              <Link
                                href={`/rkap/submissions/${s.id}/approval-review`}
                                className="font-semibold text-foreground hover:text-brand-primary"
                              >
                                {s.bureau_code} — {s.bureau_name}
                              </Link>
                              <div className="text-muted-foreground">{s.department_name}</div>
                            </div>
                            <div className="text-right">
                              <div className="font-mono font-medium">{formatCompactIdr(s.total_budget)}</div>
                              <StatusBadge label={s.status_label} color={s.status_color} />
                            </div>
                          </div>
                        ))
                      )}
                    </TabsContent>
                  ))}
                </Tabs>
              </CardContent>
            </Card>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
