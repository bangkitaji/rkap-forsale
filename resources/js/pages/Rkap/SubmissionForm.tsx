import { useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
  AlertCircle,
  ArrowLeft,
  CalendarRange,
  Copy,
  Lock,
  Paperclip,
  Plus,
  Save,
  Send,
  Trash2,
  Upload,
} from 'lucide-react';
import type {
  ActivityBlockFormState,
  BudgetItemFormState,
  CoaOptionItem,
  WorkPlanCardFormState,
  WorkPlanOptionItem,
} from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatIdr } from '@/lib/currency';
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

interface SubmissionFormProps {
  submissionId: number | null;
  periodId: number | null;
  period: { id: number; title: string; year: number; status: string } | null;
  submissionStatus: string;
  submissionStatusLabel: string;
  notes: string;
  workPlans: WorkPlanCardFormState[];
  workPlanOptions: WorkPlanOptionItem[];
  coaOptions: CoaOptionItem[];
  satuanOptions: Array<{ id: number; name: string }>;
  pastPeriods: Array<{ id: number; year: number; title: string }>;
  monthLabels: Record<number, string>;
  prevData: Record<string, unknown>;
  isKepalaBiroUser: boolean;
  isSubmissionClosed: boolean;
  approvals: Array<{
    id: number;
    user_name: string;
    stage: string;
    action: string;
    comments: string | null;
    created_at: string | null;
  }>;
}

function emptyBudgetItem(): BudgetItemFormState {
  return {
    id: null,
    coa_id: null,
    is_coa_locked: false,
    locked_coa_id: null,
    account_code: '',
    description: '',
    coa_group_name: '',
    cashflow_group_name: '',
    cashflow_group_code: '',
    difference_group_name: '',
    difference_group_id: null,
    unit: '',
    quantity: 1,
    unit_2: '',
    quantity_2: null,
    unit_price: 0,
    remarks: '',
    monthly_distribution: {},
    distribution_months: [],
    cash_out_distribution: {},
    cash_out_months: [],
    realization_distribution: {},
    realization_months: [],
    flow_direction: 'OUT',
    is_gain: true,
  };
}

