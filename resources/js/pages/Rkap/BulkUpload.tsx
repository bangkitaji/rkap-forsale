import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, CheckCircle2, Download, FileSpreadsheet, RotateCcw, Upload } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

interface BulkUploadProps {
  period: { id: number; year: number; title: string; status: string };
  existingDraftId: number | null;
  isSubmissionClosed: boolean;
}

interface GroupedPreview {
  work_plan_code: string;
  work_plan_name: string;
  activity_code: string;
  activity_name: string;
  subtotal: number;
  items: Array<{
    coa_code: string;
    coa_name: string;
    unit: string;
    quantity: number;
    unit_price: number;
    total: number;
  }>;
}

export default function BulkUpload({ period, existingDraftId, isSubmissionClosed }: BulkUploadProps) {
  const { t } = useTrans();
  const { lvl3 } = useOrgLabels();

  const [file, setFile] = useState<File | null>(null);
  const [parsing, setParsing] = useState(false);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [parsedRows, setParsedRows] = useState<Record<string, unknown>[]>([]);
  const [previewGroups, setPreviewGroups] = useState<GroupedPreview[]>([]);

  const handleParse = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!file) return;
    setParsing(true);
    setErrors([]);

    try {
      const formData = new FormData();
      formData.append('file', file);
      const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
      const res = await fetch(`/rkap/submissions/bulk-upload/${period.id}/parse`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        body: formData,
      });
      const json = await res.json();
      if (!res.ok) {
        setErrors([json.message || t('Gagal memproses file Excel.')]);
        return;
      }
      if (json.errors?.length) {
        setErrors(json.errors);
        setParsedRows([]);
        setPreviewGroups([]);
      } else {
        setParsedRows(json.rows ?? []);
        setPreviewGroups(json.groupedPreview ?? []);
      }
    } catch {
      setErrors([t('Terjadi kesalahan saat mengupload file.')]);
    } finally {
      setParsing(false);
    }
  };

  const handleSave = () => {
    if (parsedRows.length === 0) return;
    setSaving(true);
    router.post(
      `/rkap/submissions/bulk-upload/${period.id}/save`,
      { rows: parsedRows as unknown as Array<Record<string, string | number | null>> },
      {
        onFinish: () => setSaving(false),
      },
    );
  };

  return (
    <AppLayout
      title={t('Upload Massal RKAP')}
      breadcrumb={[
        { label: t('Pengajuan'), href: '/rkap/submissions' },
        { label: t('Upload Massal') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">
              {t('Upload Massal Pengajuan RKAP')} — {period.title}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {existingDraftId
                ? t('Item akan ditambahkan ke Draf RKAP :unit Anda yang sudah ada.', { unit: lvl3.toLowerCase() })
                : t('Upload file Excel template untuk membuat Draf Pengajuan RKAP secara otomatis.')}
            </p>
          </div>
          <div className="flex items-center gap-2">
            <Button asChild variant="outline" size="sm">
              <a href={`/rkap/submission-template/download?period_id=${period.id}`}>
                <Download className="size-4" />
                {t('Download Template Excel')}
              </a>
            </Button>
            <Button asChild variant="ghost" size="sm">
              <Link href="/rkap/submissions">
                <ArrowLeft className="size-4" />
                {t('Kembali')}
              </Link>
            </Button>
          </div>
        </div>

        {isSubmissionClosed && (
          <Alert variant="warning">
            <AlertCircle className="size-4" />
            <AlertDescription>
              {t('Pengisian usulan RKAP sedang ditutup atau periode tidak Open.')}
            </AlertDescription>
          </Alert>
        )}

        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-base">
              <FileSpreadsheet className="size-4 text-brand-primary" />
              {t('Upload & Validasi File Excel')}
            </CardTitle>
            <CardDescription>{t('Format .xlsx / .xls (maksimal 2 MB)')}</CardDescription>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleParse} className="flex flex-wrap items-center gap-3">
              <input
                type="file"
                accept=".xlsx,.xls"
                onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                className="text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-brand-primary"
              />
              <Button type="submit" disabled={!file || parsing || isSubmissionClosed}>
                <Upload className="size-4" />
                {parsing ? t('Memvalidasi...') : t('Upload & Preview')}
              </Button>
              {parsedRows.length > 0 && (
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => {
                    setFile(null);
                    setParsedRows([]);
                    setPreviewGroups([]);
                    setErrors([]);
                  }}
                >
                  <RotateCcw className="size-4" />
                  {t('Reset')}
                </Button>
              )}
            </form>

            {errors.length > 0 && (
              <div className="mt-4 rounded-xl border border-destructive/30 bg-destructive/10 p-4 space-y-1">
                <div className="font-semibold text-sm text-destructive">
                  {t('Ditemukan kesalahan validasi:')}
                </div>
                <ul className="list-disc pl-5 text-xs text-destructive space-y-0.5 max-h-60 overflow-y-auto">
                  {errors.map((err, i) => (
                    <li key={i}>{err}</li>
                  ))}
                </ul>
              </div>
            )}
          </CardContent>
        </Card>

        {previewGroups.length > 0 && (
          <Card>
            <CardHeader className="flex flex-row items-center justify-between">
              <div>
                <CardTitle className="text-base flex items-center gap-2">
                  <CheckCircle2 className="size-4 text-emerald-500" />
                  {t('Preview Data Valid')} ({parsedRows.length} {t('item')})
                </CardTitle>
                <CardDescription>
                  {t('Periksa hasil parsing sebelum menyimpan ke Draf Pengajuan')}
                </CardDescription>
              </div>
              <Button onClick={handleSave} disabled={saving || isSubmissionClosed}>
                {saving ? t('Menyimpan...') : t('Simpan sebagai Draf')}
              </Button>
            </CardHeader>
            <CardContent className="space-y-4">
              {previewGroups.map((g, i) => (
                <div key={i} className="rounded-xl border border-border overflow-hidden">
                  <div className="flex items-center justify-between bg-muted/50 px-4 py-2.5 text-xs font-semibold">
                    <span>
                      {g.work_plan_code} — {g.activity_code} ({g.activity_name || g.work_plan_name})
                    </span>
                    <span className="font-mono">{formatIdr(g.subtotal)}</span>
                  </div>
                  <table className="w-full text-xs">
                    <tbody className="divide-y divide-border">
                      {g.items.map((item, j) => (
                        <tr key={j}>
                          <td className="px-4 py-2 font-mono">{item.coa_code}</td>
                          <td className="px-4 py-2">{item.coa_name}</td>
                          <td className="px-4 py-2 text-right tabular-nums">
                            {item.quantity} {item.unit}
                          </td>
                          <td className="px-4 py-2 text-right font-mono tabular-nums">
                            {formatIdr(item.unit_price)}
                          </td>
                          <td className="px-4 py-2 text-right font-mono font-semibold tabular-nums">
                            {formatIdr(item.total)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ))}
            </CardContent>
          </Card>
        )}
      </div>
    </AppLayout>
  );
}
