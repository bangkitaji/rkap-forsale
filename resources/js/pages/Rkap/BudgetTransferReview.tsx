import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Trash2, XCircle } from 'lucide-react';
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

interface BudgetTransferReviewProps {
  isSubmissionClosed: boolean;
  canReview: boolean;
  isAdmin: boolean;
  transfer: {
    id: number;
    period_title: string;
    source_bureau_name: string;
    source_department_name: string;
    target_bureau_name: string;
    target_department_name: string;
    requester_name: string;
    total_amount: number;
    status: string;
    status_label: string;
    status_color: string;
    is_cross_department: boolean;
    notes: string | null;
    review_notes: string | null;
    created_at: string | null;
    items: Array<{
      id: number;
      budget_item_id: number | null;
      program_code: string;
      program_name: string;
      account_code: string;
      description: string;
      amount_transferred: number;
      remaining_source_budget: number | null;
      can_cleanup_zero: boolean;
    }>;
    approvals: Array<{
      id: number;
      user_name: string;
      role: string;
      action: string;
      notes: string | null;
      created_at: string | null;
    }>;
  };
}

export default function BudgetTransferReview({
  isSubmissionClosed,
  canReview,
  isAdmin,
  transfer,
}: BudgetTransferReviewProps) {
  const { t } = useTrans();
  const { lvl2, lvl3 } = useOrgLabels();
  const [reviewNotes, setReviewNotes] = useState('');
  const [processing, setProcessing] = useState(false);

  const act = (action: 'approve' | 'reject') => {
    setProcessing(true);
    router.post(
      `/rkap/budget-transfers/${transfer.id}/${action}`,
      { reviewNotes },
      { onFinish: () => setProcessing(false) },
    );
  };

  return (
    <AppLayout
      title={t('Review Transfer Budget')}
      breadcrumb={[
        { label: t('Transfer Budget'), href: '/rkap/budget-transfers' },
        { label: `#${transfer.id}` },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight flex items-center gap-3">
              <span>{t('Detail Transfer Budget')} #{transfer.id}</span>
              <StatusBadge label={transfer.status_label} color={transfer.status_color} />
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {transfer.period_title} • {t('Diajukan oleh')} {transfer.requester_name} ({transfer.created_at})
            </p>
          </div>
          <Button asChild variant="outline" size="sm">
            <Link href="/rkap/budget-transfers">
              <ArrowLeft className="size-4" />
              {t('Kembali')}
            </Link>
          </Button>
        </div>

        {isSubmissionClosed && canReview && (
          <Alert variant="warning">
            <AlertDescription>
              {t('Pengisian RKAP sedang ditutup atau periode tidak berstatus Open.')}
            </AlertDescription>
          </Alert>
        )}

        <div className="grid gap-6 lg:grid-cols-3">
          <Card className="lg:col-span-2 space-y-0">
            <CardHeader>
              <CardTitle className="text-base">{t('Informasi Pengirim & Penerima')}</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4 sm:grid-cols-2 text-sm">
              <div className="rounded-lg border border-border p-3.5">
                <div className="text-xs text-muted-foreground">{t(':unit Asal', { unit: lvl3 })}</div>
                <div className="font-semibold mt-0.5">{transfer.source_bureau_name}</div>
                <div className="text-xs text-muted-foreground">{transfer.source_department_name}</div>
              </div>
              <div className="rounded-lg border border-border p-3.5">
                <div className="text-xs text-muted-foreground">{t(':unit Penerima', { unit: lvl3 })}</div>
                <div className="font-semibold mt-0.5">{transfer.target_bureau_name}</div>
                <div className="text-xs text-muted-foreground">{transfer.target_department_name}</div>
              </div>
              {transfer.notes && (
                <div className="sm:col-span-2 text-xs text-muted-foreground">
                  <strong>{t('Catatan Pengusul:')}</strong> {transfer.notes}
                </div>
              )}
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Total Nilai Transfer')}</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold font-mono text-brand-primary">
                {formatIdr(transfer.total_amount)}
              </div>
              <div className="mt-2">
                <Badge variant={transfer.is_cross_department ? 'warning' : 'secondary'}>
                  {transfer.is_cross_department ? t('Antar :unit', { unit: lvl2 }) : t('Intra :unit', { unit: lvl2 })}
                </Badge>
              </div>
            </CardContent>
          </Card>
        </div>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">{t('Daftar Item Anggaran Ditransfer')}</CardTitle>
          </CardHeader>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                    <th className="px-4 py-2.5 text-left">{t('Kegiatan')}</th>
                    <th className="px-4 py-2.5 text-left">{t('COA / Uraian')}</th>
                    <th className="px-4 py-2.5 text-right">{t('Nominal Transfer')}</th>
                    {isAdmin && <th className="px-4 py-2.5 text-right">{t('Aksi Admin')}</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {transfer.items.map((item) => (
                    <tr key={item.id}>
                      <td className="px-4 py-2.5 text-xs">
                        <div className="font-semibold">{item.program_name}</div>
                        <div className="text-muted-foreground font-mono">{item.program_code}</div>
                      </td>
                      <td className="px-4 py-2.5 text-xs">
                        <div className="font-mono font-semibold">{item.account_code}</div>
                        <div>{item.description}</div>
                      </td>
                      <td className="px-4 py-2.5 text-right font-mono font-semibold">
                        {formatIdr(item.amount_transferred)}
                      </td>
                      {isAdmin && (
                        <td className="px-4 py-2.5 text-right">
                          {item.can_cleanup_zero && item.budget_item_id && (
                            <Button
                              size="sm"
                              variant="outline"
                              className="text-destructive"
                              onClick={() => {
                                if (window.confirm(t('Hapus item ber-budget Rp 0 di :unit Asal?', { unit: lvl3 }))) {
                                  router.delete(`/rkap/budget-transfers/items/${item.budget_item_id}`);
                                }
                              }}
                            >
                              <Trash2 className="size-3.5" />
                              {t('Bersihkan Rp 0')}
                            </Button>
                          )}
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>

        {transfer.approvals.length > 0 && (
          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Riwayat Persetujuan')}</CardTitle>
            </CardHeader>
            <CardContent className="divide-y divide-border p-0">
              {transfer.approvals.map((a) => (
                <div key={a.id} className="px-5 py-3 flex items-center justify-between text-xs">
                  <div>
                    <div className="font-semibold">{a.user_name} ({a.role})</div>
                    {a.notes && <div className="text-muted-foreground mt-0.5">{a.notes}</div>}
                  </div>
                  <div className="text-right">
                    <Badge variant={a.action === 'approved' ? 'success' : 'destructive'}>{a.action}</Badge>
                    <div className="text-muted-foreground mt-0.5">{a.created_at}</div>
                  </div>
                </div>
              ))}
            </CardContent>
          </Card>
        )}

        {canReview && !isSubmissionClosed && (
          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Tindakan Review')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="space-y-1.5">
                <Label>{t('Catatan Review (Opsional)')}</Label>
                <textarea
                  rows={3}
                  value={reviewNotes}
                  onChange={(e) => setReviewNotes(e.target.value)}
                  className="w-full rounded-lg border border-border bg-card p-3 text-sm"
                />
              </div>
              <div className="flex flex-wrap gap-3">
                <Button disabled={processing} onClick={() => act('approve')}>
                  <Check className="size-4" />
                  {t('Setujui Transfer')}
                </Button>
                <Button variant="destructive" disabled={processing} onClick={() => act('reject')}>
                  <XCircle className="size-4" />
                  {t('Tolak Transfer')}
                </Button>
              </div>
            </CardContent>
          </Card>
        )}
      </div>
    </AppLayout>
  );
}
