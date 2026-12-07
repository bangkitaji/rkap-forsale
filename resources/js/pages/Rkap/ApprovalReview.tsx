import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
  AlertCircle,
  ArrowLeft,
  Check,
  CheckCheck,
  Edit3,
  MessageSquare,
  RotateCcw,
  Save,
  Trash2,
  XCircle,
} from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface ApprovalReviewProps {
  isSubmissionClosed: boolean;
  canApprove: boolean;
  canEditAsVerifikator: boolean;
  presidentApprovalStatus: {
    is_ready: boolean;
    verified_count: number;
    total_count: number;
    pending_departments: string[];
  };
  prevData: Record<string, unknown>;
  helicopterViewData: {
    prevPeriod: string | null;
    categories: Array<{
      key: string;
      label: string;
      group: string;
      current_total: number;
      prev_total: number;
      coas: Array<{ code: string; title: string; current_total: number; prev_total: number }>;
    }>;
    unmappedGroups: Array<{
      group_code: string;
      group_name: string;
      current_total: number;
      prev_total: number;
    }>;
  };
  revisionChanges: Record<
    number,
    {
      has_changes: boolean;
      activity_level_changes: Array<{ field: string; old: string; new: string }>;
      added_items: Array<{ account_code: string; description: string; total_price: number }>;
      removed_items: Array<{ account_code: string; description: string; total_price: number }>;
      modified_items: Array<{ account_code: string; description: string; old_total: number; new_total: number }>;
    }
  >;
  coaOptions?: Array<{ id: number; code: string; title: string }>;
  submission: {
    id: number;
    period_title: string;
    bureau_name: string;
    department_name: string;
    directorate_name: string;
    creator_name: string;
    status: string;
    status_label: string;
    status_color: string;
    current_version: number;
    total_budget: number;
    notes: string | null;
    work_plans: Array<{
      id: number;
      work_plan_id: number | null;
      activity_id: number | null;
      program_code: string;
      program_name: string;
      description: string | null;
      output_target: string | null;
      unit: string | null;
      quantity: number;
      total_budget: number;
      approval_status: string;
      revision_notes: string;
      added_by_verifier: boolean;
      activity_files: Array<{ id: number; original_name: string; file_size: number }>;
      budget_items: Array<{
        id: number;
        account_code: string;
        description: string;
        coa_group_name: string;
        quantity: number;
        unit: string;
        unit_price: number;
        total_price: number;
        remarks: string;
      }>;
    }>;
    approvals: Array<{
      id: number;
      user_name: string;
      role: string;
      action: string;
      comments: string | null;
      created_at: string | null;
    }>;
    comments: Array<{
      id: number;
      user_name: string;
      content: string;
      version_number: number;
      created_at: string | null;
    }>;
  };
}