function emptyActivity(sortOrder: number): ActivityBlockFormState {
  return {
    id: null,
    _uid: `act_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
    activity_id: null,
    is_transfer_locked: false,
    description: '',
    output_target: '',
    unit: '',
    quantity: 1,
    sort_order: sortOrder,
    approval_status: 'pending',
    revision_notes: '',
    is_past_period_payment: false,
    past_period_id: null,
    uploaded_files: [],
    files_to_delete: [],
    budget_items: [emptyBudgetItem()],
  };
}

function itemLineTotal(bi: BudgetItemFormState, coaMap: Map<number, CoaOptionItem>): number {
  const qty2 = bi.unit_2 ? Number(bi.quantity_2 ?? 1) : 1;
  let total = Number(bi.quantity || 0) * qty2 * Number(bi.unit_price || 0);
  const coa = bi.coa_id ? coaMap.get(bi.coa_id) : undefined;
  if (coa?.is_forex && bi.is_gain) {
    total = -total;
  }
  return total;
}

export default function SubmissionForm({
  submissionId,
  periodId,
  period,
  submissionStatusLabel,
  notes: initialNotes,
  workPlans: initialWorkPlans,
  workPlanOptions,
  coaOptions,
  satuanOptions,
  pastPeriods,
  monthLabels,
  isKepalaBiroUser,
  isSubmissionClosed,
  approvals,
}: SubmissionFormProps) {
  const { t } = useTrans();

  const [notes, setNotes] = useState(initialNotes);
  const [workPlans, setWorkPlans] = useState<WorkPlanCardFormState[]>(initialWorkPlans);
  const [saving, setSaving] = useState(false);
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});

  const [distModal, setDistModal] = useState<{
    wpIdx: number;
    actIdx: number;
    biIdx: number;
    kind: 'monthly' | 'cash_out';
  } | null>(null);

  const coaMap = useMemo(() => new Map(coaOptions.map((c) => [c.id, c])), [coaOptions]);
  const allActivities = useMemo(
    () => workPlanOptions.flatMap((wp) => wp.activities),
    [workPlanOptions],
  );

  const grandTotal = useMemo(
    () =>
      workPlans.reduce(
        (s1, wp) =>
          s1 +
          wp.activities.reduce(
            (s2, act) =>
              s2 + act.budget_items.reduce((s3, bi) => s3 + itemLineTotal(bi, coaMap), 0),
            0,
          ),
        0,
      ),
    [workPlans, coaMap],
  );

  const updateWp = (wpIdx: number, updater: (wp: WorkPlanCardFormState) => WorkPlanCardFormState) => {
    setWorkPlans((prev) => prev.map((item, idx) => (idx === wpIdx ? updater(item) : item)));
  };

  const handleSelectWorkPlan = (wpIdx: number, wpIdStr: string) => {
    const newId = wpIdStr ? Number(wpIdStr) : null;
    if (newId && workPlans.some((w, idx) => idx !== wpIdx && w.work_plan_id === newId)) {
      return;
    }
    updateWp(wpIdx, (wp) => ({
      ...wp,
      work_plan_id: newId,
      activities: wp.activities.map((a) => ({
        ...a,
        activity_id: null,
        budget_items: [emptyBudgetItem()],
      })),
    }));
  };

  const handleSelectActivity = (wpIdx: number, actIdx: number, actIdStr: string) => {
    const newActId = actIdStr ? Number(actIdStr) : null;
    const actOption = newActId ? allActivities.find((a) => a.id === newActId) : undefined;

    updateWp(wpIdx, (wp) => {
      const nextWpId = !wp.work_plan_id && actOption ? actOption.work_plan_id : wp.work_plan_id;
      const activities = wp.activities.map((act, idx) => {
        if (idx !== actIdx) return act;
        if (!newActId || !actOption) {
          return { ...act, activity_id: null, budget_items: [emptyBudgetItem()] };
        }
        if (act.is_past_period_payment) {
          return { ...act, activity_id: newActId, budget_items: [emptyBudgetItem()] };
        }
        const mappedCoas = actOption.mapped_coa_ids
          .map((id) => coaMap.get(id))
          .filter((c): c is CoaOptionItem => Boolean(c));

        const items: BudgetItemFormState[] =
          mappedCoas.length > 0
            ? mappedCoas.map((c) => ({
                ...emptyBudgetItem(),
                coa_id: c.id,
                is_coa_locked: isKepalaBiroUser,
                locked_coa_id: isKepalaBiroUser ? c.id : null,
                account_code: c.code,
                description: c.title,
                coa_group_name: c.coa_group_name,
                cashflow_group_name: c.cashflow_group_name,
                cashflow_group_code: c.cashflow_group_code,
                difference_group_name: c.difference_groups.map((d) => d.name).join(', '),
                difference_group_id:
                  c.difference_groups.length === 1 ? c.difference_groups[0].id : null,
              }))
            : [emptyBudgetItem()];

        return { ...act, activity_id: newActId, budget_items: items };
      });
      return { ...wp, work_plan_id: nextWpId, activities };
    });
  };

  const handleSelectCoa = (wpIdx: number, actIdx: number, biIdx: number, coaIdStr: string) => {
    const newCoaId = coaIdStr ? Number(coaIdStr) : null;
    const coa = newCoaId ? coaMap.get(newCoaId) : undefined;
    updateWp(wpIdx, (wp) => ({
      ...wp,
      activities: wp.activities.map((act, aIdx) => {
        if (aIdx !== actIdx) return act;
        const current = act.budget_items[biIdx];
        if (
          isKepalaBiroUser &&
          current.is_coa_locked &&
          current.locked_coa_id &&
          newCoaId !== current.locked_coa_id
        ) {
          return act;
        }
        const actObj = act.activity_id ? allActivities.find((a) => a.id === act.activity_id) : undefined;
        const locked = Boolean(
          isKepalaBiroUser && newCoaId && actObj?.mapped_coa_ids.includes(newCoaId),
        );
        return {
          ...act,
          budget_items: act.budget_items.map((bi, bIdx) =>
            bIdx !== biIdx
              ? bi
              : {
                  ...bi,
                  coa_id: newCoaId,
                  is_coa_locked: locked,
                  locked_coa_id: locked ? newCoaId : null,
                  account_code: coa?.code ?? '',
                  description: coa?.title ?? '',
                  coa_group_name: coa?.coa_group_name ?? '',
                  cashflow_group_name: coa?.cashflow_group_name ?? '',
                  cashflow_group_code: coa?.cashflow_group_code ?? '',
                  difference_group_name: coa ? coa.difference_groups.map((d) => d.name).join(', ') : '',
                  difference_group_id:
                    coa && coa.difference_groups.length === 1 ? coa.difference_groups[0].id : null,
                },
          ),
        };
      }),
    }));
  };

  const handleFileUpload = async (wpIdx: number, actIdx: number, file: File) => {
    const fd = new FormData();
    fd.append('referenceFile', file);
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch('/rkap/submissions/upload-file', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
      body: fd,
    });
    if (!res.ok) return;
    const json = await res.json();
    if (!json.file) return;
    updateWp(wpIdx, (wp) => ({
      ...wp,
      activities: wp.activities.map((a, idx) =>
        idx === actIdx ? { ...a, uploaded_files: [...a.uploaded_files, json.file] } : a,
      ),
    }));
  };

  const submitForm = (endpoint: '/rkap/submissions/save-draft' | '/rkap/submissions/submit') => {
    if (!periodId) return;
    setSaving(true);
    setFormErrors({});
    router.post(
      endpoint,
      {
        submission_id: submissionId,
        period_id: periodId,
        notes,
        workPlans: JSON.parse(JSON.stringify(workPlans)),
      },
      {
        preserveScroll: true,
        onError: (errs) => setFormErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const activeBi = distModal
    ? workPlans[distModal.wpIdx]?.activities[distModal.actIdx]?.budget_items[distModal.biIdx]
    : null;
  const activeMonthsKey = distModal?.kind === 'cash_out' ? 'cash_out_months' : 'distribution_months';
  const activeDistKey =
    distModal?.kind === 'cash_out' ? 'cash_out_distribution' : 'monthly_distribution';

  return (
    <AppLayout
      title={submissionId ? t('Edit Pengajuan RKAP') : t('Buat Pengajuan RKAP')}
      breadcrumb={[
        { label: t('Pengajuan'), href: '/rkap/submissions' },
        { label: submissionId ? t('Edit') : t('Buat Baru') },
      ]}
    >
      <div className="space-y-6 pb-24">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight flex items-center gap-3">
              <span>{submissionId ? t('Edit Pengajuan RKAP') : t('Buat Pengajuan RKAP')}</span>
              <StatusBadge label={submissionStatusLabel} color="primary" />
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {period ? `${period.title} (${period.year})` : ''}
            </p>
          </div>
          <Button asChild variant="outline" size="sm">
            <Link href="/rkap/submissions">
              <ArrowLeft className="size-4" />
              {t('Kembali ke Daftar')}
            </Link>
          </Button>
        </div>

        {isSubmissionClosed && (
          <Alert variant="warning">
            <Lock className="size-4" />
            <AlertDescription>
              {t('Pengisian usulan RKAP sedang ditutup atau periode tidak berstatus Open.')}
            </AlertDescription>
          </Alert>
        )}

        {Object.keys(formErrors).length > 0 && (
          <Alert variant="destructive">
            <AlertCircle className="size-4" />
            <AlertDescription>
              <ul className="list-disc pl-4 space-y-0.5 text-xs">
                {Object.values(formErrors).map((msg, i) => (
                  <li key={i}>{msg}</li>
                ))}
              </ul>
            </AlertDescription>
          </Alert>
        )}

        <Card>
          <CardHeader className="py-3.5">
            <CardTitle className="text-base">{t('Catatan Pengajuan')}</CardTitle>
          </CardHeader>
          <CardContent>
            <textarea
              rows={2}
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder={t('Tambahkan catatan umum pengajuan (opsional)...')}
              className="w-full rounded-lg border border-border bg-card p-3 text-sm"
            />
          </CardContent>
        </Card>

        {workPlans.map((wp, wpIdx) => {
          const usedWpIds = workPlans.filter((_, i) => i !== wpIdx).map((w) => w.work_plan_id);
          return (
            <Card key={wp._uid}>
              <CardHeader className="bg-muted/40 border-b border-border py-3.5 flex flex-row flex-wrap items-center justify-between gap-3">
                <div className="flex-1 min-w-64">
                  <Label className="text-xs text-muted-foreground mb-1 block">
                    {t('Program Kerja')} #{wpIdx + 1}
                  </Label>
                  <select
                    value={wp.work_plan_id ?? ''}
                    onChange={(e) => handleSelectWorkPlan(wpIdx, e.target.value)}
                    className="flex h-9 w-full rounded-lg border border-border bg-card px-3 text-sm font-medium"
                  >
                    <option value="">-- {t('Pilih Program Kerja')} --</option>
                    {workPlanOptions
                      .filter((o) => !usedWpIds.includes(o.id) || o.id === wp.work_plan_id)
                      .map((o) => (
                        <option key={o.id} value={o.id}>
                          {o.code} — {o.title}
                        </option>
                      ))}
                  </select>
                </div>
                <div className="flex items-center gap-2">
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() =>
                      updateWp(wpIdx, (cur) => ({
                        ...cur,
                        activities: [...cur.activities, emptyActivity(cur.activities.length)],
                      }))
                    }
                  >
                    <Plus className="size-3.5" />
                    {t('Tambah Kegiatan')}
                  </Button>
                  {workPlans.length > 1 && (
                    <Button
                      type="button"
                      size="sm"
                      variant="ghost"
                      className="text-destructive"
                      onClick={() => setWorkPlans((prev) => prev.filter((_, i) => i !== wpIdx))}
                    >
                      <Trash2 className="size-3.5" />
                    </Button>
                  )}
                </div>
              </CardHeader>

              <CardContent className="p-4 space-y-6">
                {wp.activities.map((act, actIdx) => {
                  const lockedAct = act.is_transfer_locked || act.approval_status === 'approved';
                  const availActs = (
                    wp.work_plan_id
                      ? (workPlanOptions.find((o) => o.id === wp.work_plan_id)?.activities ?? [])
                      : allActivities
                  ).filter(
                    (a) =>
                      a.id === act.activity_id ||
                      !wp.activities.some((other, oi) => oi !== actIdx && other.activity_id === a.id),
                  );

                  const coaChoices = act.is_past_period_payment
                    ? coaOptions.filter((c) => c.is_past)
                    : coaOptions;

                  return (
                    <div key={act._uid} className="rounded-xl border border-border p-4 space-y-4">
                      <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="grid gap-3 flex-1 sm:grid-cols-2 lg:grid-cols-4">
                          <div className="sm:col-span-2">
                            <Label className="text-xs">{t('Kegiatan')}</Label>
                            <select
                              disabled={lockedAct}
                              value={act.activity_id ?? ''}
                              onChange={(e) => handleSelectActivity(wpIdx, actIdx, e.target.value)}
                              className="mt-1 flex h-9 w-full rounded-lg border border-border bg-card px-2.5 text-xs"
                            >
                              <option value="">-- {t('Pilih Kegiatan')} --</option>
                              {availActs.map((a) => (
                                <option key={a.id} value={a.id}>
                                  {a.code} — {a.title}
                                </option>
                              ))}
                            </select>
                          </div>
                          <div>
                            <Label className="text-xs">{t('Volume & Satuan')}</Label>
                            <div className="mt-1 flex gap-1.5">
                              <Input
                                type="number"
                                min={1}
                                disabled={lockedAct}
                                value={act.quantity}
                                onChange={(e) =>
                                  updateWp(wpIdx, (cur) => ({
                                    ...cur,
                                    activities: cur.activities.map((a, i) =>
                                      i === actIdx ? { ...a, quantity: Number(e.target.value) } : a,
                                    ),
                                  }))
                                }
                                className="h-9 w-20 text-xs"
                              />
                              <select
                                disabled={lockedAct}
                                value={act.unit}
                                onChange={(e) =>
                                  updateWp(wpIdx, (cur) => ({
                                    ...cur,
                                    activities: cur.activities.map((a, i) =>
                                      i === actIdx ? { ...a, unit: e.target.value } : a,
                                    ),
                                  }))
                                }
                                className="h-9 flex-1 rounded-lg border border-border bg-card px-2 text-xs"
                              >
                                <option value="">{t('Satuan')}</option>
                                {satuanOptions.map((s) => (
                                  <option key={s.id} value={s.name}>
                                    {s.name}
                                  </option>
                                ))}
                              </select>
                            </div>
                          </div>
                          <div className="flex items-end pb-1">
                            <label className="flex items-center gap-2 text-xs cursor-pointer">
                              <input
                                type="checkbox"
                                disabled={lockedAct}
                                checked={act.is_past_period_payment}
                                onChange={(e) =>
                                  updateWp(wpIdx, (cur) => ({
                                    ...cur,
                                    activities: cur.activities.map((a, i) =>
                                      i === actIdx
                                        ? {
                                            ...a,
                                            is_past_period_payment: e.target.checked,
                                            past_period_id: null,
                                            budget_items: [emptyBudgetItem()],
                                          }
                                        : a,
                                    ),
                                  }))
                                }
                              />
                              <span>{t('Pembayaran Periode Lalu')}</span>
                            </label>
                          </div>
                        </div>

                        {!lockedAct && (
                          <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                              updateWp(wpIdx, (cur) => ({
                                ...cur,
                                activities: cur.activities.filter((_, i) => i !== actIdx),
                              }))
                            }
                          >
                            <Trash2 className="size-3.5" />
                          </Button>
                        )}
                      </div>

                      {act.is_past_period_payment && (
                        <div className="max-w-xs">
                          <Label className="text-xs">{t('Periode Anggaran Lalu')}</Label>
                          <select
                            value={act.past_period_id ?? ''}
                            onChange={(e) =>
                              updateWp(wpIdx, (cur) => ({
                                ...cur,
                                activities: cur.activities.map((a, i) =>
                                  i === actIdx
                                    ? { ...a, past_period_id: e.target.value ? Number(e.target.value) : null }
                                    : a,
                                ),
                              }))
                            }
                            className="mt-1 flex h-9 w-full rounded-lg border border-border bg-card px-2.5 text-xs"
                          >
                            <option value="">-- {t('Pilih Periode')} --</option>
                            {pastPeriods.map((pp) => (
                              <option key={pp.id} value={pp.id}>
                                {pp.title} ({pp.year})
                              </option>
                            ))}
                          </select>
                        </div>
                      )}

                      {act.revision_notes && (
                        <Alert variant="warning">
                          <AlertDescription className="text-xs">
                            <strong>{t('Catatan Revisi:')}</strong> {act.revision_notes}
                          </AlertDescription>
                        </Alert>
                      )}

                      {/* Budget Items Table */}
                      <div className="overflow-x-auto rounded-lg border border-border">
                        <table className="w-full text-xs">
                          <thead>
                            <tr className="border-b border-border bg-muted/50 text-muted-foreground">
                              <th className="px-3 py-2 text-left min-w-52">{t('Akun COA')}</th>
                              <th className="px-3 py-2 text-left min-w-28">{t('Qty & Satuan')}</th>
                              <th className="px-3 py-2 text-right min-w-32">{t('Harga Satuan')}</th>
                              <th className="px-3 py-2 text-right min-w-32">{t('Total')}</th>
                              <th className="px-3 py-2 text-center">{t('Distribusi')}</th>
                              <th className="px-3 py-2 text-right">{t('Aksi')}</th>
                            </tr>
                          </thead>
                          <tbody className="divide-y divide-border">
                            {act.budget_items.map((bi, biIdx) => {
                              const coa = bi.coa_id ? coaMap.get(bi.coa_id) : undefined;
                              const lineTotal = itemLineTotal(bi, coaMap);
                              const distSum = Object.values(bi.monthly_distribution).reduce(
                                (a, b) => a + Number(b || 0),
                                0,
                              );
                              const distBalanced = Math.abs(Math.abs(lineTotal) - distSum) < 0.01 || lineTotal === 0;

                              return (
                                <tr key={biIdx}>
                                  <td className="px-3 py-2 space-y-1">
                                    <select
                                      disabled={lockedAct || (isKepalaBiroUser && bi.is_coa_locked)}
                                      value={bi.coa_id ?? ''}
                                      onChange={(e) => handleSelectCoa(wpIdx, actIdx, biIdx, e.target.value)}
                                      className="h-8 w-full rounded border border-border bg-card px-2 text-xs font-mono"
                                    >
                                      <option value="">-- {t('Pilih COA')} --</option>
                                      {coaChoices.map((c) => (
                                        <option key={c.id} value={c.id}>
                                          {c.code} — {c.title}
                                        </option>
                                      ))}
                                    </select>
                                    <Input
                                      placeholder={t('Keterangan / Remarks')}
                                      value={bi.remarks}
                                      onChange={(e) =>
                                        updateWp(wpIdx, (cur) => ({
                                          ...cur,
                                          activities: cur.activities.map((a, i) =>
                                            i === actIdx
                                              ? {
                                                  ...a,
                                                  budget_items: a.budget_items.map((b, j) =>
                                                    j === biIdx ? { ...b, remarks: e.target.value } : b,
                                                  ),
                                                }
                                              : a,
                                          ),
                                        }))
                                      }
                                      className="h-7 text-[11px]"
                                    />
                                    {coa?.is_forex && (
                                      <label className="inline-flex items-center gap-1.5 text-[11px]">
                                        <input
                                          type="checkbox"
                                          checked={bi.is_gain}
                                          onChange={(e) =>
                                            updateWp(wpIdx, (cur) => ({
                                              ...cur,
                                              activities: cur.activities.map((a, i) =>
                                                i === actIdx
                                                  ? {
                                                      ...a,
                                                      budget_items: a.budget_items.map((b, j) =>
                                                        j === biIdx ? { ...b, is_gain: e.target.checked } : b,
                                                      ),
                                                    }
                                                  : a,
                                              ),
                                            }))
                                          }
                                        />
                                        <span>Gain (Kurangi Biaya)</span>
                                      </label>
                                    )}
                                  </td>

                                  <td className="px-3 py-2 space-y-1">
                                    <div className="flex gap-1">
                                      <Input
                                        type="number"
                                        step="any"
                                        value={bi.quantity}
                                        onChange={(e) =>
                                          updateWp(wpIdx, (cur) => ({
                                            ...cur,
                                            activities: cur.activities.map((a, i) =>
                                              i === actIdx
                                                ? {
                                                    ...a,
                                                    budget_items: a.budget_items.map((b, j) =>
                                                      j === biIdx
                                                        ? { ...b, quantity: Number(e.target.value) }
                                                        : b,
                                                    ),
                                                  }
                                                : a,
                                            ),
                                          }))
                                        }
                                        className="h-8 w-16 text-xs"
                                      />
                                      <Input
                                        placeholder={t('Satuan')}
                                        value={bi.unit}
                                        onChange={(e) =>
                                          updateWp(wpIdx, (cur) => ({
                                            ...cur,
                                            activities: cur.activities.map((a, i) =>
                                              i === actIdx
                                                ? {
                                                    ...a,
                                                    budget_items: a.budget_items.map((b, j) =>
                                                      j === biIdx ? { ...b, unit: e.target.value } : b,
                                                    ),
                                                  }
                                                : a,
                                            ),
                                          }))
                                        }
                                        className="h-8 w-20 text-xs"
                                      />
                                    </div>
                                  </td>

                                  <td className="px-3 py-2 text-right">
                                    <Input
                                      type="number"
                                      value={bi.unit_price}
                                      onChange={(e) =>
                                        updateWp(wpIdx, (cur) => ({
                                          ...cur,
                                          activities: cur.activities.map((a, i) =>
                                            i === actIdx
                                              ? {
                                                  ...a,
                                                  budget_items: a.budget_items.map((b, j) =>
                                                    j === biIdx
                                                      ? { ...b, unit_price: Number(e.target.value) }
                                                      : b,
                                                  ),
                                                }
                                              : a,
                                          ),
                                        }))
                                      }
                                      className="h-8 text-xs font-mono text-right"
                                    />
                                  </td>

                                  <td className="px-3 py-2 text-right font-mono font-semibold">
                                    {formatIdr(lineTotal)}
                                  </td>

                                  <td className="px-3 py-2 text-center space-x-1">
                                    <Button
                                      type="button"
                                      size="sm"
                                      variant={distBalanced ? 'outline' : 'destructive'}
                                      onClick={() =>
                                        setDistModal({ wpIdx, actIdx, biIdx, kind: 'monthly' })
                                      }
                                    >
                                      <CalendarRange className="size-3.5" />
                                      {t('Bulan')} ({bi.distribution_months.length})
                                    </Button>
                                    <Button
                                      type="button"
                                      size="sm"
                                      variant="outline"
                                      onClick={() =>
                                        setDistModal({ wpIdx, actIdx, biIdx, kind: 'cash_out' })
                                      }
                                    >
                                      CO ({bi.cash_out_months.length})
                                    </Button>
                                  </td>

                                  <td className="px-3 py-2 text-right">
                                    <div className="inline-flex gap-1">
                                      <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                          updateWp(wpIdx, (cur) => ({
                                            ...cur,
                                            activities: cur.activities.map((a, i) =>
                                              i === actIdx
                                                ? {
                                                    ...a,
                                                    budget_items: [
                                                      ...a.budget_items.slice(0, biIdx + 1),
                                                      { ...emptyBudgetItem(), coa_id: bi.coa_id, account_code: bi.account_code, description: bi.description },
                                                      ...a.budget_items.slice(biIdx + 1),
                                                    ],
                                                  }
                                                : a,
                                            ),
                                          }))
                                        }
                                      >
                                        <Copy className="size-3.5" />
                                      </Button>
                                      {act.budget_items.length > 1 && (
                                        <Button
                                          type="button"
                                          size="sm"
                                          variant="ghost"
                                          className="text-destructive"
                                          onClick={() =>
                                            updateWp(wpIdx, (cur) => ({
                                              ...cur,
                                              activities: cur.activities.map((a, i) =>
                                                i === actIdx
                                                  ? {
                                                      ...a,
                                                      budget_items: a.budget_items.filter((_, j) => j !== biIdx),
                                                    }
                                                  : a,
                                              ),
                                            }))
                                          }
                                        >
                                          <Trash2 className="size-3.5" />
                                        </Button>
                                      )}
                                    </div>
                                  </td>
                                </tr>
                              );
                            })}
                          </tbody>
                        </table>
                      </div>

                      <div className="flex flex-wrap items-center justify-between gap-3">
                        <Button
                          type="button"
                          size="sm"
                          variant="outline"
                          disabled={lockedAct}
                          onClick={() =>
                            updateWp(wpIdx, (cur) => ({
                              ...cur,
                              activities: cur.activities.map((a, i) =>
                                i === actIdx
                                  ? { ...a, budget_items: [...a.budget_items, emptyBudgetItem()] }
                                  : a,
                              ),
                            }))
                          }
                        >
                          <Plus className="size-3.5" />
                          {t('Tambah Item Anggaran')}
                        </Button>

                        <div className="flex flex-wrap items-center gap-2 text-xs">
                          <label className="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 cursor-pointer hover:bg-muted/40">
                            <Upload className="size-3.5" />
                            <span>{t('Lampiran Referensi')}</span>
                            <input
                              type="file"
                              className="hidden"
                              onChange={(e) => {
                                const f = e.target.files?.[0];
                                if (f) handleFileUpload(wpIdx, actIdx, f);
                              }}
                            />
                          </label>
                          {act.uploaded_files.map((f, fIdx) => (
                            <Badge key={fIdx} variant="outline" className="gap-1.5">
                              <Paperclip className="size-3" />
                              {f.original_name}
                              <button
                                type="button"
                                className="text-destructive ml-1"
                                onClick={() =>
                                  updateWp(wpIdx, (cur) => ({
                                    ...cur,
                                    activities: cur.activities.map((a, i) =>
                                      i === actIdx
                                        ? {
                                            ...a,
                                            files_to_delete: f.id
                                              ? [...a.files_to_delete, f.id]
                                              : a.files_to_delete,
                                            uploaded_files: a.uploaded_files.filter((_, fi) => fi !== fIdx),
                                          }
                                        : a,
                                    ),
                                  }))
                                }
                              >
                                ×
                              </button>
                            </Badge>
                          ))}
                        </div>
                      </div>
                    </div>
                  );
                })}
              </CardContent>
            </Card>
          );
        })}

        <Button
          type="button"
          variant="outline"
          onClick={() =>
            setWorkPlans((prev) => [
              ...prev,
              {
                work_plan_id: null,
                _uid: `wp_${Date.now()}`,
                activities: [emptyActivity(0)],
              },
            ])
          }
        >
          <Plus className="size-4" />
          {t('Tambah Program Kerja')}
        </Button>

        {approvals.length > 0 && (
          <Card>
            <CardHeader className="py-3">
              <CardTitle className="text-base">{t('Riwayat Review')}</CardTitle>
            </CardHeader>
            <CardContent className="divide-y divide-border p-0">
              {approvals.map((a) => (
                <div key={a.id} className="px-5 py-2.5 flex justify-between text-xs">
                  <div>
                    <strong>{a.user_name}</strong>: {a.comments || a.action}
                  </div>
                  <div className="text-muted-foreground">{a.created_at}</div>
                </div>
              ))}
            </CardContent>
          </Card>
        )}
      </div>

      {/* Sticky Bottom Action Bar */}
      <div className="fixed bottom-0 inset-x-0 z-30 border-t border-border bg-card/95 backdrop-blur px-6 py-3">
        <div className="mx-auto max-w-7xl flex flex-wrap items-center justify-between gap-4">
          <div className="text-sm">
            {t('Grand Total Anggaran:')}{' '}
            <strong className="font-mono text-lg text-brand-primary">{formatIdr(grandTotal)}</strong>
          </div>
          <div className="flex items-center gap-2">
            <Button
              type="button"
              variant="outline"
              disabled={saving || isSubmissionClosed}
              onClick={() => submitForm('/rkap/submissions/save-draft')}
            >
              <Save className="size-4" />
              {t('Simpan Draf')}
            </Button>
            <Button
              type="button"
              disabled={saving || isSubmissionClosed}
              onClick={() => submitForm('/rkap/submissions/submit')}
            >
              <Send className="size-4" />
              {t('Ajukan untuk Review')}
            </Button>
          </div>
        </div>
      </div>

      {/* Monthly / Cash Out Distribution Modal */}
      <Dialog open={Boolean(distModal)} onOpenChange={(o) => !o && setDistModal(null)}>
        <DialogContent className="max-w-2xl">
          {distModal && activeBi && (
            <div className="space-y-4">
              <DialogHeader>
                <DialogTitle>
                  {distModal.kind === 'cash_out' ? t('Rencana Kas Keluar') : t('Distribusi Bulanan')} —{' '}
                  {activeBi.account_code || t('Item Anggaran')}
                </DialogTitle>
              </DialogHeader>
              <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                <span>
                  {t('Target Item:')}{' '}
                  <strong className="font-mono">{formatIdr(itemLineTotal(activeBi, coaMap))}</strong>
                </span>
                <div className="flex gap-2">
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      const allMonths = Array.from({ length: 12 }, (_, i) => i + 1);
                      updateWp(distModal.wpIdx, (cur) => ({
                        ...cur,
                        activities: cur.activities.map((a, ai) =>
                          ai !== distModal.actIdx
                            ? a
                            : {
                                ...a,
                                budget_items: a.budget_items.map((b, bi) =>
                                  bi !== distModal.biIdx
                                    ? b
                                    : { ...b, [activeMonthsKey]: allMonths },
                                ),
                              },
                        ),
                      }));
                    }}
                  >
                    {t('Pilih Semua Bulan')}
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      const selected =
                        activeBi[activeMonthsKey].length > 0
                          ? activeBi[activeMonthsKey]
                          : Array.from({ length: 12 }, (_, i) => i + 1);
                      const total = Math.abs(itemLineTotal(activeBi, coaMap));
                      const per = Math.floor(total / selected.length);
                      const rem = total - per * selected.length;
                      const dist: Record<number, number> = {};
                      selected.forEach((m, i) => {
                        dist[m] = per + (i === selected.length - 1 ? rem : 0);
                      });
                      updateWp(distModal.wpIdx, (cur) => ({
                        ...cur,
                        activities: cur.activities.map((a, ai) =>
                          ai !== distModal.actIdx
                            ? a
                            : {
                                ...a,
                                budget_items: a.budget_items.map((b, bi) =>
                                  bi !== distModal.biIdx
                                    ? b
                                    : { ...b, [activeMonthsKey]: selected, [activeDistKey]: dist },
                                ),
                              },
                        ),
                      }));
                    }}
                  >
                    {t('Bagi Rata')}
                  </Button>
                </div>
              </div>

              <div className="grid grid-cols-3 gap-2.5">
                {Array.from({ length: 12 }, (_, idx) => idx + 1).map((m) => {
                  const checked = activeBi[activeMonthsKey].includes(m);
                  const val = activeBi[activeDistKey][m] ?? 0;
                  return (
                    <div key={m} className="rounded-lg border border-border p-2 space-y-1">
                      <label className="flex items-center gap-1.5 text-xs font-semibold cursor-pointer">
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={(e) => {
                            const nextMonths = e.target.checked
                              ? [...activeBi[activeMonthsKey], m]
                              : activeBi[activeMonthsKey].filter((x) => x !== m);
                            const nextDist = { ...activeBi[activeDistKey] };
                            if (!e.target.checked) delete nextDist[m];
                            updateWp(distModal.wpIdx, (cur) => ({
                              ...cur,
                              activities: cur.activities.map((a, ai) =>
                                ai !== distModal.actIdx
                                  ? a
                                  : {
                                      ...a,
                                      budget_items: a.budget_items.map((b, bi) =>
                                        bi !== distModal.biIdx
                                          ? b
                                          : { ...b, [activeMonthsKey]: nextMonths, [activeDistKey]: nextDist },
                                      ),
                                    },
                              ),
                            }));
                          }}
                        />
                        {monthLabels[m] ?? m}
                      </label>
                      <Input
                        type="number"
                        disabled={!checked}
                        value={val}
                        onChange={(e) => {
                          const nextDist = { ...activeBi[activeDistKey], [m]: Number(e.target.value) };
                          updateWp(distModal.wpIdx, (cur) => ({
                            ...cur,
                            activities: cur.activities.map((a, ai) =>
                              ai !== distModal.actIdx
                                ? a
                                : {
                                    ...a,
                                    budget_items: a.budget_items.map((b, bi) =>
                                      bi !== distModal.biIdx
                                        ? b
                                        : { ...b, [activeDistKey]: nextDist },
                                    ),
                                  },
                            ),
                          }));
                        }}
                        className="h-8 text-xs font-mono"
                      />
                    </div>
                  );
                })}
              </div>

              <DialogFooter>
                <Button type="button" onClick={() => setDistModal(null)}>
                  {t('Selesai')}
                </Button>
              </DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
