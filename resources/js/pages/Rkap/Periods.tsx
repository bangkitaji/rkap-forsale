import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Calendar, CheckCircle2, Copy, Lock, Pencil, Plus, Trash2, Unlock } from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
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

interface PeriodRow {
  id: number;
  year: number;
  title: string;
  description: string | null;
  status: 'draft' | 'open' | 'closed' | 'finalized';
  submission_start: string | null;
  submission_end: string | null;
  submissions_count: number;
}

interface PeriodsProps {
  periods: PeriodRow[];
  defaultYear: number;
}

const STATUS_BADGE: Record<string, { label: string; variant: 'secondary' | 'success' | 'warning' | 'default' }> = {
  draft: { label: 'Draf', variant: 'secondary' },
  open: { label: 'Open', variant: 'success' },
  closed: { label: 'Closed', variant: 'warning' },
  finalized: { label: 'Finalized', variant: 'default' },
};

export default function Periods({ periods, defaultYear }: PeriodsProps) {
  const { auth } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const isAdmin = auth.user?.flags.is_admin ?? false;

  const [modalOpen, setModalOpen] = useState(false);
  const [bulkOpen, setBulkOpen] = useState(false);
  const [targetPeriodId, setTargetPeriodId] = useState<number | null>(null);
  const [sourcePeriodId, setSourcePeriodId] = useState<number | ''>('');

  const form = useForm<{
    id: number | null;
    year: number;
    title: string;
    description: string;
    status: 'draft' | 'open' | 'closed' | 'finalized';
    submission_start: string;
    submission_end: string;
  }>({
    id: null,
    year: defaultYear,
    title: '',
    description: '',
    status: 'draft',
    submission_start: '',
    submission_end: '',
  });

  const openCreate = () => {
    form.setData({
      id: null,
      year: defaultYear,
      title: `RKAP ${defaultYear}`,
      description: '',
      status: 'draft',
      submission_start: '',
      submission_end: '',
    });
    form.clearErrors();
    setModalOpen(true);
  };

  const openEdit = (p: PeriodRow) => {
    form.setData({
      id: p.id,
      year: p.year,
      title: p.title,
      description: p.description ?? '',
      status: p.status,
      submission_start: p.submission_start ?? '',
      submission_end: p.submission_end ?? '',
    });
    form.clearErrors();
    setModalOpen(true);
  };

  const submitForm = (e: React.FormEvent) => {
    e.preventDefault();
    form.post('/rkap/periods', {
      preserveScroll: true,
      onSuccess: () => setModalOpen(false),
    });
  };

  const changeStatus = (id: number, status: 'open' | 'closed' | 'finalized') => {
    router.patch(`/rkap/periods/${id}/status`, { status }, { preserveScroll: true });
  };

  const handleDelete = (p: PeriodRow) => {
    if (!window.confirm(`${t('Hapus periode')} "${p.title}"?`)) return;
    router.delete(`/rkap/periods/${p.id}`, { preserveScroll: true });
  };

  const handleBulkDuplicate = (e: React.FormEvent) => {
    e.preventDefault();
    if (!targetPeriodId || !sourcePeriodId) return;
    router.post(
      '/rkap/periods/bulk-duplicate',
      { source_period_id: sourcePeriodId, target_period_id: targetPeriodId },
      { preserveScroll: true, onSuccess: () => setBulkOpen(false) },
    );
  };

  return (
    <AppLayout
      title={t('Periode RKAP')}
      breadcrumb={[{ label: t('Pengaturan') }, { label: t('Periode RKAP') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Manajemen Periode RKAP')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Kelola tahun anggaran, jadwal pengisian, status periode, dan duplikasi massal')}
            </p>
          </div>
          <Button onClick={openCreate}>
            <Plus className="size-4" />
            {t('Tambah Periode')}
          </Button>
        </div>

        <Card>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                    <th className="px-4 py-3 text-left font-semibold">{t('Tahun')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t('Judul Periode')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t('Jadwal Pengisian')}</th>
                    <th className="px-4 py-3 text-center font-semibold">{t('Pengajuan')}</th>
                    <th className="px-4 py-3 text-center font-semibold">{t('Status')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Aksi')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {periods.map((p) => {
                    const badge = STATUS_BADGE[p.status] ?? { label: p.status, variant: 'secondary' as const };
                    return (
                      <tr key={p.id} className="hover:bg-muted/30">
                        <td className="px-4 py-3 font-mono font-bold">{p.year}</td>
                        <td className="px-4 py-3">
                          <div className="font-medium text-foreground">{p.title}</div>
                          {p.description && <div className="text-xs text-muted-foreground">{p.description}</div>}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted-foreground">
                          <span className="inline-flex items-center gap-1">
                            <Calendar className="size-3.5" />
                            {p.submission_start || '-'} s/d {p.submission_end || '-'}
                          </span>
                        </td>
                        <td className="px-4 py-3 text-center font-mono">{p.submissions_count}</td>
                        <td className="px-4 py-3 text-center">
                          <Badge variant={badge.variant}>{badge.label}</Badge>
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex items-center gap-1">
                            {p.status !== 'open' && (
                              <Button size="sm" variant="outline" onClick={() => changeStatus(p.id, 'open')} title={t('Buka Periode')}>
                                <Unlock className="size-3.5" />
                              </Button>
                            )}
                            {p.status === 'open' && (
                              <Button size="sm" variant="outline" onClick={() => changeStatus(p.id, 'closed')} title={t('Tutup Periode')}>
                                <Lock className="size-3.5" />
                              </Button>
                            )}
                            {p.status !== 'finalized' && (
                              <Button size="sm" variant="outline" onClick={() => changeStatus(p.id, 'finalized')} title={t('Finalisasi')}>
                                <CheckCircle2 className="size-3.5" />
                              </Button>
                            )}
                            {isAdmin && p.status === 'open' && (
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                  setTargetPeriodId(p.id);
                                  setSourcePeriodId('');
                                  setBulkOpen(true);
                                }}
                                title={t('Duplikasi Massal ke Periode Ini')}
                              >
                                <Copy className="size-3.5" />
                              </Button>
                            )}
                            <Button size="sm" variant="ghost" onClick={() => openEdit(p)}>
                              <Pencil className="size-3.5" />
                            </Button>
                            <Button size="sm" variant="ghost" className="text-destructive" onClick={() => handleDelete(p)}>
                              <Trash2 className="size-3.5" />
                            </Button>
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                  {periods.length === 0 && (
                    <tr>
                      <td colSpan={6} className="px-4 py-12 text-center text-muted-foreground">
                        {t('Belum ada periode RKAP.')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <form onSubmit={submitForm} className="space-y-4">
            <DialogHeader>
              <DialogTitle>{form.data.id ? t('Edit Periode RKAP') : t('Tambah Periode RKAP')}</DialogTitle>
            </DialogHeader>
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-1.5">
                <Label>{t('Tahun')}</Label>
                <Input
                  type="number"
                  value={form.data.year}
                  onChange={(e) => form.setData('year', Number(e.target.value))}
                  required
                />
              </div>
              <div className="space-y-1.5">
                <Label>{t('Status')}</Label>
                <select
                  value={form.data.status}
                  onChange={(e) => form.setData('status', e.target.value as PeriodRow['status'])}
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  <option value="draft">Draft</option>
                  <option value="open">Open</option>
                  <option value="closed">Closed</option>
                  <option value="finalized">Finalized</option>
                </select>
              </div>
            </div>
            <div className="space-y-1.5">
              <Label>{t('Judul Periode')}</Label>
              <Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-1.5">
                <Label>{t('Tanggal Mulai Pengajuan')}</Label>
                <Input
                  type="date"
                  value={form.data.submission_start}
                  onChange={(e) => form.setData('submission_start', e.target.value)}
                />
              </div>
              <div className="space-y-1.5">
                <Label>{t('Tanggal Berakhir')}</Label>
                <Input
                  type="date"
                  value={form.data.submission_end}
                  onChange={(e) => form.setData('submission_end', e.target.value)}
                />
              </div>
            </div>
            <div className="space-y-1.5">
              <Label>{t('Deskripsi')}</Label>
              <Input value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setModalOpen(false)}>
                {t('Batal')}
              </Button>
              <Button type="submit" disabled={form.processing}>
                {t('Simpan')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={bulkOpen} onOpenChange={setBulkOpen}>
        <DialogContent>
          <form onSubmit={handleBulkDuplicate} className="space-y-4">
            <DialogHeader>
              <DialogTitle>{t('Duplikasi Massal Pengajuan')}</DialogTitle>
              <DialogDescription>
                {t('Salin seluruh pengajuan disetujui dari periode sumber ke periode target yang dipilih.')}
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-1.5">
              <Label>{t('Periode Sumber')}</Label>
              <select
                value={sourcePeriodId}
                onChange={(e) => setSourcePeriodId(e.target.value ? Number(e.target.value) : '')}
                required
                className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
              >
                <option value="">-- {t('Pilih Periode Sumber')} --</option>
                {periods
                  .filter((p) => p.id !== targetPeriodId)
                  .map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.title} ({p.year})
                    </option>
                  ))}
              </select>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setBulkOpen(false)}>
                {t('Batal')}
              </Button>
              <Button type="submit" disabled={!sourcePeriodId}>
                {t('Jalankan Duplikasi')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
