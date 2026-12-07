import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Check, Plus, Search, XCircle } from 'lucide-react';
import type { PaginatedResult } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface RequestRow {
  id: number;
  type: 'work_plan' | 'activity';
  code: string;
  title: string;
  description: string | null;
  work_plan_code: string | null;
  work_plan_title: string | null;
  approval_status: 'pending' | 'approved' | 'rejected';
  rejection_note: string | null;
  bureau_name: string;
  created_at: string | null;
}

interface RequestsProps {
  activeTab: 'work_plan' | 'activity';
  filters: { search: string; onlyPending: boolean };
  isApprover: boolean;
  approvedWorkPlans: Array<{ id: number; code: string; title: string }>;
  suggestedWorkPlanCode: string;
  suggestedActivityCode: string;
  requests: PaginatedResult<RequestRow>;
}

export default function Requests({
  activeTab,
  filters,
  isApprover,
  approvedWorkPlans,
  suggestedWorkPlanCode,
  suggestedActivityCode,
  requests,
}: RequestsProps) {
  const { t } = useTrans();
  const { lvl3 } = useOrgLabels();

  const [search, setSearch] = useState(filters.search);
  const [createOpen, setCreateOpen] = useState(false);
  const [approveTarget, setApproveTarget] = useState<RequestRow | null>(null);
  const [rejectTarget, setRejectTarget] = useState<RequestRow | null>(null);

  const createForm = useForm({
    requestType: activeTab,
    wpTitle: '',
    actWorkPlanId: '',
    actTitle: '',
    actDescription: '',
  });

  const approveForm = useForm({
    id: 0,
    type: 'work_plan' as 'work_plan' | 'activity',
    approvalCode: '',
  });

  const rejectForm = useForm({
    id: 0,
    type: 'work_plan' as 'work_plan' | 'activity',
    rejectionNote: '',
  });

  const visitWith = (overrides: Record<string, unknown>) => {
    router.get(
      '/rkap/requests',
      {
        activeTab,
        search,
        onlyPending: filters.onlyPending ? 1 : 0,
        ...overrides,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  const openApprove = (row: RequestRow) => {
    approveForm.setData({
      id: row.id,
      type: row.type,
      approvalCode: row.type === 'work_plan' ? suggestedWorkPlanCode : suggestedActivityCode,
    });
    approveForm.clearErrors();
    setApproveTarget(row);
  };

  const openReject = (row: RequestRow) => {
    rejectForm.setData({ id: row.id, type: row.type, rejectionNote: '' });
    rejectForm.clearErrors();
    setRejectTarget(row);
  };

  return (
    <AppLayout
      title={t('Usulan Program & Kegiatan')}
      breadcrumb={[{ label: t('Master Data') }, { label: t('Usulan Program & Kegiatan') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Usulan Program Kerja & Kegiatan')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Ajukan penambahan Work Plan atau Activity baru sebelum menyusun anggaran RKAP')}
            </p>
          </div>
          <Button
            onClick={() => {
              createForm.setData({
                requestType: activeTab,
                wpTitle: '',
                actWorkPlanId: '',
                actTitle: '',
                actDescription: '',
              });
              createForm.clearErrors();
              setCreateOpen(true);
            }}
          >
            <Plus className="size-4" />
            {t('Ajukan Usulan Baru')}
          </Button>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-4">
          <Tabs
            value={activeTab}
            onValueChange={(val) => {
              setSearch('');
              visitWith({ activeTab: val, search: '', page: 1 });
            }}
          >
            <TabsList>
              <TabsTrigger value="work_plan">{t('Program Kerja (Work Plan)')}</TabsTrigger>
              <TabsTrigger value="activity">{t('Kegiatan (Activity)')}</TabsTrigger>
            </TabsList>
          </Tabs>

          <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 text-xs font-medium cursor-pointer">
              <input
                type="checkbox"
                checked={filters.onlyPending}
                onChange={(e) => visitWith({ onlyPending: e.target.checked ? 1 : 0, page: 1 })}
                className="size-4 rounded border-border"
              />
              {t('Hanya Pending')}
            </label>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                visitWith({ search, page: 1 });
              }}
              className="flex items-center gap-2"
            >
              <div className="relative">
                <Search className="size-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                <Input
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder={t('Cari kode / judul...')}
                  className="h-9 pl-8 w-56"
                />
              </div>
              <Button type="submit" size="sm" variant="outline">
                {t('Cari')}
              </Button>
            </form>
          </div>
        </div>

        <Card>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                    <th className="px-4 py-3 text-left font-semibold">{t('Kode')}</th>
                    {activeTab === 'activity' && (
                      <th className="px-4 py-3 text-left font-semibold">{t('Program Kerja')}</th>
                    )}
                    <th className="px-4 py-3 text-left font-semibold">{t('Judul Usulan')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t(':unit Pengusul', { unit: lvl3 })}</th>
                    <th className="px-4 py-3 text-center font-semibold">{t('Status')}</th>
                    {isApprover && <th className="px-4 py-3 text-right font-semibold">{t('Aksi')}</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {requests.data.map((r) => (
                    <tr key={r.id} className="hover:bg-muted/30">
                      <td className="px-4 py-3 font-mono text-xs">{r.code}</td>
                      {activeTab === 'activity' && (
                        <td className="px-4 py-3 text-xs text-muted-foreground">
                          {r.work_plan_code} — {r.work_plan_title}
                        </td>
                      )}
                      <td className="px-4 py-3">
                        <div className="font-medium text-foreground">{r.title}</div>
                        {r.description && <div className="text-xs text-muted-foreground">{r.description}</div>}
                        {r.rejection_note && (
                          <div className="text-xs text-destructive mt-1">
                            {t('Catatan Penolakan:')} {r.rejection_note}
                          </div>
                        )}
                      </td>
                      <td className="px-4 py-3 text-xs">{r.bureau_name}</td>
                      <td className="px-4 py-3 text-center">
                        <Badge
                          variant={
                            r.approval_status === 'approved'
                              ? 'success'
                              : r.approval_status === 'rejected'
                                ? 'destructive'
                                : 'warning'
                          }
                        >
                          {r.approval_status}
                        </Badge>
                      </td>
                      {isApprover && (
                        <td className="px-4 py-3 text-right">
                          {r.approval_status === 'pending' && (
                            <div className="inline-flex items-center gap-1.5">
                              <Button size="sm" variant="outline" onClick={() => openApprove(r)}>
                                <Check className="size-3.5 text-emerald-600" />
                                {t('Setujui')}
                              </Button>
                              <Button size="sm" variant="outline" onClick={() => openReject(r)}>
                                <XCircle className="size-3.5 text-destructive" />
                                {t('Tolak')}
                              </Button>
                            </div>
                          )}
                        </td>
                      )}
                    </tr>
                  ))}
                  {requests.data.length === 0 && (
                    <tr>
                      <td colSpan={isApprover ? 6 : 5} className="px-4 py-12 text-center text-muted-foreground">
                        {t('Belum ada usulan.')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
            <PaginationBar
              currentPage={requests.current_page}
              lastPage={requests.last_page}
              total={requests.total}
              from={requests.from}
              to={requests.to}
              onPageChange={(page) => visitWith({ page })}
            />
          </CardContent>
        </Card>
      </div>

      {/* Create Request Modal */}
      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              createForm.post('/rkap/requests', {
                preserveScroll: true,
                onSuccess: () => setCreateOpen(false),
              });
            }}
            className="space-y-4"
          >
            <DialogHeader>
              <DialogTitle>{t('Ajukan Usulan Program / Kegiatan')}</DialogTitle>
            </DialogHeader>
            <div className="space-y-1.5">
              <Label>{t('Jenis Usulan')}</Label>
              <select
                value={createForm.data.requestType}
                onChange={(e) => createForm.setData('requestType', e.target.value as 'work_plan' | 'activity')}
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="work_plan">{t('Program Kerja (Work Plan)')}</option>
                <option value="activity">{t('Kegiatan (Activity)')}</option>
              </select>
            </div>

            {createForm.data.requestType === 'work_plan' ? (
              <div className="space-y-1.5">
                <Label>{t('Nama Program Kerja')}</Label>
                <Input
                  value={createForm.data.wpTitle}
                  onChange={(e) => createForm.setData('wpTitle', e.target.value)}
                  required
                />
                {createForm.errors.wpTitle && (
                  <p className="text-xs text-destructive">{createForm.errors.wpTitle}</p>
                )}
              </div>
            ) : (
              <>
                <div className="space-y-1.5">
                  <Label>{t('Program Kerja Induk')}</Label>
                  <select
                    value={createForm.data.actWorkPlanId}
                    onChange={(e) => createForm.setData('actWorkPlanId', e.target.value)}
                    required
                    className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                  >
                    <option value="">-- {t('Pilih Program Kerja')} --</option>
                    {approvedWorkPlans.map((wp) => (
                      <option key={wp.id} value={wp.id}>
                        {wp.code} — {wp.title}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="space-y-1.5">
                  <Label>{t('Nama Kegiatan')}</Label>
                  <Input
                    value={createForm.data.actTitle}
                    onChange={(e) => createForm.setData('actTitle', e.target.value)}
                    required
                  />
                </div>
                <div className="space-y-1.5">
                  <Label>{t('Deskripsi (Opsional)')}</Label>
                  <Input
                    value={createForm.data.actDescription}
                    onChange={(e) => createForm.setData('actDescription', e.target.value)}
                  />
                </div>
              </>
            )}
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                {t('Batal')}
              </Button>
              <Button type="submit" disabled={createForm.processing}>
                {t('Kirim Usulan')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Approve Modal */}
      <Dialog open={Boolean(approveTarget)} onOpenChange={(o) => !o && setApproveTarget(null)}>
        <DialogContent>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              approveForm.post('/rkap/requests/approve', {
                preserveScroll: true,
                onSuccess: () => setApproveTarget(null),
              });
            }}
            className="space-y-4"
          >
            <DialogHeader>
              <DialogTitle>{t('Setujui Usulan')}: {approveTarget?.title}</DialogTitle>
            </DialogHeader>
            <div className="space-y-1.5">
              <Label>{t('Kode Resmi')}</Label>
              <Input
                value={approveForm.data.approvalCode}
                onChange={(e) => approveForm.setData('approvalCode', e.target.value)}
                required
              />
              {approveForm.errors.approvalCode && (
                <p className="text-xs text-destructive">{approveForm.errors.approvalCode}</p>
              )}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setApproveTarget(null)}>
                {t('Batal')}
              </Button>
              <Button type="submit" disabled={approveForm.processing}>
                {t('Setujui')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Reject Modal */}
      <Dialog open={Boolean(rejectTarget)} onOpenChange={(o) => !o && setRejectTarget(null)}>
        <DialogContent>
          <form
            onSubmit={(e) => {
              e.preventDefault();
              rejectForm.post('/rkap/requests/reject', {
                preserveScroll: true,
                onSuccess: () => setRejectTarget(null),
              });
            }}
            className="space-y-4"
          >
            <DialogHeader>
              <DialogTitle>{t('Tolak Usulan')}: {rejectTarget?.title}</DialogTitle>
            </DialogHeader>
            <div className="space-y-1.5">
              <Label>{t('Alasan Penolakan (Min. 5 karakter)')}</Label>
              <textarea
                rows={3}
                value={rejectForm.data.rejectionNote}
                onChange={(e) => rejectForm.setData('rejectionNote', e.target.value)}
                required
                className="w-full rounded-lg border border-border bg-card p-3 text-sm"
              />
              {rejectForm.errors.rejectionNote && (
                <p className="text-xs text-destructive">{rejectForm.errors.rejectionNote}</p>
              )}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setRejectTarget(null)}>
                {t('Batal')}
              </Button>
              <Button type="submit" variant="destructive" disabled={rejectForm.processing}>
                {t('Tolak Usulan')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
