import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Download, FileSpreadsheet, Upload } from 'lucide-react';
import { useTrans } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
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

interface ExcelImportModalProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description: string;
  templateHref: string;
  importUrl: string;
  columnsHint?: string;
}

export function ExcelImportModal({
  open,
  onOpenChange,
  title,
  description,
  templateHref,
  importUrl,
  columnsHint,
}: ExcelImportModalProps) {
  const { t } = useTrans();
  const [file, setFile] = useState<File | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (!file) {
      setError(t('Silakan pilih file Excel atau CSV terlebih dahulu.'));
      return;
    }

    setSubmitting(true);
    setError(null);
    router.post(
      importUrl,
      { file },
      {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
          setFile(null);
          onOpenChange(false);
        },
        onError: (errs) => {
          setError(errs.file || t('Gagal mengimpor file. Periksa format file Anda.'));
        },
        onFinish: () => setSubmitting(false),
      },
    );
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(val) => {
        if (!val) {
          setFile(null);
          setError(null);
        }
        onOpenChange(val);
      }}
    >
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <FileSpreadsheet className="size-5 text-primary" />
            {title}
          </DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>

        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="rounded-lg border border-border bg-muted/40 p-3 text-xs text-muted-foreground space-y-2">
            <div className="flex items-center justify-between gap-2">
              <span>{t('Gunakan template resmi agar header kolom sesuai.')}</span>
              <a
                href={templateHref}
                download
                className="inline-flex items-center gap-1.5 font-medium text-primary hover:underline shrink-0"
              >
                <Download className="size-3.5" />
                {t('Unduh Template')}
              </a>
            </div>
            {columnsHint && <p className="text-[11px] text-foreground/80">{columnsHint}</p>}
          </div>

          <div className="space-y-2">
            <Label htmlFor="excel-import-file">{t('Pilih File (.xlsx, .xls, .csv)')}</Label>
            <Input
              id="excel-import-file"
              type="file"
              accept=".xlsx,.xls,.csv"
              onChange={(e) => {
                setFile(e.target.files?.[0] ?? null);
                setError(null);
              }}
            />
            {error && <p className="text-xs text-destructive">{error}</p>}
          </div>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={submitting}>
              {t('Batal')}
            </Button>
            <Button type="submit" disabled={submitting || !file}>
              <Upload className="size-4 mr-1.5" />
              {submitting ? t('Mengimpor...') : t('Mulai Import')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
