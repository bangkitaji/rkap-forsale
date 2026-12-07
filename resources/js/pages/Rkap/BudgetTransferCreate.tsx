import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckSquare, Lock, Send } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface BudgetTransferCreateProps {
  hasBureau: boolean;
  periods: Array<{ id: number; year: number; title: string; status: string }>;
  selectedPeriodId: number | null;
  targetBureaus: Array<{
    id: number;
    code: string;
    name: string;
    department_name: string;
    is_cross_department: boolean;
  }>;
  workPlans: Array<{
    id: number;
    program_code: string;
    program_name: string;
    is_locked: boolean;
    budget_items: Array<{
      id: number;
      account_code: string;
      description: string;
      total_price: number;
      is_pending: boolean;
    }>;
  }>;
  isSubmissionClosed: boolean;
}

export default function BudgetTransferCreate({
  hasBureau,
  periods,
  selectedPeriodId,
  targetBureaus,
  workPlans,
  isSubmissionClosed,
}: BudgetTransferCreateProps) {
  const { t } = useTrans();
  const { lvl2, lvl3 } = useOrgLabels();

  const [targetBureauId, setTargetBureauId] = useState<string>('');
  const [notes, setNotes] = useState('');
  const [selected, setSelected] = useState<Record<number, boolean>>({});
  const [amounts, setAmounts] = useState<Record<number, number>>({});
  const [submitting, setSubmitting] = useState(false);

  const selectedBureau = targetBureaus.find((b) => String(b.id) === targetBureauId);

  const toggleItem = (id: number, defaultVal: number) => {
    setSelected((prev) => ({ ...prev, [id]: !prev[id] }));
    setAmounts((prev) => ({ ...prev, [id]: prev[id] || defaultVal }));
  };

  const selectAllFull = () => {
    const nextSel: Record<number, boolean> = {};
    const nextAmt: Record<number, number> = {};
    for (const wp of workPlans) {
      if (wp.is_locked) continue;
      for (const bi of wp.budget_items) {
        if (bi.is_pending) continue;
        nextSel[bi.id] = true;
        nextAmt[bi.id] = bi.total_price;
      }
    }
    setSelected(nextSel);
    setAmounts((prev) => ({ ...prev, ...nextAmt }));
  };

  const totalSelectedAmount = Object.entries(selected)
    .filter(([, ok]) => ok)
    .reduce((sum, [id]) => sum + Number(amounts[Number(id)] || 0), 0);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const items = Object.entries(selected)
      .filter(([, ok]) => ok)
      .map(([id]) => ({
        budget_item_id: Number(id),
        amount_transferred: Number(amounts[Number(id)] || 0),
      }));

    if (!selectedPeriodId || !targetBureauId || items.length === 0) return;
    setSubmitting(true);
    router.post(
      '/rkap/budget-transfers',
      {
        period_id: selectedPeriodId,
        target_bureau_id: Number(targetBureauId),
        notes,
        items,
      },
      { onFinish: () => setSubmitting(false) },
    );
  };

  return (
    <AppLayout
      title={t('Ajukan Transfer Budget')}
      breadcrumb={[
        { label: t('Transfer Budget'), href: '/rkap/budget-transfers' },
        { label: t('Buat Baru') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex items-center justify-between gap-4">
          <h1 className="text-2xl font-bold tracking-tight">{t('Ajukan Transfer Budget')}</h1>
          <Button asChild variant="outline" size="sm">
            <Link href="/rkap/budget-transfers">
              <ArrowLeft className="size-4" />
              {t('Kembali')}
            </Link>
          </Button>
        </div>

        {(!hasBureau || isSubmissionClosed) && (
          <Alert variant="warning">
            <Lock className="size-4" />
            <AlertDescription>
              {!hasBureau
                ? t('Anda harus terasosiasi dengan :unit untuk mengajukan transfer budget.', { unit: lvl3 })
                : t('Pengisian RKAP sedang ditutup atau periode tidak berstatus Open.')}
            </AlertDescription>
          </Alert>
        )}

        <form onSubmit={handleSubmit} className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Informasi Transfer')}</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-2">
              <div className="space-y-1.5">
                <Label>{t('Periode RKAP (Approved)')}</Label>
                <select
                  value={selectedPeriodId ?? ''}
                  onChange={(e) =>
                    router.get('/rkap/budget-transfers/create', { period_id: e.target.value })
                  }
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  {periods.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.title} ({p.year})
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <Label>{t(':unit Penerima', { unit: lvl3 })}</Label>
                <select
                  value={targetBureauId}
                  onChange={(e) => setTargetBureauId(e.target.value)}
                  required
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  <option value="">-- {t('Pilih :unit Tujuan', { unit: lvl3 })} --</option>
                  {targetBureaus.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.code} — {b.name} ({b.department_name})
                    </option>
                  ))}
                </select>
                {selectedBureau && (
                  <div className="pt-1">
                    <Badge variant={selectedBureau.is_cross_department ? 'warning' : 'secondary'}>
                      {selectedBureau.is_cross_department
                        ? t('Transfer Antar :unit (4 tahap approval)', { unit: lvl2 })
                        : t('Transfer Intra :unit (approval :sub tujuan)', { unit: lvl2, sub: lvl3.toLowerCase() })}
                    </Badge>
                  </div>
                )}
              </div>

              <div className="space-y-1.5 md:col-span-2">
                <Label>{t('Catatan / Alasan Transfer')}</Label>
                <Input value={notes} onChange={(e) => setNotes(e.target.value)} />
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <CardTitle className="text-base">{t('Pilih Item Anggaran untuk Ditransfer')}</CardTitle>
              <Button type="button" size="sm" variant="outline" onClick={selectAllFull}>
                <CheckSquare className="size-3.5" />
                {t('Pilih Semua Full Budget')}
              </Button>
            </CardHeader>
            <CardContent className="space-y-4">
              {workPlans.map((wp) => (
                <div key={wp.id} className="rounded-xl border border-border overflow-hidden">
                  <div className="bg-muted/40 px-4 py-2.5 text-xs font-semibold flex items-center justify-between">
                    <span>
                      {wp.program_code} — {wp.program_name}
                    </span>
                    {wp.is_locked && <Badge variant="warning">{t('Sedang Transfer')}</Badge>}
                  </div>
                  <table className="w-full text-xs">
                    <tbody className="divide-y divide-border">
                      {wp.budget_items.map((bi) => (
                        <tr key={bi.id}>
                          <td className="px-4 py-2.5 w-10">
                            <input
                              type="checkbox"
                              disabled={bi.is_pending}
                              checked={Boolean(selected[bi.id])}
                              onChange={() => toggleItem(bi.id, bi.total_price)}
                              className="size-4 rounded border-border"
                            />
                          </td>
                          <td className="px-4 py-2.5">
                            <div className="font-mono font-semibold">{bi.account_code}</div>
                            <div className="text-muted-foreground">{bi.description}</div>
                          </td>
                          <td className="px-4 py-2.5 text-right font-mono">
                            {formatIdr(bi.total_price)}
                          </td>
                          <td className="px-4 py-2.5 w-48">
                            <Input
                              type="number"
                              disabled={!selected[bi.id] || bi.is_pending}
                              max={bi.total_price}
                              value={amounts[bi.id] ?? ''}
                              onChange={(e) =>
                                setAmounts((prev) => ({ ...prev, [bi.id]: Number(e.target.value) }))
                              }
                              className="h-8 text-xs font-mono text-right"
                            />
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ))}

              <div className="flex flex-wrap items-center justify-between gap-4 pt-4 border-t border-border">
                <div className="text-sm">
                  {t('Total Nominal Transfer:')}{' '}
                  <strong className="font-mono text-brand-primary">{formatIdr(totalSelectedAmount)}</strong>
                </div>
                <Button
                  type="submit"
                  disabled={isSubmissionClosed || submitting || totalSelectedAmount <= 0 || !targetBureauId}
                >
                  <Send className="size-4" />
                  {submitting ? t('Mengirim...') : t('Ajukan Transfer Budget')}
                </Button>
              </div>
            </CardContent>
          </Card>
        </form>
      </div>
    </AppLayout>
  );
}
