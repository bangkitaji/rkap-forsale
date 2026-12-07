import { useState } from 'react';
import { router } from '@inertiajs/react';
import { CheckCircle2, Download, Search, Trash2, Upload } from 'lucide-react';
import type { OrgOption, PaginatedResult } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface RealizationRow {
  id: number;
  month: number;
  month_name: string;
  account_code: string;
  description: string;
  bureau_code: string;
  bureau_name: string;
  amount: number;
  uploader_name: string;
  uploaded_at: string | null;
  can_delete: boolean;
}

interface RealizationUploadProps {
  isAdminUser: boolean;
  currentYear: number;
  periodOptions: Array<{ id: number; year: number; title: string }>;
  monthOptions: Array<{ month: number; name: string }>;
  lastClosedMonth: number | null;
  lastClosedMonthName: string | null;
  departments: OrgOption[];
  departmentAccumulations: Array<{ id: number; code: string; name: string; total_amount: number }>;
  filters: {
    periodId: number | null;
    filterMonth: number | null;
    filterDepartmentId: number | null;
    search: string;
  };
  realizations: PaginatedResult<RealizationRow>;
}

const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

export default function RealizationUpload({
  isAdminUser,
  currentYear,
  periodOptions,
  monthOptions,
  lastClosedMonth,
  lastClosedMonthName,
  departments,
  departmentAccumulations,
  filters,
  realizations,
}: RealizationUploadProps) {
  const { t } = useTrans();
  const { lvl2, lvl3 } = useOrgLabels();

  const [selectedMonth, setSelectedMonth] = useState<string>(monthOptions[0] ? String(monthOptions[0].month) : '');
  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [uploadErrors, setUploadErrors] = useState<string[]>([]);
  const [uploadSummary, setUploadSummary] = useState<{ total: number; monthName: string } | null>(null);

  const [massFile, setMassFile] = useState<File | null>(null);
  const [massUploading, setMassUploading] = useState(false);
  const [massErrors, setMassErrors] = useState<string[]>([]);
  const [massSummary, setMassSummary] = useState<{ created: number; updated: number } | null>(null);

  const [search, setSearch] = useState(filters.search);

  const visitWith = (overrides: Record<string, unknown>) => {
    router.get(
      '/rkap/realization-upload',
      {
        periodId: filters.periodId ?? '',
        filterMonth: filters.filterMonth ?? '',
        filterDepartmentId: filters.filterDepartmentId ?? '',
        search,
        ...overrides,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  const handleImport = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!filters.periodId || !selectedMonth || !uploadFile) return;
    setUploading(true);
    setUploadErrors([]);
    setUploadSummary(null);

    try {
      const fd = new FormData();
      fd.append('periodId', String(filters.periodId));
      fd.append('month', selectedMonth);
      fd.append('file', uploadFile);
      const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const res = await fetch('/rkap/realization-upload/import', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        body: fd,
      });
      const json = await res.json();
      if (!res.ok) {
        setUploadErrors([json.message || t('Gagal mengupload realisasi.')]);
        return;
      }
      if (json.errors?.length) {
        setUploadErrors(json.errors);
      } else {
        setUploadSummary({ total: json.summary?.total ?? 0, monthName: json.monthName ?? '' });
        setUploadFile(null);
        router.reload({ only: ['monthOptions', 'realizations', 'departmentAccumulations'] });
      }
    } finally {
      setUploading(false);
    }
  };

  const handleMassUpdate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!filters.periodId || !massFile) return;
    setMassUploading(true);
    setMassErrors([]);
    setMassSummary(null);

    try {
      const fd = new FormData();
      fd.append('periodId', String(filters.periodId));
      fd.append('file', massFile);
      const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const res = await fetch('/rkap/realization-upload/mass-update', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        body: fd,
      });
      const json = await res.json();
      if (!res.ok) {
        setMassErrors([json.message || t('Gagal melakukan mass update.')]);
        return;
      }
      if (json.errors?.length) {
        setMassErrors(json.errors);
      } else {
        setMassSummary({ created: json.summary?.created ?? 0, updated: json.summary?.updated ?? 0 });
        setMassFile(null);
        router.reload({ only: ['realizations', 'departmentAccumulations'] });
      }
    } finally {
      setMassUploading(false);
    }
  };

  return (
    <AppLayout
      title={t('Upload & Monitoring Realisasi')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Realisasi') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">
              {t('Upload & Monitoring Realisasi')} ({currentYear})
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Import realisasi bulanan & sinkronisasi otomatis ke proyeksi RKAP')}
            </p>
          </div>
          {filters.periodId && (
            <Button asChild size="sm" variant="outline">
              <a
                href={`/rkap/realization-upload/export?periodId=${filters.periodId}&filterDepartmentId=${filters.filterDepartmentId ?? ''}&search=${encodeURIComponent(search)}`}
              >
                <Download className="size-4" />
                {t('Ekspor Realisasi Excel')}
              </a>
            </Button>
          )}
        </div>

        <div className="grid gap-6 lg:grid-cols-2">
          {/* Monthly Upload */}
          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Upload Realisasi Bulanan')}</CardTitle>
              <CardDescription>{t('Hanya bulan aktif yang belum closing dan belum diunggah')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <form onSubmit={handleImport} className="space-y-4">
                <div className="grid gap-3 sm:grid-cols-2">
                  <div className="space-y-1.5">
                    <Label>{t('Periode RKAP')}</Label>
                    <select
                      value={filters.periodId ?? ''}
                      onChange={(e) => visitWith({ periodId: e.target.value, page: 1 })}
                      className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                    >
                      {periodOptions.map((p) => (
                        <option key={p.id} value={p.id}>
                          {p.title}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="space-y-1.5">
                    <Label>{t('Bulan Realisasi')}</Label>
                    <select
                      value={selectedMonth}
                      onChange={(e) => setSelectedMonth(e.target.value)}
                      className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                    >
                      <option value="">-- {t('Pilih Bulan')} --</option>
                      {monthOptions.map((m) => (
                        <option key={m.month} value={m.month}>
                          {m.name}
                        </option>
                      ))}
                    </select>
                  </div>
                </div>

                {filters.periodId && selectedMonth && (
                  <div className="flex flex-wrap gap-2 text-xs">
                    <Button asChild size="sm" variant="outline">
                      <a href={`/rkap/realization-template/download?period_id=${filters.periodId}&month=${selectedMonth}`}>
                        <Download className="size-3.5" />
                        Template Excel
                      </a>
                    </Button>
                    <Button asChild size="sm" variant="outline">
                      <a href={`/rkap/realization-template/download-csv?period_id=${filters.periodId}&month=${selectedMonth}`}>
                        <Download className="size-3.5" />
                        Template CSV
                      </a>
                    </Button>
                  </div>
                )}

                <input
                  type="file"
                  accept=".csv,.txt,.xlsx,.xls"
                  onChange={(e) => setUploadFile(e.target.files?.[0] ?? null)}
                  className="block text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-brand-primary"
                />

                <Button type="submit" disabled={!filters.periodId || !selectedMonth || !uploadFile || uploading}>
                  <Upload className="size-4" />
                  {uploading ? t('Mengimpor...') : t('Upload Realisasi')}
                </Button>
              </form>

              {uploadSummary && (
                <Alert className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700">
                  <CheckCircle2 className="size-4" />
                  <AlertDescription>
                    {uploadSummary.monthName}: {uploadSummary.total} {t('baris diimpor.')}
                  </AlertDescription>
                </Alert>
              )}
              {uploadErrors.length > 0 && (
                <ul className="list-disc pl-5 text-xs text-destructive space-y-0.5 max-h-40 overflow-y-auto">
                  {uploadErrors.map((err, i) => (
                    <li key={i}>{err}</li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>

          {/* Admin Mass Update */}
          {isAdminUser && (
            <Card>
              <CardHeader>
                <CardTitle className="text-base">{t('Mass Update Realisasi (Admin)')}</CardTitle>
                <CardDescription>
                  {lastClosedMonth
                    ? `${t('Tersedia untuk bulan Jan s.d.')} ${lastClosedMonthName}`
                    : t('Belum ada bulan yang berstatus closing.')}
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                {filters.periodId && lastClosedMonth && (
                  <Button asChild size="sm" variant="outline">
                    <a
                      href={`/rkap/realization-mass-update-template/download?period_id=${filters.periodId}&last_closed_month=${lastClosedMonth}`}
                    >
                      <Download className="size-3.5" />
                      {t('Download Template Mass Update')}
                    </a>
                  </Button>
                )}

                <form onSubmit={handleMassUpdate} className="space-y-3">
                  <input
                    type="file"
                    accept=".csv,.txt,.xlsx,.xls"
                    onChange={(e) => setMassFile(e.target.files?.[0] ?? null)}
                    className="block text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-brand-primary"
                  />
                  <Button type="submit" disabled={!filters.periodId || !lastClosedMonth || !massFile || massUploading}>
                    <Upload className="size-4" />
                    {massUploading ? t('Memproses...') : t('Jalankan Mass Update')}
                  </Button>
                </form>

                {massSummary && (
                  <Alert className="border-emerald-500/30 bg-emerald-500/10 text-emerald-700">
                    <CheckCircle2 className="size-4" />
                    <AlertDescription>
                      {t('Dibuat:')} {massSummary.created}, {t('Diperbarui:')} {massSummary.updated}
                    </AlertDescription>
                  </Alert>
                )}
                {massErrors.length > 0 && (
                  <ul className="list-disc pl-5 text-xs text-destructive space-y-0.5 max-h-40 overflow-y-auto">
                    {massErrors.map((err, i) => (
                      <li key={i}>{err}</li>
                    ))}
                  </ul>
                )}
              </CardContent>
            </Card>
          )}
        </div>

        {/* Dept accumulations */}
        {departmentAccumulations.length > 0 && (
          <Card>
            <CardHeader>
              <CardTitle className="text-base">{t('Akumulasi Realisasi per :unit', { unit: lvl2 })}</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              {departmentAccumulations.map((d) => (
                <div key={d.id} className="rounded-lg border border-border p-3">
                  <div className="text-xs text-muted-foreground">{d.code}</div>
                  <div className="font-semibold text-sm truncate">{d.name}</div>
                  <div className="mt-1 font-mono text-sm font-bold text-brand-primary">
                    {formatCompactIdr(d.total_amount)}
                  </div>
                </div>
              ))}
            </CardContent>
          </Card>
        )}

        {/* Table + filters */}
        <Card>
          <CardHeader className="border-b border-border py-3.5">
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
                    placeholder={t('Cari COA / :unit...', { unit: lvl3.toLowerCase() })}
                    className="h-9 pl-8"
                  />
                </div>
                <Button type="submit" size="sm" variant="outline">
                  {t('Cari')}
                </Button>
              </form>

              <select
                value={filters.filterMonth ?? ''}
                onChange={(e) => visitWith({ filterMonth: e.target.value, page: 1 })}
                className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
              >
                <option value="">{t('Semua Bulan')}</option>
                {MONTHS.map((name, idx) => (
                  <option key={idx + 1} value={idx + 1}>
                    {name}
                  </option>
                ))}
              </select>

              <select
                value={filters.filterDepartmentId ?? ''}
                onChange={(e) => visitWith({ filterDepartmentId: e.target.value, page: 1 })}
                className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
              >
                <option value="">{t('Semua :unit', { unit: lvl2 })}</option>
                {departments.map((d) => (
                  <option key={d.id} value={d.id}>
                    {d.name}
                  </option>
                ))}
              </select>
            </div>
          </CardHeader>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-xs">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-muted-foreground">
                    <th className="px-4 py-2.5 text-left font-semibold">{t('Bulan')}</th>
                    <th className="px-4 py-2.5 text-left font-semibold">{lvl3}</th>
                    <th className="px-4 py-2.5 text-left font-semibold">{t('COA / Uraian')}</th>
                    <th className="px-4 py-2.5 text-right font-semibold">{t('Realisasi')}</th>
                    <th className="px-4 py-2.5 text-right font-semibold">{t('Aksi')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {realizations.data.map((r) => (
                    <tr key={r.id} className="hover:bg-muted/30">
                      <td className="px-4 py-2.5 font-medium">{r.month_name}</td>
                      <td className="px-4 py-2.5">
                        {r.bureau_code} — {r.bureau_name}
                      </td>
                      <td className="px-4 py-2.5">
                        <span className="font-mono font-semibold mr-2">{r.account_code}</span>
                        {r.description}
                      </td>
                      <td className="px-4 py-2.5 text-right font-mono font-semibold">{formatIdr(r.amount)}</td>
                      <td className="px-4 py-2.5 text-right">
                        {r.can_delete && (
                          <Button
                            size="sm"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() => {
                              if (window.confirm(t('Hapus data realisasi ini?'))) {
                                router.delete(`/rkap/realization-upload/${r.id}`, { preserveScroll: true });
                              }
                            }}
                          >
                            <Trash2 className="size-3.5" />
                          </Button>
                        )}
                      </td>
                    </tr>
                  ))}
                  {realizations.data.length === 0 && (
                    <tr>
                      <td colSpan={5} className="px-4 py-12 text-center text-muted-foreground">
                        {t('Belum ada data realisasi.')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
            <PaginationBar
              currentPage={realizations.current_page}
              lastPage={realizations.last_page}
              total={realizations.total}
              from={realizations.from}
              to={realizations.to}
              onPageChange={(page) => visitWith({ page })}
            />
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