export default function ApprovalReview({
  isSubmissionClosed,
  canApprove,
  canEditAsVerifikator,
  presidentApprovalStatus,
  helicopterViewData,
  revisionChanges,
  coaOptions = [],
  submission,
}: ApprovalReviewProps) {
  const { t } = useTrans();
  const { lvl2 } = useOrgLabels();

  const [notesMap, setNotesMap] = useState<Record<number, string>>(() => {
    const m: Record<number, string> = {};
    for (const wp of submission.work_plans) {
      m[wp.id] = wp.revision_notes ?? '';
    }
    return m;
  });
  const [reviewComments, setReviewComments] = useState('');
  const [revisionReason, setRevisionReason] = useState('');
  const [showRevision, setShowRevision] = useState(false);
  const [newComment, setNewComment] = useState('');
  const [isEditMode, setIsEditMode] = useState(false);
  const [editCoas, setEditCoas] = useState<Record<number, string>>(() => {
    const m: Record<number, string> = {};
    for (const wp of submission.work_plans) {
      for (const bi of wp.budget_items) {
        m[bi.id] = bi.account_code;
      }
    }
    return m;
  });

  const allActivitiesApproved =
    submission.work_plans.length > 0 &&
    submission.work_plans.every((wp) => wp.approval_status === 'approved');

  const setActivityStatus = (wpId: number, status: 'approved' | 'rejected') => {
    router.patch(
      `/rkap/submissions/${submission.id}/activities/${wpId}/status`,
      { approval_status: status, revision_notes: notesMap[wpId] ?? '' },
      { preserveScroll: true },
    );
  };

  const bulkStatus = (status: 'approved' | 'rejected') => {
    router.post(
      `/rkap/submissions/${submission.id}/activities/bulk-status`,
      { approval_status: status },
      { preserveScroll: true },
    );
  };

  const openRevisionPanel = () => {
    const lines = submission.work_plans
      .filter((wp) => wp.approval_status === 'rejected')
      .map((wp) => `- [${wp.program_code} — ${wp.program_name}]: ${(notesMap[wp.id] ?? '').trim()}`)
      .filter((l) => l.length > 0);
    if (lines.length > 0) {
      setRevisionReason(`Catatan revisi kegiatan:\n${lines.join('\n')}`);
    }
    setShowRevision(true);
  };

  const submitApprove = () => {
    router.post(
      `/rkap/submissions/${submission.id}/approve`,
      { reviewComments, require_all_activities: true },
      { preserveScroll: true, onSuccess: () => setReviewComments('') },
    );
  };

  const submitRevision = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(
      `/rkap/submissions/${submission.id}/request-revision`,
      { revisionReason, require_rejected_activities: true },
      {
        preserveScroll: true,
        onSuccess: () => {
          setShowRevision(false);
          setRevisionReason('');
        },
      },
    );
  };

  const saveVerifierCoas = () => {
    router.post(
      `/rkap/submissions/${submission.id}/verificator-edit`,
      { editCoas },
      { preserveScroll: true, onSuccess: () => setIsEditMode(false) },
    );
  };

  return (
    <AppLayout
      title={t('Approval & Review RKAP')}
      breadcrumb={[
        { label: t('Pengajuan'), href: '/rkap/submissions' },
        { label: t('Approval Review') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight flex items-center gap-3">
              <span>{submission.bureau_name}</span>
              <StatusBadge label={submission.status_label} color={submission.status_color} />
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {submission.period_title} • {submission.department_name} ({submission.directorate_name}) • v
              {submission.current_version} • Total:{' '}
              <strong className="font-mono text-foreground">{formatIdr(submission.total_budget)}</strong>
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {canEditAsVerifikator && (
              <Button
                size="sm"
                variant={isEditMode ? 'default' : 'outline'}
                onClick={() => setIsEditMode((v) => !v)}
              >
                <Edit3 className="size-4" />
                {isEditMode ? t('Tutup Mode Edit Verifikator') : t('Mode Edit Verifikator')}
              </Button>
            )}
            <Button asChild variant="outline" size="sm">
              <Link href="/rkap/submissions">
                <ArrowLeft className="size-4" />
                {t('Kembali')}
              </Link>
            </Button>
          </div>
        </div>

        {!presidentApprovalStatus.is_ready && submission.status === 'pdir_review' && (
          <Alert variant="warning">
            <AlertCircle className="size-4" />
            <AlertDescription>
              {t('Approval Dirut/Keuangan menunggu seluruh :unit terverifikasi:', { unit: lvl2.toLowerCase() })}{' '}
              {presidentApprovalStatus.verified_count}/{presidentApprovalStatus.total_count} (
              {t('Tertunda:')} {presidentApprovalStatus.pending_departments.join(', ')})
            </AlertDescription>
          </Alert>
        )}

        <Tabs defaultValue="activities">
          <TabsList>
            <TabsTrigger value="activities">{t('Detail Kegiatan & Anggaran')}</TabsTrigger>
            <TabsTrigger value="helicopter">{t('Helicopter View (Kategori COA)')}</TabsTrigger>
            <TabsTrigger value="history">{t('Approval & Diskusi')}</TabsTrigger>
          </TabsList>

          <TabsContent value="activities" className="space-y-4">
            {canApprove && !isSubmissionClosed && (
              <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-3.5">
                <div className="text-xs text-muted-foreground">
                  {t('Setujui atau tolak setiap kegiatan sebelum memproses keputusan pengajuan.')}
                </div>
                <div className="flex items-center gap-2">
                  <Button size="sm" variant="outline" onClick={() => bulkStatus('approved')}>
                    <CheckCheck className="size-3.5 text-emerald-600" />
                    {t('Setujui Semua Kegiatan')}
                  </Button>
                  <Button size="sm" variant="outline" onClick={() => bulkStatus('rejected')}>
                    <XCircle className="size-3.5 text-destructive" />
                    {t('Tolak Semua Kegiatan')}
                  </Button>
                  {isEditMode && (
                    <Button size="sm" onClick={saveVerifierCoas}>
                      <Save className="size-3.5" />
                      {t('Simpan Edit COA')}
                    </Button>
                  )}
                </div>
              </div>
            )}

            {submission.work_plans.map((wp) => {
              const rev = revisionChanges[wp.id];
              return (
                <Card key={wp.id}>
                  <CardHeader className="bg-muted/40 border-b border-border py-3">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                      <div>
                        <div className="flex items-center gap-2 flex-wrap">
                          <CardTitle className="text-base">
                            {wp.program_code} — {wp.program_name}
                          </CardTitle>
                          <Badge
                            variant={
                              wp.approval_status === 'approved'
                                ? 'success'
                                : wp.approval_status === 'rejected'
                                  ? 'destructive'
                                  : 'secondary'
                            }
                          >
                            {wp.approval_status}
                          </Badge>
                          {wp.added_by_verifier && <Badge variant="outline">Ditambahkan Verifikator</Badge>}
                          {rev?.has_changes && <Badge variant="warning">Diubah di v{submission.current_version}</Badge>}
                        </div>
                        {wp.description && <p className="text-xs text-muted-foreground mt-1">{wp.description}</p>}
                      </div>

                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono font-bold text-sm mr-2">{formatIdr(wp.total_budget)}</span>
                        {canApprove && !isSubmissionClosed && (
                          <>
                            <Button
                              size="sm"
                              variant={wp.approval_status === 'approved' ? 'default' : 'outline'}
                              onClick={() => setActivityStatus(wp.id, 'approved')}
                            >
                              <Check className="size-3.5" />
                              {t('Setujui')}
                            </Button>
                            <Button
                              size="sm"
                              variant={wp.approval_status === 'rejected' ? 'destructive' : 'outline'}
                              onClick={() => setActivityStatus(wp.id, 'rejected')}
                            >
                              <XCircle className="size-3.5" />
                              {t('Tolak')}
                            </Button>
                          </>
                        )}
                        {isEditMode && wp.added_by_verifier && (
                          <Button
                            size="sm"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                              router.delete(`/rkap/submissions/${submission.id}/verificator-work-plans/${wp.id}`)
                            }
                          >
                            <Trash2 className="size-3.5" />
                          </Button>
                        )}
                      </div>
                    </div>

                    {wp.approval_status === 'rejected' && canApprove && (
                      <div className="mt-3">
                        <input
                          value={notesMap[wp.id] ?? ''}
                          onChange={(e) => setNotesMap((prev) => ({ ...prev, [wp.id]: e.target.value }))}
                          onBlur={() => setActivityStatus(wp.id, 'rejected')}
                          placeholder={t('Tulis catatan revisi untuk kegiatan ini (wajib jika menolak)...')}
                          className="w-full rounded-lg border border-destructive/40 bg-card px-3 py-1.5 text-xs"
                        />
                      </div>
                    )}
                  </CardHeader>

                  <CardContent className="p-0 overflow-x-auto">
                    <table className="w-full text-xs">
                      <thead>
                        <tr className="border-b border-border text-muted-foreground">
                          <th className="px-4 py-2 text-left">{t('COA')}</th>
                          <th className="px-4 py-2 text-left">{t('Uraian / Keterangan')}</th>
                          <th className="px-4 py-2 text-right">{t('Vol')}</th>
                          <th className="px-4 py-2 text-right">{t('Harga Satuan')}</th>
                          <th className="px-4 py-2 text-right">{t('Total')}</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {wp.budget_items.map((bi) => (
                          <tr key={bi.id}>
                            <td className="px-4 py-2 font-mono">
                              {isEditMode && coaOptions.length > 0 ? (
                                <select
                                  value={editCoas[bi.id] ?? bi.account_code}
                                  onChange={(e) =>
                                    setEditCoas((prev) => ({ ...prev, [bi.id]: e.target.value }))
                                  }
                                  className="h-8 rounded border border-border bg-card px-2 text-xs font-mono"
                                >
                                  {coaOptions.map((c) => (
                                    <option key={c.id} value={c.code}>
                                      {c.code} — {c.title}
                                    </option>
                                  ))}
                                </select>
                              ) : (
                                bi.account_code
                              )}
                            </td>
                            <td className="px-4 py-2">
                              <div>{bi.description}</div>
                              {bi.remarks && <div className="text-muted-foreground">{bi.remarks}</div>}
                            </td>
                            <td className="px-4 py-2 text-right">
                              {bi.quantity} {bi.unit}
                            </td>
                            <td className="px-4 py-2 text-right font-mono">{formatIdr(bi.unit_price)}</td>
                            <td className="px-4 py-2 text-right font-mono font-semibold">
                              {formatIdr(bi.total_price)}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </CardContent>
                </Card>
              );
            })}

            {canApprove && !isSubmissionClosed && (
              <Card>
                <CardHeader>
                  <CardTitle className="text-base">{t('Keputusan Akhir Pengajuan')}</CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                  {!showRevision ? (
                    <>
                      <div className="space-y-1.5">
                        <Label>{t('Komentar Persetujuan (Opsional)')}</Label>
                        <textarea
                          rows={2}
                          value={reviewComments}
                          onChange={(e) => setReviewComments(e.target.value)}
                          className="w-full rounded-lg border border-border bg-card p-3 text-sm"
                        />
                      </div>
                      <div className="flex flex-wrap gap-3">
                        <Button disabled={!allActivitiesApproved} onClick={submitApprove}>
                          <Check className="size-4" />
                          {t('Setujui Pengajuan RKAP')}
                        </Button>
                        <Button variant="destructive" onClick={openRevisionPanel}>
                          <RotateCcw className="size-4" />
                          {t('Kembalikan untuk Revisi')}
                        </Button>
                      </div>
                    </>
                  ) : (
                    <form onSubmit={submitRevision} className="space-y-3">
                      <Label>{t('Alasan Revisi (Min. 10 karakter)')}</Label>
                      <textarea
                        rows={4}
                        value={revisionReason}
                        onChange={(e) => setRevisionReason(e.target.value)}
                        required
                        minLength={10}
                        className="w-full rounded-lg border border-border bg-card p-3 text-sm"
                      />
                      <div className="flex gap-2">
                        <Button type="submit" variant="destructive">
                          {t('Kirim Permintaan Revisi')}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => setShowRevision(false)}>
                          {t('Batal')}
                        </Button>
                      </div>
                    </form>
                  )}
                </CardContent>
              </Card>
            )}
          </TabsContent>

          <TabsContent value="helicopter">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">{t('Ringkasan per Kategori COA')}</CardTitle>
              </CardHeader>
              <CardContent className="p-0">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                      <th className="px-4 py-2.5 text-left">{t('Kategori')}</th>
                      <th className="px-4 py-2.5 text-right">{helicopterViewData.prevPeriod ?? t('Periode Lalu')}</th>
                      <th className="px-4 py-2.5 text-right">{submission.period_title}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {helicopterViewData.categories.map((cat) => (
                      <tr key={cat.key}>
                        <td className="px-4 py-2.5 font-medium">{cat.label}</td>
                        <td className="px-4 py-2.5 text-right font-mono">{formatIdr(cat.prev_total)}</td>
                        <td className="px-4 py-2.5 text-right font-mono font-semibold">{formatIdr(cat.current_total)}</td>
                      </tr>
                    ))}
                    {helicopterViewData.unmappedGroups.map((ug) => (
                      <tr key={ug.group_code}>
                        <td className="px-4 py-2.5 text-muted-foreground">
                          {ug.group_code} — {ug.group_name}
                        </td>
                        <td className="px-4 py-2.5 text-right font-mono">{formatIdr(ug.prev_total)}</td>
                        <td className="px-4 py-2.5 text-right font-mono">{formatIdr(ug.current_total)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="history" className="grid gap-6 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">{t('Riwayat Approval')}</CardTitle>
              </CardHeader>
              <CardContent className="divide-y divide-border p-0">
                {submission.approvals.map((a) => (
                  <div key={a.id} className="px-5 py-3 flex items-center justify-between text-xs">
                    <div>
                      <div className="font-semibold">
                        {a.user_name} ({a.role})
                      </div>
                      {a.comments && <div className="text-muted-foreground">{a.comments}</div>}
                    </div>
                    <div className="text-right">
                      <Badge variant={a.action === 'approved' ? 'success' : 'destructive'}>{a.action}</Badge>
                      <div className="text-muted-foreground">{a.created_at}</div>
                    </div>
                  </div>
                ))}
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle className="text-base flex items-center gap-2">
                  <MessageSquare className="size-4 text-brand-primary" />
                  {t('Diskusi / Komentar')}
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    router.post(
                      `/rkap/submissions/${submission.id}/comments`,
                      { newComment },
                      { preserveScroll: true, onSuccess: () => setNewComment('') },
                    );
                  }}
                  className="flex gap-2"
                >
                  <input
                    value={newComment}
                    onChange={(e) => setNewComment(e.target.value)}
                    placeholder={t('Tulis komentar...')}
                    minLength={3}
                    required
                    className="flex-1 rounded-lg border border-border bg-card px-3 py-2 text-sm"
                  />
                  <Button type="submit" size="sm">
                    {t('Kirim')}
                  </Button>
                </form>
                <div className="space-y-2 max-h-60 overflow-y-auto">
                  {submission.comments.map((c) => (
                    <div key={c.id} className="rounded-lg border border-border p-3 text-xs">
                      <div className="flex justify-between font-semibold">
                        <span>{c.user_name}</span>
                        <span className="text-muted-foreground">
                          v{c.version_number} • {c.created_at}
                        </span>
                      </div>
                      <p className="mt-1">{c.content}</p>
                    </div>
                  ))}
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>
    </AppLayout>
  );
}
