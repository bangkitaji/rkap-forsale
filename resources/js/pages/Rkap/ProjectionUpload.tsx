import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Download, Lock, Upload } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';

interface ProjectionUploadProps {
  periodOptions: Array<{ id: number; year: number; title: string }>;
  isProjectionClosed: boolean;
}

export default function ProjectionUpload({ periodOptions, isProjectionClosed }: ProjectionUploadProps) {
  const { t } = useTrans();

  const [periodId, setPeriodId] = useState<string>(periodOptions[0] ? String(periodOptions[0].id) : '');
  const [file, setFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [summary, setSummary] = useState<{ updated: number } | null>(null);

  const handleImport = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!periodId || !file) return;
    setUploading(true);
    setErrors([]);
    setSummary(null);

    try {
      const fd = new FormData();
      fd.append('periodId', periodId);
      fd.append('file', file);
      const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const res = await fetch('/rkap/projections/upload', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        body: fd,
      });
      const json = await res.json();
      if (!res.ok) {
        setErrors([json.message || t('Gagal mengimpor file.')]);
        return;
      }
      if (json.errors?.length) {
        setErrors(json.errors);
      } else {
        setSummary(json.summary ?? { updated: 0 });
        setFile(null);
      }
    } catch {
      setErrors([t('Terjadi kesalahan saat mengupload file.')]);
    } finally {
      setUploading(false);
    }
  };

  return (
    <AppLayout
      title={t('Upload Proyeksi Excel')}
      breadcrumb={[
        { label: t('Proyeksi'), href: '/rkap/projections' },
        { label: t('Upload Massal') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Upload Massal Proyeksi RKAP')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Import proyeksi bulanan atau tahunan dari template Excel/CSV')}
            </p>
          </div>
          <div className="flex items-center gap-2">
            {periodId && (
              <Button asChild variant="outline" size="sm">
                <a href={`/rkap/projection-template/download?period_id=${periodId}`}>
                  <Download className="size-4" />
                  {t('Download Template')}
                </a>
              </Button>
            )}
            <Button asChild variant="ghost" size="sm">
              <Link href="/rkap/projections">
                <ArrowLeft className="size-4" />
                {t('Kembali')}
              </Link>
            </Button>
          </div>
        </div>

        {isProjectionClosed && (
          <Alert variant="warning">
            <Lock className="size-4" />
            <AlertDescription>{t('Penginputan proyeksi saat ini sedang ditutup.')}</AlertDescription>
          </Alert>
        )}

        <Card>
          <CardHeader>
            <CardTitle>{t('Pilih Periode & Upload File')}</CardTitle>
            <CardDescription>{t('Format .xlsx, .xls, atau .csv (maksimal 10 MB)')}</CardDescription>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleImport} className="space-y-4 max-w-xl">
              <div className="space-y-1.5">
                <Label>{t('Periode RKAP (Finalized)')}</Label>
                <select
                  value={periodId}
                  onChange={(e) => setPeriodId(e.target.value)}
                  required
                  className="flex h-10 w-full rounded-lg border border-border bg-card px-3 text-sm"
                >
                  <option value="">-- {t('Pilih Periode')} --</option>
                  {periodOptions.map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.title} ({p.year})
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <Label>{t('File Proyeksi')}</Label>
                <input
                  type="file"
                  accept=".csv,.txt,.xlsx,.xls"
                  onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                  className="block text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-brand-primary"
                />
              </div>

              <Button type="submit" disabled={!periodId || !file || uploading || isProjectionClosed}>
                <Upload className="size-4" />
                {uploading ? t('Mengimpor...') : t('Upload & Import Proyeksi')}
              </Button>
            </form>

            {summary && (
              <Alert className="mt-4 border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300">
                <CheckCircle2 className="size-4" />
                <AlertDescription>
                  {t('Berhasil memperbarui proyeksi untuk')} <strong>{summary.updated}</strong> {t('item anggaran.')}
                </AlertDescription>
              </Alert>
            )}

            {errors.length > 0 && (
              <div className="mt-4 rounded-xl border border-destructive/30 bg-destructive/10 p-4 space-y-1">
                <div className="font-semibold text-sm text-destructive">{t('Kesalahan Validasi:')}</div>
                <ul className="list-disc pl-5 text-xs text-destructive space-y-0.5 max-h-64 overflow-y-auto">
                  {errors.map((err, i) => (
                    <li key={i}>{err}</li>
                  ))}
                </ul>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
