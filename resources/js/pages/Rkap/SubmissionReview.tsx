import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, MessageSquare, RotateCcw } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';

export interface SubmissionReviewPayload {
  isSubmissionClosed: boolean;
  canApprove: boolean;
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
      program_code: string;
      program_name: string;
      description: string | null;
      output_target: string | null;
      unit: string | null;
      quantity: number;
      total_budget: number;
      approval_status: string;
      revision_notes: string;
      budget_items: Array<{
        id: number;
        account_code: string;
        description: string;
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

export default function SubmissionReview({
  isSubmissionClosed,
  canApprove,
  submission,
}: SubmissionReviewPayload) {
  const { t } = useTrans();

  const [reviewComments, setReviewComments] = useState('');
  const [revisionReason, setRevisionReason] = useState('');
  const [showRevision, setShowRevision] = useState(false);
  const [newComment, setNewComment] = useState('');

  const handleApprove = () => {
    router.post(
      `/rkap/submissions/${submission.id}/approve`,
      { reviewComments, require_all_activities: false },
      { preserveScroll: true, onSuccess: () => setReviewComments('') },
    );
  };

  const handleReject = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(
      `/rkap/submissions/${submission.id}/request-revision`,
      { revisionReason, require_rejected_activities: false },
      {
        preserveScroll: true,
        onSuccess: () => {
          setRevisionReason('');
          setShowRevision(false);
        },
      },
    );
  };

  const handleComment = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(
      `/rkap/submissions/${submission.id}/comments`,
      { newComment },
      { preserveScroll: true, onSuccess: () => setNewComment('') },
    );
  };

  return (
    <AppLayout
      title={t('Review Pengajuan RKAP')}
      breadcrumb={[
        { label: t('Pengajuan'), href: '/rkap/submissions' },
        { label: t('Review') },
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
              {submission.period_title} • {submission.department_name} • v{submission.current_version} • Total:{' '}
              <strong className="font-mono text-foreground">{formatIdr(submission.total_budget)}</strong>
            </p>
          </div>
          <Button asChild variant="outline" size="sm">
            <Link href="/rkap/submissions">
              <ArrowLeft className="size-4" />
              {t('Kembali')}
            </Link>
          </Button>
        </div>

        <div className="space-y-4">
          {submission.work_plans.map((wp) => (
            <Card key={wp.id}>
              <CardHeader className="bg-muted/40 border-b border-border py-3 flex flex-row items-center justify-between">
                <div>
                  <CardTitle className="text-base">
                    {wp.program_code} — {wp.program_name}
                  </CardTitle>
                  {wp.description && <p className="text-xs text-muted-foreground mt-0.5">{wp.description}</p>}
                </div>
                <div className="font-mono font-bold text-sm">{formatIdr(wp.total_budget)}</div>
              </CardHeader>
              <CardContent className="p-0 overflow-x-auto">
                <table className="w-full text-xs">
                  <thead>
                    <tr className="border-b border-border text-muted-foreground">
                      <th className="px-4 py-2 text-left">{t('COA')}</th>
                      <th className="px-4 py-2 text-left">{t('Uraian')}</th>
                      <th className="px-4 py-2 text-right">{t('Vol')}</th>
                      <th className="px-4 py-2 text-right">{t('Harga Satuan')}</th>
                      <th className="px-4 py-2 text-right">{t('Total')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {wp.budget_items.map((bi) => (
                      <tr key={bi.id}>
                        <td className="px-4 py-2 font-mono">{bi.account_code}</td>
                        <td className="px-4 py-2">{bi.description}</td>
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
          ))}
        </div>

        {canApprove && !isSubmissionClosed && (
          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Keputusan Review')}</CardTitle>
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
                    <Button onClick={handleApprove}>
                      <Check className="size-4" />
                      {t('Setujui RKAP')}
                    </Button>
                    <Button variant="destructive" onClick={() => setShowRevision(true)}>
                      <RotateCcw className="size-4" />
                      {t('Minta Revisi')}
                    </Button>
                  </div>
                </>
              ) : (
                <form onSubmit={handleReject} className="space-y-3">
                  <Label>{t('Alasan Revisi (Min. 10 karakter)')}</Label>
                  <textarea
                    rows={3}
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

        <div className="grid gap-6 lg:grid-cols-2">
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
                    {a.comments && <div className="text-muted-foreground mt-0.5">{a.comments}</div>}
                  </div>
                  <div className="text-right">
                    <Badge variant={a.action === 'approved' ? 'success' : 'destructive'}>{a.action}</Badge>
                    <div className="text-muted-foreground mt-0.5">{a.created_at}</div>
                  </div>
                </div>
              ))}
              {submission.approvals.length === 0 && (
                <div className="p-6 text-center text-xs text-muted-foreground">{t('Belum ada riwayat approval.')}</div>
              )}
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
              <form onSubmit={handleComment} className="flex gap-2">
                <input
                  value={newComment}
                  onChange={(e) => setNewComment(e.target.value)}
                  placeholder={t('Tulis komentar (min. 3 karakter)...')}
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
                    <p className="mt-1 text-foreground">{c.content}</p>
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>
        </div>
      </div>
    </AppLayout>
  );
}
