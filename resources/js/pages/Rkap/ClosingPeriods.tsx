import { useForm } from '@inertiajs/react';
import { CalendarClock, Save } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface ClosingMonthRow {
  month: number;
  name: string;
  closing_date: string;
  is_closed: boolean;
  statusLabel: string;
}

interface ClosingPeriodsProps {
  closingDay: number;
  allowProjectionExceedBudget: boolean;
  projectionStatus: 'open' | 'closed';
  submissionStatus: 'open' | 'closed';
  currentYear: number;
  monthData: ClosingMonthRow[];
}

export default function ClosingPeriods({
  closingDay,
  allowProjectionExceedBudget,
  projectionStatus,
  submissionStatus,
  currentYear,
  monthData,
}: ClosingPeriodsProps) {
  const { t } = useTrans();

  const form = useForm({
    closingDay,
    allowProjectionExceedBudget,
    projectionStatus,
    submissionStatus,
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    form.put('/rkap/closing-periods', { preserveScroll: true });
  };

  return (
    <AppLayout
      title={t('Closing Periode')}
      breadcrumb={[{ label: t('Pengaturan') }, { label: t('Closing Periode') }]}
    >
      <div className="space-y-6">
        <div>
          <h1 className="text-2xl font-bold tracking-tight">{t('Pengaturan Closing Periode')}</h1>
          <p className="text-sm text-muted-foreground mt-0.5">
            {t('Atur tanggal cut-off bulanan realisasi, kontrol status proyeksi, dan status pengisian RKAP')}
          </p>
        </div>

        <div className="grid gap-6 lg:grid-cols-12">
          <Card className="lg:col-span-5">
            <CardHeader>
              <CardTitle>{t('Parameter Kebijakan')}</CardTitle>
              <CardDescription>{t('Berlaku global untuk seluruh periode aktif')}</CardDescription>
            </CardHeader>
            <CardContent>
              <form onSubmit={handleSubmit} className="space-y-4">
                <div className="space-y-1.5">
                  <Label>{t('Tanggal Closing Bulanan (1–31)')}</Label>
                  <Input
                    type="number"
                    min={1}
                    max={31}
                    value={form.data.closingDay}
                    onChange={(e) => form.setData('closingDay', Number(e.target.value))}
                  />
                  {form.errors.closingDay && (
                    <p className="text-xs text-destructive">{form.errors.closingDay}</p>
                  )}
                </div>

                <div className="space-y-1.5">
                  <Label>{t('Status Pengisian Usulan RKAP')}</Label>
                  <select
                    value={form.data.submissionStatus}
                    onChange={(e) => form.setData('submissionStatus', e.target.value as 'open' | 'closed')}
                    className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                  >
                    <option value="open">Open ({t('Dibuka')})</option>
                    <option value="closed">Closed ({t('Ditutup')})</option>
                  </select>
                </div>

                <div className="space-y-1.5">
                  <Label>{t('Status Penginputan Proyeksi')}</Label>
                  <select
                    value={form.data.projectionStatus}
                    onChange={(e) => form.setData('projectionStatus', e.target.value as 'open' | 'closed')}
                    className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                  >
                    <option value="open">Open ({t('Dibuka')})</option>
                    <option value="closed">Closed ({t('Ditutup')})</option>
                  </select>
                </div>

                <label className="flex items-start gap-2.5 rounded-lg border border-border p-3 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={form.data.allowProjectionExceedBudget}
                    onChange={(e) => form.setData('allowProjectionExceedBudget', e.target.checked)}
                    className="mt-1 size-4 rounded border-border"
                  />
                  <div className="text-xs">
                    <div className="font-semibold text-foreground">{t('Izinkan Proyeksi Melebihi Budget')}</div>
                    <div className="text-muted-foreground">
                      {t('Jika aktif, input proyeksi tidak dibatasi total anggaran RKAP yang disetujui')}
                    </div>
                  </div>
                </label>

                <Button type="submit" disabled={form.processing} className="w-full">
                  <Save className="size-4" />
                  {t('Simpan Pengaturan')}
                </Button>
              </form>
            </CardContent>
          </Card>

          <Card className="lg:col-span-7">
            <CardHeader>
              <div className="flex items-center justify-between">
                <div>
                  <CardTitle>{t('Jadwal Closing Tahun')} {currentYear}</CardTitle>
                  <CardDescription>{t('Batas akhir input realisasi & proyeksi tiap bulan')}</CardDescription>
                </div>
                <CalendarClock className="size-5 text-brand-primary" />
              </div>
            </CardHeader>
            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                      <th className="px-4 py-2.5 text-left font-semibold">{t('Bulan')}</th>
                      <th className="px-4 py-2.5 text-left font-semibold">{t('Batas Closing')}</th>
                      <th className="px-4 py-2.5 text-center font-semibold">{t('Status Saat Ini')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {monthData.map((m) => (
                      <tr key={m.month} className="hover:bg-muted/30">
                        <td className="px-4 py-2.5 font-medium">{m.name}</td>
                        <td className="px-4 py-2.5 text-muted-foreground">{m.closing_date}</td>
                        <td className="px-4 py-2.5 text-center">
                          <Badge variant={m.is_closed ? 'destructive' : 'success'}>{m.statusLabel}</Badge>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        </div>
      </div>
    </AppLayout>
  );
}
