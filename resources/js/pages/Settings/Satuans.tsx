import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { PaginatedResult, SatuanItem } from '@/types/master-settings';
import { PaginationBar } from '@/components/rkap/PaginationBar';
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

interface SatuansProps {
  satuans: PaginatedResult<SatuanItem>;
  filters: { search: string };
}

export default function Satuans({ satuans, filters }: SatuansProps) {
  const { t } = useTrans();

  const [search, setSearch] = useState(filters.search);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<SatuanItem | null>(null);
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const applyFilter = (nextSearch = search, page = 1) => {
    router.get(
      '/settings/satuans',
      { search: nextSearch || undefined, page: page > 1 ? page : undefined },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setName('');
    setDescription('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: SatuanItem) => {
    setEditing(item);
    setName(item.name);
    setDescription(item.description ?? '');
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/settings/satuans/${editing.id}` : '/settings/satuans';
    const method = editing ? 'put' : 'post';

    router[method](
      url,
      { name, description },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: SatuanItem) => {
    if (!window.confirm(t(`Hapus Satuan "${item.name}"?`))) return;
    router.delete(`/settings/satuans/${item.id}`, { preserveScroll: true });
  };

  return (
    <AppLayout
      title={t('Master Satuan')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Satuan') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Master Satuan')}</h1>
            <p className="text-sm text-muted-foreground">{t('Daftar satuan ukuran yang digunakan pada item anggaran RKAP.')}</p>
          </div>
          <Button onClick={openCreate}>
            <Plus className="size-4 mr-1.5" />
            {t('Tambah Satuan')}
          </Button>
        </div>

        <Card>
          <CardHeader className="pb-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <CardTitle className="text-base">{t('Daftar Satuan')}</CardTitle>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  applyFilter(search, 1);
                }}
                className="flex gap-2 w-full sm:w-80"
              >
                <div className="relative flex-1">
                  <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                  <Input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder={t('Cari nama atau deskripsi...')}
                    className="pl-9"
                  />
                </div>
                <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
              </form>
            </div>
          </CardHeader>
          <CardContent className="p-0">
            <table className="w-full text-sm">
              <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                <tr>
                  <th className="px-4 py-3 text-left font-medium w-56">{t('Nama Satuan')}</th>
                  <th className="px-4 py-3 text-left font-medium">{t('Deskripsi')}</th>
                  <th className="px-4 py-3 text-right font-medium w-28">{t('Aksi')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {satuans.data.length === 0 ? (
                  <tr>
                    <td colSpan={3} className="px-4 py-10 text-center text-muted-foreground">
                      {t('Tidak ada data satuan.')}
                    </td>
                  </tr>
                ) : (
                  satuans.data.map((satuan) => (
                    <tr key={satuan.id} className="hover:bg-muted/30">
                      <td className="px-4 py-3 font-medium text-foreground">{satuan.name}</td>
                      <td className="px-4 py-3 text-muted-foreground">{satuan.description || '-'}</td>
                      <td className="px-4 py-3 text-right">
                        <div className="inline-flex items-center gap-1">
                          <Button size="sm" variant="ghost" onClick={() => openEdit(satuan)}>
                            <Pencil className="size-3.5" />
                          </Button>
                          <Button
                            size="sm"
                            variant="ghost"
                            className="text-destructive hover:text-destructive"
                            onClick={() => handleDelete(satuan)}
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
            <PaginationBar
              currentPage={satuans.current_page}
              lastPage={satuans.last_page}
              total={satuans.total}
              from={satuans.from}
              to={satuans.to}
              onPageChange={(page) => applyFilter(search, page)}
            />
          </CardContent>
        </Card>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit Satuan') : t('Tambah Satuan')}</DialogTitle>
            <DialogDescription>{t('Masukkan nama satuan dan keterangan singkat.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            <div className="space-y-1.5">
              <Label htmlFor="satuan-name">{t('Nama Satuan')}</Label>
              <Input id="satuan-name" value={name} onChange={(e) => setName(e.target.value)} required />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="satuan-desc">{t('Deskripsi')}</Label>
              <textarea
                id="satuan-desc"
                rows={3}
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
    </AppLayout>
  );
}
