import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Database, Download, FileSpreadsheet, Upload } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface DataMigrationUploadProps {
  imported: boolean;
  importSummary: {
    submissions: number;
    work_plans: number;
    budget_items: number;
    monthlies: number;
    cash_outs: number;
  } | null;
  errorsList: string[];
}

export default function DataMigrationUpload({
  imported,
  importSummary,
  errorsList,
}: DataMigrationUploadProps) {
  const { t } = useTrans();
  const [file, setFile] = useState<File | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (!file) return;
    setSubmitting(true);
    router.post(
      '/settings/data-migration-upload',
      { file },
      {
        forceFormData: true,
        onFinish: () => setSubmitting(false),
      },
    );
  };

  return (
    <AppLayout
      title={t('Migrasi Data RKAP')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Migrasi Data Upload') },
      ]}
    >
      <div className="space-y-5 max-w-4xl">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Migrasi Data RKAP Historis')}</h1>
          <p className="text-sm text-muted-foreground">
            {t('Unggah file Excel atau CSV untuk melakukan migrasi data pengajuan RKAP beserta distribusi bulanan dan cash out.')}
          </p>
        </div>

        <Card>
          <CardHeader>
            <CardTitle className="text-base flex items-center gap-2">
              <Database className="size-4 text-primary" />
              {t('Unggah File Migrasi')}
            </CardTitle>
            <CardDescription>
              {t('Kolom wajib: submission_key, title, bureau_code, created_by, work_plan_key, work_plan_code, budget_item_key, coa_code, bi_quantity, unit_price, m1..m12, co1..co12.')}
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-muted/40 p-3 text-sm">
              <div className="flex items-center gap-2 text-muted-foreground">
                <FileSpreadsheet className="size-4 text-primary" />
                <span>{t('Unduh template resmi migrasi data RKAP sebelum mengisi data.')}</span>
              </div>
              <a
                href="/templates/rkap_migration_template.xlsx"
                download
                className="inline-flex items-center gap-1.5 text-sm font-medium text-primary hover:underline"
              >
                <Download className="size-4" />
                {t('Unduh Template')}
              </a>
            </div>

            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="space-y-1.5">
                <Label htmlFor="migration-file">{t('File Excel / CSV (Maks. 10MB)')}</Label>
                <Input
                  id="migration-file"
                  type="file"
                  accept=".xlsx,.xls,.csv,.txt"
                  onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                  required
                />
              </div>
              <Button type="submit" disabled={!file || submitting}>
                <Upload className="size-4 mr-1.5" />
                {submitting ? t('Memproses Migrasi...') : t('Jalankan Validasi & Import')}
              </Button>
            </form>
          </CardContent>
        </Card>

        {imported && importSummary && (
          <Alert className="border-emerald-300 bg-emerald-50/70 text-emerald-900">
            <CheckCircle2 className="size-4 text-emerald-600" />
            <AlertDescription className="space-y-2">
              <div className="font-semibold">{t('Migrasi Data Berhasil Dijalankan!')}</div>
              <div className="grid grid-cols-2 sm:grid-cols-5 gap-3 pt-1 text-xs">
                <div><strong>{importSummary.submissions}</strong> Submissions</div>
                <div><strong>{importSummary.work_plans}</strong> Work Plans</div>
                <div><strong>{importSummary.budget_items}</strong> Budget Items</div>
                <div><strong>{importSummary.monthlies}</strong> Monthly Rows</div>
                <div><strong>{importSummary.cash_outs}</strong> Cash Out Rows</div>
              </div>
            </AlertDescription>
          </Alert>
        )}

        {errorsList.length > 0 && (
          <Alert variant="destructive">
            <AlertCircle className="size-4" />
            <AlertDescription>
              <div className="font-semibold mb-1.5">{t('Ditemukan kesalahan validasi:')}</div>
              <ul className="list-disc pl-5 space-y-1 text-xs max-h-64 overflow-y-auto">
                {errorsList.map((err, i) => (
                  <li key={i}>{err}</li>
                ))}
              </ul>
            </AlertDescription>
          </Alert>
        )}
      </div>
    </AppLayout>
  );
}
