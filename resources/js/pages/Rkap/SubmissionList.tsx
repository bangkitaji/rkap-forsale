import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import {
  Copy,
  Download,
  Edit3,
  Eye,
  FileSpreadsheet,
  GitBranch,
  History,
  Plus,
  Search,
  Upload,
} from 'lucide-react';
import type { PaginatedResult, RkapSubmissionSummaryRow } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface SubmissionListProps {
  filters: {
    search: string;
    filterStatus: string;
    filterPeriod: number | null;
  };
  stats: { total: number; pending: number; revision: number; approved: number };
  periods: Array<{ id: number; year: number; title: string; status: string }>;
  activePeriods: Array<{ id: number; year: number; title: string; submission_end: string | null }>;
  submittedPeriodIds: number[];
  bureauSubmissions: Record<number, { id: number; status: string; status_label: string }>;
  previousSubmissions: Array<{
    id: number;
    rkap_period_id: number;
    period_title: string;
    period_year: number;
    total_budget: number;
    status_label: string;
  }>;
  canCreate: boolean;
  submissions: PaginatedResult<RkapSubmissionSummaryRow>;
}

export default function SubmissionList({
  filters,
  stats,
  periods,
  activePeriods,
  submittedPeriodIds,
  bureauSubmissions,
  previousSubmissions,
  canCreate,
  submissions,
}: SubmissionListProps) {
  const { t } = useTrans();
  const { lvl2, lvl3 } = useOrgLabels();

  const [search, setSearch] = useState(filters.search);
  const [periodModalOpen, setPeriodModalOpen] = useState(false);
  const [duplicateTargetPeriodId, setDuplicateTargetPeriodId] = useState<number | null>(null);

  const dupForm = useForm({
    source_submission_id: '',
    destination_period_id: '',
  });

  const visitWith = (overrides: Record<string, unknown>) => {
    router.get(
      '/rkap/submissions',
      {
        search,
        filterStatus: filters.filterStatus,
        filterPeriod: filters.filterPeriod ?? '',
        ...overrides,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  const openDuplicate = (destPeriodId: number) => {
    setPeriodModalOpen(false);
    setDuplicateTargetPeriodId(destPeriodId);
    dupForm.setData({
      source_submission_id: '',
      destination_period_id: String(destPeriodId),
    });
  };

  return (
    <AppLayout
      title={t('Daftar Pengajuan RKAP')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Pengajuan') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Pengajuan RKAP')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Kelola pengajuan RKAP :unit, review persetujuan, duplikasi periode, dan ekspor Excel', { unit: lvl3.toLowerCase() })}
            </p>
          </div>
          {canCreate && (
            <Button onClick={() => setPeriodModalOpen(true)}>
              <Plus className="size-4" />
              {t('Buat Pengajuan Baru')}
            </Button>
          )}
        </div>

        {/* KPI Cards */}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Total Pengajuan')}</div>
              <div className="mt-1 text-2xl font-bold tabular-nums">{stats.total}</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Menunggu Review')}</div>
              <div className="mt-1 text-2xl font-bold tabular-nums text-blue-600 dark:text-blue-400">
                {stats.pending}
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Perlu Revisi')}</div>
              <div className="mt-1 text-2xl font-bold tabular-nums text-amber-600 dark:text-amber-400">
                {stats.revision}
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Disetujui Final')}</div>
              <div className="mt-1 text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                {stats.approved}
              </div>
            </CardContent>
          </Card>
        </div>

        {/* Filters */}
        <Card>
          <CardContent className="p-4">
            <div className="flex flex-wrap items-center gap-3">
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  visitWith({ search, page: 1 });
                }}
                className="flex items-center gap-2 flex-1 min-w-56"
              >
                <div className="relative flex-1 max-w-sm">
                  <Search className="size-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                  <Input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder={t('Cari :unit atau periode...', { unit: lvl3.toLowerCase() })}
                    className="h-9 pl-8"
                  />
                </div>
                <Button type="submit" size="sm" variant="outline">
                  {t('Cari')}
                </Button>
              </form>

              <select
                value={filters.filterPeriod ?? ''}
                onChange={(e) => visitWith({ filterPeriod: e.target.value, page: 1 })}
                className="h-9 rounded-lg border border-border bg-card px-3 text-xs font-medium"
              >
                <option value="">{t('Semua Periode')}</option>
                {periods.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.title} ({p.year})
                  </option>
                ))}
              </select>

              <select
                value={filters.filterStatus}
                onChange={(e) => visitWith({ filterStatus: e.target.value, page: 1 })}
                className="h-9 rounded-lg border border-border bg-card px-3 text-xs font-medium"
              >
                <option value="">{t('Semua Status')}</option>
                <option value="draft">Draf</option>
                <option value="submitted">Diajukan (Dept)</option>
                <option value="dir_review">Review Direksi</option>
                <option value="final_review">Review Verifikator</option>
                <option value="pdir_review">Review Dirut & Keuangan</option>
                <option value="dept_revision">Revisi Dept</option>
                <option value="dir_revision">Revisi Direksi</option>
                <option value="final_revision">Revisi Verifikator</option>
                <option value="pdir_revision">Revisi Dirut/Keuangan</option>
                <option value="approved">Disetujui</option>
              </select>
            </div>
          </CardContent>
        </Card>

        {/* Table */}
        <Card>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                    <th className="px-4 py-3 text-left font-semibold">{t('Periode')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{`${lvl3} / ${lvl2}`}</th>
                    <th className="px-4 py-3 text-center font-semibold">{t('Versi')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Total Anggaran')}</th>
                    <th className="px-4 py-3 text-center font-semibold">{t('Status')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Aksi')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {submissions.data.map((row) => (
                    <tr key={row.id} className="hover:bg-muted/30">
                      <td className="px-4 py-3">
                        <div className="font-semibold">{row.period_title}</div>
                        <div className="text-xs text-muted-foreground">{row.updated_at}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="font-medium">
                          {row.unit_code || row.bureau_code} — {row.unit_name || row.bureau_name}
                        </div>
                        <div className="text-xs text-muted-foreground">
                          {row.unit_chain && row.unit_chain.length > 1
                            ? row.unit_chain.slice(0, -1).map((c) => c.name).join(' • ')
                            : `${row.department_name} • ${row.directorate_name}`}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-center font-mono text-xs">v{row.current_version}</td>
                      <td className="px-4 py-3 text-right">
                        <div className="font-mono font-semibold tabular-nums">
                          {formatIdr(row.total_budget)}
                        </div>
                        {row.prev_total_budget !== null && row.prev_total_budget !== undefined && (
                          <div className="text-[11px] text-muted-foreground tabular-nums">
                            {row.prev_period_title}: {formatCompactIdr(row.prev_total_budget)}
                          </div>
                        )}
                      </td>
                      <td className="px-4 py-3 text-center">
                        <StatusBadge label={row.status_label} color={row.status_color} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <div className="inline-flex items-center gap-1">
                          {row.can_edit && (
                            <Button asChild size="sm" variant="outline" title={t('Edit Pengajuan')}>
                              <Link href={`/rkap/submissions/${row.id}/edit`}>
                                <Edit3 className="size-3.5" />
                              </Link>
                            </Button>
                          )}
                          <Button asChild size="sm" variant="outline" title={t('Approval & Review Detail')}>
                            <Link href={`/rkap/submissions/${row.id}/approval-review`}>
                              <Eye className="size-3.5" />
                            </Link>
                          </Button>
                          <Button asChild size="sm" variant="ghost" title={t('Riwayat Versi')}>
                            <Link href={`/rkap/submissions/${row.id}/versions`}>
                              <History className="size-3.5" />
                            </Link>
                          </Button>
                          <Button asChild size="sm" variant="ghost" title={t('Ekspor Excel')}>
                            <a href={`/rkap/submissions/${row.id}/export`}>
                              <Download className="size-3.5" />
                            </a>
                          </Button>
                        </div>
                      </td>
                    </tr>
                  ))}
                  {submissions.data.length === 0 && (
                    <tr>
                      <td colSpan={6} className="px-4 py-12 text-center text-muted-foreground">
                        {t('Belum ada pengajuan RKAP ditemukan.')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
            <PaginationBar
              currentPage={submissions.current_page}
              lastPage={submissions.last_page}
              total={submissions.total}
              from={submissions.from}
              to={submissions.to}
              onPageChange={(page) => visitWith({ page })}
            />
          </CardContent>
        </Card>
      </div>

      {/* Period Selector Modal */}
      <Dialog open={periodModalOpen} onOpenChange={setPeriodModalOpen}>
        <DialogContent className="max-w-xl">
          <DialogHeader>
            <DialogTitle>{t('Pilih Periode Pengajuan RKAP')}</DialogTitle>
            <DialogDescription>
              {t('Pilih periode aktif untuk input manual, upload Excel massal, atau duplikasi dari periode sebelumnya.')}
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-3 max-h-96 overflow-y-auto py-2">
            {activePeriods.length === 0 ? (
              <div className="py-8 text-center text-sm text-muted-foreground">
                {t('Saat ini belum ada periode RKAP berstatus Open.')}
              </div>
            ) : (
              activePeriods.map((p) => {
                const alreadySubmitted = submittedPeriodIds.includes(p.id);
                const existing = bureauSubmissions[p.id];
                return (
                  <div
                    key={p.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-4"
                  >
                    <div>
                      <div className="font-semibold text-foreground">{p.title}</div>
                      <div className="text-xs text-muted-foreground">
                        {t('Tahun')} {p.year}
                        {p.submission_end ? ` • ${t('Batas:')} ${p.submission_end}` : ''}
                      </div>
                    </div>
                    {alreadySubmitted && existing ? (
                      <Button asChild size="sm" variant="outline">
                        <Link href={`/rkap/submissions/${existing.id}/edit`}>
                          <Edit3 className="size-3.5" />
                          {existing.status === 'draft' ? t('Lanjutkan Draf') : existing.status_label}
                        </Link>
                      </Button>
                    ) : (
                      <div className="flex flex-wrap items-center gap-2">
                        <Button asChild size="sm">
                          <Link href={`/rkap/submissions/create/${p.id}`}>
                            <FileSpreadsheet className="size-3.5" />
                            {t('Input Manual')}
                          </Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                          <Link href={`/rkap/submissions/bulk-upload/${p.id}`}>
                            <Upload className="size-3.5" />
                            {t('Upload Excel')}
                          </Link>
                        </Button>
                        {previousSubmissions.length > 0 && (
                          <Button size="sm" variant="outline" onClick={() => openDuplicate(p.id)}>
                            <Copy className="size-3.5" />
                            {t('Duplikasi')}
                          </Button>
                        )}
                      </div>
                    )}
                  </div>
                );
              })
            )}
          </div>
        </DialogContent>
      </Dialog>

      {/* Duplicate Modal */}
      <Dialog open={Boolean(duplicateTargetPeriodId)} onOpenChange={(o) => !o && setDuplicateTargetPeriodId(null)}>
        <DialogContent>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              dupForm.post('/rkap/submissions/duplicate', {
                onSuccess: () => setDuplicateTargetPeriodId(null),
              });
            }}
            className="space-y-4"
          >
            <DialogHeader>
              <DialogTitle>{t('Duplikasi Pengajuan dari Periode Sebelumnya')}</DialogTitle>
            </DialogHeader>
            <div className="space-y-1.5">
              <Label>{t('Pilih Pengajuan Sumber')}</Label>
              <select
                value={dupForm.data.source_submission_id}
                onChange={(e) => dupForm.setData('source_submission_id', e.target.value)}
                required
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="">-- {t('Pilih Pengajuan')} --</option>
                {previousSubmissions
                  .filter((s) => s.rkap_period_id !== duplicateTargetPeriodId)
                  .map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.period_title} ({s.status_label}) — {formatCompactIdr(s.total_budget)}
                    </option>
                  ))}
              </select>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDuplicateTargetPeriodId(null)}>
                {t('Batal')}
              </Button>
              <Button type="submit" disabled={dupForm.processing}>
                <GitBranch className="size-4" />
                {t('Duplikasi Sekarang')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
