import { useState, type FormEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import { FileSpreadsheet, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { AppPageProps } from '@/types/inertia';
import type { PaginatedResult, WorkPlanItem } from '@/types/master-settings';
import { ExcelImportModal } from '@/components/master/ExcelImportModal';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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

interface WorkPlansProps {
  workPlans: PaginatedResult<WorkPlanItem>;
  nextCode: string;
  filters: { search: string };
}

export default function WorkPlans({ workPlans, nextCode, filters }: WorkPlansProps) {
  const { t } = useTrans();
  const { auth } = usePage<AppPageProps>().props;
  const canManage = auth.user?.permissions.includes('masterdata.workplan.manage') ?? false;

  const [search, setSearch] = useState(filters.search);
  const [modalOpen, setModalOpen] = useState(false);
  const [importOpen, setImportOpen] = useState(false);
  const [editing, setEditing] = useState<WorkPlanItem | null>(null);
  const [code, setCode] = useState('');
  const [title, setTitle] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const applyFilter = (nextSearch = search, page = 1) => {
    router.get(
      '/master-data/work-plans',
      { search: nextSearch || undefined, page: page > 1 ? page : undefined },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setCode(nextCode);
    setTitle('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: WorkPlanItem) => {
    setEditing(item);
    setCode(item.code);
    setTitle(item.title);
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/master-data/work-plans/${editing.id}` : '/master-data/work-plans';
    const method = editing ? 'put' : 'post';

    router[method](
      url,
      { code, title },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: WorkPlanItem) => {
    if (!window.confirm(t(`Hapus Program Kerja "${item.code} - ${item.title}"?`))) {
      return;
    }
    router.delete(`/master-data/work-plans/${item.id}`, { preserveScroll: true });
  };

  return (
    <AppLayout
      title={t('Program Kerja')}
      breadcrumb={[
        { label: t('Master Data') },
        { label: t('Program Kerja') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Master Program Kerja')}</h1>
            <p className="text-sm text-muted-foreground">{t('Daftar induk program kerja strategis perusahaan.')}</p>
          </div>
          {canManage && (
            <div className="flex flex-wrap items-center gap-2">
              <Button variant="outline" onClick={() => setImportOpen(true)}>
                <FileSpreadsheet className="size-4 mr-1.5" />
                {t('Import Excel')}
              </Button>
              <Button onClick={openCreate}>
                <Plus className="size-4 mr-1.5" />
                {t('Tambah Program Kerja')}
              </Button>
            </div>
          )}
        </div>

        <Card>
          <CardHeader className="pb-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <CardTitle className="text-base">{t('Daftar Program Kerja')}</CardTitle>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  applyFilter(search, 1);
                }}
                className="flex items-center gap-2 w-full sm:w-80"
              >
                <div className="relative flex-1">
                  <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                  <Input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder={t('Cari kode atau judul...')}
                    className="pl-9"
                  />
                </div>
                <Button type="submit" variant="secondary" size="sm">
                  {t('Cari')}
                </Button>
              </form>
            </div>
          </CardHeader>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                  <tr>
                    <th className="px-4 py-3 text-left font-medium w-44">{t('Kode')}</th>
                    <th className="px-4 py-3 text-left font-medium">{t('Judul Program Kerja')}</th>
                    <th className="px-4 py-3 text-center font-medium w-36">{t('Jumlah Kegiatan')}</th>
                    {canManage && <th className="px-4 py-3 text-right font-medium w-32">{t('Aksi')}</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {workPlans.data.length === 0 ? (
                    <tr>
                      <td colSpan={canManage ? 4 : 3} className="px-4 py-10 text-center text-muted-foreground">
                        {t('Tidak ada data Program Kerja.')}
                      </td>
                    </tr>
                  ) : (
                    workPlans.data.map((wp) => (
                      <tr key={wp.id} className="hover:bg-muted/30 transition-colors">
                        <td className="px-4 py-3 font-mono text-xs font-semibold text-foreground">{wp.code}</td>
                        <td className="px-4 py-3 text-foreground">{wp.title}</td>
                        <td className="px-4 py-3 text-center">
                          <Badge variant="secondary">{wp.activities_count ?? 0}</Badge>
                        </td>
                        {canManage && (
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEdit(wp)} title={t('Edit')}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => handleDelete(wp)}
                                title={t('Hapus')}
                              >
                                <Trash2 className="size-3.5" />
                              </Button>
                            </div>
                          </td>
                        )}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
            <PaginationBar
              currentPage={workPlans.current_page}
              lastPage={workPlans.last_page}
              total={workPlans.total}
              from={workPlans.from}
              to={workPlans.to}
              onPageChange={(page) => applyFilter(search, page)}
            />
          </CardContent>
        </Card>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit Program Kerja') : t('Tambah Program Kerja')}</DialogTitle>
            <DialogDescription>{t('Isi kode unik dan judul program kerja.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            <div className="space-y-1.5">
              <Label htmlFor="wp-code">{t('Kode')}</Label>
              <Input id="wp-code" value={code} onChange={(e) => setCode(e.target.value)} required />
              {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="wp-title">{t('Judul')}</Label>
              <Input id="wp-title" value={title} onChange={(e) => setTitle(e.target.value)} required />
              {errors.title && <p className="text-xs text-destructive">{errors.title}</p>}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setModalOpen(false)} disabled={saving}>
                {t('Batal')}
              </Button>
              <Button type="submit" disabled={saving}>
                {saving ? t('Menyimpan...') : t('Simpan')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ExcelImportModal
        open={importOpen}
        onOpenChange={setImportOpen}
        title={t('Import Program Kerja')}
        description={t('Unggah file Excel/CSV untuk menambahkan atau memperbarui Program Kerja.')}
        templateHref="/templates/workplan_template.xlsx"
        importUrl="/master-data/work-plans/import"
        columnsHint={t('Kolom wajib: code, title')}
      />
    </AppLayout>
  );
}
