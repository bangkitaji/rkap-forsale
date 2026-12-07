import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { FileSpreadsheet, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { CoaGroupSimple, CoaItem, PaginatedResult } from '@/types/master-settings';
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

interface CoasProps {
  coas: PaginatedResult<CoaItem>;
  coaGroups: CoaGroupSimple[];
  filters: { search: string; filter_group: string };
}

export default function Coas({ coas, coaGroups, filters }: CoasProps) {
  const { t } = useTrans();

  const [search, setSearch] = useState(filters.search);
  const [filterGroup, setFilterGroup] = useState(filters.filter_group);
  const [modalOpen, setModalOpen] = useState(false);
  const [importOpen, setImportOpen] = useState(false);
  const [editing, setEditing] = useState<CoaItem | null>(null);
  const [code, setCode] = useState('');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [coaGroupId, setCoaGroupId] = useState('');
  const [cfType, setCfType] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const applyFilter = (nextSearch = search, nextGroup = filterGroup, page = 1) => {
    router.get(
      '/master-data/coas',
      {
        search: nextSearch || undefined,
        filter_group: nextGroup || undefined,
        page: page > 1 ? page : undefined,
      },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setCode('');
    setTitle('');
    setDescription('');
    setCoaGroupId('');
    setCfType('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: CoaItem) => {
    setEditing(item);
    setCode(item.code);
    setTitle(item.title);
    setDescription(item.description ?? '');
    setCoaGroupId(item.coa_group_id ? String(item.coa_group_id) : '');
    setCfType(item.cf_type ?? '');
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/master-data/coas/${editing.id}` : '/master-data/coas';
    const method = editing ? 'put' : 'post';

    router[method](
      url,
      {
        code,
        title,
        description,
        coa_group_id: coaGroupId ? Number(coaGroupId) : null,
        cf_type: cfType || null,
      },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: CoaItem) => {
    if (!window.confirm(t(`Hapus COA "${item.code} - ${item.title}"?`))) {
      return;
    }
    router.delete(`/master-data/coas/${item.id}`, { preserveScroll: true });
  };

  return (
    <AppLayout
      title={t('Master COA')}
      breadcrumb={[
        { label: t('Master Data') },
        { label: t('Chart of Accounts (COA)') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Chart of Accounts (COA)')}</h1>
            <p className="text-sm text-muted-foreground">{t('Daftar kode akun beserta pengelompokan COA Group dan tipe arus kas.')}</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" onClick={() => setImportOpen(true)}>
              <FileSpreadsheet className="size-4 mr-1.5" />
              {t('Import Excel')}
            </Button>
            <Button onClick={openCreate}>
              <Plus className="size-4 mr-1.5" />
              {t('Tambah COA')}
            </Button>
          </div>
        </div>

        <Card>
          <CardHeader className="pb-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <CardTitle className="text-base">{t('Daftar COA')}</CardTitle>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  applyFilter(search, filterGroup, 1);
                }}
                className="flex flex-wrap items-center gap-2"
              >
                <select
                  value={filterGroup}
                  onChange={(e) => {
                    setFilterGroup(e.target.value);
                    applyFilter(search, e.target.value, 1);
                  }}
                  className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('Semua COA Group')}</option>
                  <option value="unmapped">{t('Belum Ada COA Group')}</option>
                  {coaGroups.map((g) => (
                    <option key={g.id} value={g.id}>
                      {g.code} — {g.name}
                    </option>
                  ))}
                </select>
                <div className="relative w-64">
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
                    <th className="px-4 py-3 text-left font-medium w-36">{t('Kode')}</th>
                    <th className="px-4 py-3 text-left font-medium">{t('Nama Akun')}</th>
                    <th className="px-4 py-3 text-left font-medium">{t('COA Group')}</th>
                    <th className="px-4 py-3 text-center font-medium w-36">{t('Tipe Cashflow')}</th>
                    <th className="px-4 py-3 text-right font-medium w-28">{t('Aksi')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {coas.data.length === 0 ? (
                    <tr>
                      <td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">
                        {t('Tidak ada data COA.')}
                      </td>
                    </tr>
                  ) : (
                    coas.data.map((coa) => (
                      <tr key={coa.id} className="hover:bg-muted/30 transition-colors">
                        <td className="px-4 py-3 font-mono text-xs font-semibold text-foreground">{coa.code}</td>
                        <td className="px-4 py-3">
                          <div className="font-medium text-foreground">{coa.title}</div>
                          {coa.description && <div className="text-xs text-muted-foreground line-clamp-1">{coa.description}</div>}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted-foreground">
                          {coa.coa_group ? `${coa.coa_group.code} — ${coa.coa_group.name}` : '-'}
                        </td>
                        <td className="px-4 py-3 text-center">
                          {coa.cf_type ? (
                            <Badge variant={coa.cf_type === 'CASH IN' ? 'default' : 'secondary'}>
                              {coa.cf_type}
                            </Badge>
                          ) : (
                            <span className="text-xs text-muted-foreground">-</span>
                          )}
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex items-center gap-1">
                            <Button size="sm" variant="ghost" onClick={() => openEdit(coa)}>
                              <Pencil className="size-3.5" />
                            </Button>
                            <Button
                              size="sm"
                              variant="ghost"
                              className="text-destructive hover:text-destructive"
                              onClick={() => handleDelete(coa)}
                            >
                              <Trash2 className="size-3.5" />
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
            <PaginationBar
              currentPage={coas.current_page}
              lastPage={coas.last_page}
              total={coas.total}
              from={coas.from}
              to={coas.to}
              onPageChange={(page) => applyFilter(search, filterGroup, page)}
            />
          </CardContent>
        </Card>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit COA') : t('Tambah COA')}</DialogTitle>
            <DialogDescription>{t('Lengkapi kode akun, nama akun, COA Group, dan tipe arus kas.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label htmlFor="coa-code">{t('Kode COA')}</Label>
                <Input id="coa-code" value={code} onChange={(e) => setCode(e.target.value)} required />
                {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="coa-cf">{t('Tipe Cashflow')}</Label>
                <select
                  id="coa-cf"
                  value={cfType}
                  onChange={(e) => setCfType(e.target.value)}
                  className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('-- Opsional --')}</option>
                  <option value="CASH IN">CASH IN</option>
                  <option value="CASH OUT">CASH OUT</option>
                  <option value="NO CASHFLOW">NO CASHFLOW</option>
                </select>
              </div>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="coa-title">{t('Nama Akun')}</Label>
              <Input id="coa-title" value={title} onChange={(e) => setTitle(e.target.value)} required />
              {errors.title && <p className="text-xs text-destructive">{errors.title}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="coa-group">{t('COA Group')}</Label>
              <select
                id="coa-group"
                value={coaGroupId}
                onChange={(e) => setCoaGroupId(e.target.value)}
                className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
              >
                <option value="">{t('-- Belum Dipetakan --')}</option>
                {coaGroups.map((g) => (
                  <option key={g.id} value={g.id}>
                    {g.code} — {g.name}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="coa-desc">{t('Deskripsi')}</Label>
              <textarea
                id="coa-desc"
                rows={2}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
              />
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
        title={t('Import Master COA')}
        description={t('Unggah file Excel/CSV untuk menambahkan atau memperbarui COA.')}
        templateHref="/templates/coa_template.xlsx"
        importUrl="/master-data/coas/import"
        columnsHint={t('Kolom wajib: code, title, description')}
      />
    </AppLayout>
  );
}
