import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Building2, Layers, Network, Pencil, Plus, RotateCcw, Search, Settings2, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import type { BureauItem, DepartmentItem, DirectorateItem, PaginatedResult } from '@/types/master-settings';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface OrganizationProps {
  tab: 'directorates' | 'departments' | 'bureaus';
  directorates?: PaginatedResult<DirectorateItem> | { id: number; code: string; name: string }[];
  departments?: PaginatedResult<DepartmentItem> | { id: number; directorate_id: number; code: string; name: string; directorate?: { name: string } | null }[];
  bureaus?: PaginatedResult<BureauItem>;
  orgLabelMeta?: {
    defaults: { level_1: string; level_2: string; level_3: string };
    isCustom: boolean;
  };
  filters: { search: string };
}

export default function Organization({ tab, directorates, departments, bureaus, orgLabelMeta, filters }: OrganizationProps) {
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();

  const [search, setSearch] = useState(filters.search);
  const [modalOpen, setModalOpen] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [parentId, setParentId] = useState('');
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [isVerifier, setIsVerifier] = useState(false);
  const [isActive, setIsActive] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  // Labels config modal state
  const [labelsModalOpen, setLabelsModalOpen] = useState(false);
  const [label1, setLabel1] = useState(lvl1);
  const [label2, setLabel2] = useState(lvl2);
  const [label3, setLabel3] = useState(lvl3);
  const [savingLabels, setSavingLabels] = useState(false);
  const [labelErrors, setLabelErrors] = useState<Record<string, string>>({});

  const switchTab = (nextTab: string) => {
    setSearch('');
    router.get(`/settings/organization/${nextTab}`);
  };

  const applySearch = (page = 1) => {
    router.get(
      `/settings/organization/${tab}`,
      { search: search || undefined, page: page > 1 ? page : undefined },
      { preserveState: true, replace: true },
    );
  };

  const dirOptions = Array.isArray(directorates) ? directorates : [];
  const paginatedDirectorates = !Array.isArray(directorates) ? directorates : undefined;
  const deptOptions = Array.isArray(departments) ? departments : [];
  const paginatedDepartments = !Array.isArray(departments) ? departments : undefined;

  const openCreate = () => {
    setEditingId(null);
    setParentId(
      tab === 'departments'
        ? (dirOptions[0] ? String(dirOptions[0].id) : '')
        : tab === 'bureaus'
          ? (deptOptions[0] ? String(deptOptions[0].id) : '')
          : '',
    );
    setCode('');
    setName('');
    setDescription('');
    setIsVerifier(false);
    setIsActive(true);
    setErrors({});
    setModalOpen(true);
  };

  const openEditDirectorate = (d: DirectorateItem) => {
    setEditingId(d.id);
    setCode(d.code);
    setName(d.name);
    setDescription(d.description ?? '');
    setIsActive(d.is_active);
    setErrors({});
    setModalOpen(true);
  };

  const openEditDepartment = (d: DepartmentItem) => {
    setEditingId(d.id);
    setParentId(String(d.directorate_id));
    setCode(d.code);
    setName(d.name);
    setDescription(d.description ?? '');
    setIsVerifier(d.is_verifier);
    setIsActive(d.is_active);
    setErrors({});
    setModalOpen(true);
  };

  const openEditBureau = (b: BureauItem) => {
    setEditingId(b.id);
    setParentId(String(b.department_id));
    setCode(b.code);
    setName(b.name);
    setDescription(b.description ?? '');
    setIsActive(b.is_active);
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const base = `/settings/organization/${tab}`;
    const url = editingId ? `${base}/${editingId}` : base;
    const method = editingId ? 'put' : 'post';

    const payload: Record<string, unknown> = {
      code,
      name,
      description,
      is_active: isActive,
    };

    if (tab === 'departments') {
      payload.directorate_id = Number(parentId);
      payload.is_verifier = isVerifier;
    } else if (tab === 'bureaus') {
      payload.department_id = Number(parentId);
    }

    router[method](url, payload as never, {
      preserveScroll: true,
      onSuccess: () => setModalOpen(false),
      onError: (errs) => setErrors(errs),
      onFinish: () => setSaving(false),
    });
  };

  const handleDelete = (id: number, label: string) => {
    if (!window.confirm(t(`Hapus "${label}"?`))) return;
    router.delete(`/settings/organization/${tab}/${id}`, { preserveScroll: true });
  };

  const openLabelsModal = () => {
    setLabel1(lvl1);
    setLabel2(lvl2);
    setLabel3(lvl3);
    setLabelErrors({});
    setLabelsModalOpen(true);
  };

  const handleSaveLabels = (e: FormEvent) => {
    e.preventDefault();
    setSavingLabels(true);
    router.put(
      '/settings/organization/labels',
      { level_1: label1, level_2: label2, level_3: label3 },
      {
        preserveScroll: true,
        onSuccess: () => setLabelsModalOpen(false),
        onError: (errs) => setLabelErrors(errs),
        onFinish: () => setSavingLabels(false),
      },
    );
  };

  const handleResetLabels = () => {
    setSavingLabels(true);
    router.delete('/settings/organization/labels', {
      preserveScroll: true,
      onSuccess: () => setLabelsModalOpen(false),
      onFinish: () => setSavingLabels(false),
    });
  };

  const currentLabel = tab === 'directorates' ? lvl1 : tab === 'departments' ? lvl2 : lvl3;

  return (
    <AppLayout
      title={t('Struktur Organisasi')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Struktur Organisasi') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Struktur Organisasi')}</h1>
            <p className="text-sm text-muted-foreground">
              {t('Kelola hierarki :lvl1, :lvl2, dan :lvl3.', { lvl1, lvl2, lvl3 })}
            </p>
          </div>
          <div className="flex items-center gap-2">
            <Button variant="outline" onClick={openLabelsModal}>
              <Settings2 className="size-4 mr-1.5" />
              {t('Atur Istilah')}
            </Button>
            <Button onClick={openCreate}>
              <Plus className="size-4 mr-1.5" />
              {t('Tambah :unit', { unit: currentLabel })}
            </Button>
          </div>
        </div>

        <Tabs value={tab} onValueChange={switchTab}>
          <TabsList>
            <TabsTrigger value="directorates" className="gap-1.5"><Building2 className="size-4" />{lvl1}</TabsTrigger>
            <TabsTrigger value="departments" className="gap-1.5"><Network className="size-4" />{lvl2}</TabsTrigger>
            <TabsTrigger value="bureaus" className="gap-1.5"><Layers className="size-4" />{lvl3}</TabsTrigger>
          </TabsList>

          {/* Directorates */}
          <TabsContent value="directorates">
            {paginatedDirectorates && (
              <Card>
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle className="text-base">{t('Daftar :unit', { unit: lvl1 })}</CardTitle>
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        applySearch(1);
                      }}
                      className="flex gap-2 w-full sm:w-80"
                    >
                      <div className="relative flex-1">
                        <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari kode atau nama...')} className="pl-9" />
                      </div>
                      <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                    </form>
                  </div>
                </CardHeader>
                <CardContent className="p-0">
                  <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                      <tr>
                        <th className="px-4 py-3 text-left w-32">{t('Kode')}</th>
                        <th className="px-4 py-3 text-left">{t('Nama')}</th>
                        <th className="px-4 py-3 text-center w-36">{`${lvl2} / ${t('User')}`}</th>
                        <th className="px-4 py-3 text-center w-28">{t('Status')}</th>
                        <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {paginatedDirectorates.data.map((d) => (
                        <tr key={d.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{d.code}</td>
                          <td className="px-4 py-3">
                            <div className="font-medium">{d.name}</div>
                            {d.description && <div className="text-xs text-muted-foreground">{d.description}</div>}
                          </td>
                          <td className="px-4 py-3 text-center text-xs">
                            <Badge variant="secondary">{d.departments_count ?? 0}</Badge>{' '}
                            <Badge variant="outline">{d.users_count ?? 0}</Badge>
                          </td>
                          <td className="px-4 py-3 text-center">
                            <button
                              type="button"
                              onClick={() => router.patch(`/settings/organization/directorates/${d.id}/toggle`, {}, { preserveScroll: true })}
                            >
                              <Badge variant={d.is_active ? 'default' : 'secondary'}>
                                {d.is_active ? t('Aktif') : t('Nonaktif')}
                              </Badge>
                            </button>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEditDirectorate(d)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button size="sm" variant="ghost" className="text-destructive hover:text-destructive" onClick={() => handleDelete(d.id, d.name)}>
                                <Trash2 className="size-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <PaginationBar
                    currentPage={paginatedDirectorates.current_page}
                    lastPage={paginatedDirectorates.last_page}
                    total={paginatedDirectorates.total}
                    from={paginatedDirectorates.from}
                    to={paginatedDirectorates.to}
                    onPageChange={applySearch}
                  />
                </CardContent>
              </Card>
            )}
          </TabsContent>

          {/* Departments */}
          <TabsContent value="departments">
            {paginatedDepartments && (
              <Card>
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle className="text-base">{t('Daftar :unit', { unit: lvl2 })}</CardTitle>
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        applySearch(1);
                      }}
                      className="flex gap-2 w-full sm:w-80"
                    >
                      <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari kode atau nama...')} />
                      <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                    </form>
                  </div>
                </CardHeader>
                <CardContent className="p-0">
                  <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                      <tr>
                        <th className="px-4 py-3 text-left w-32">{t('Kode')}</th>
                        <th className="px-4 py-3 text-left">{t('Nama')}</th>
                        <th className="px-4 py-3 text-left">{lvl1}</th>
                        <th className="px-4 py-3 text-center w-28">{t('Verifikator')}</th>
                        <th className="px-4 py-3 text-center w-24">{t('Status')}</th>
                        <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {paginatedDepartments.data.map((d) => (
                        <tr key={d.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{d.code}</td>
                          <td className="px-4 py-3 font-medium">{d.name}</td>
                          <td className="px-4 py-3 text-xs text-muted-foreground">{d.directorate?.name ?? '-'}</td>
                          <td className="px-4 py-3 text-center">
                            {d.is_verifier && <Badge variant="default">Verifier</Badge>}
                          </td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant={d.is_active ? 'default' : 'secondary'}>
                              {d.is_active ? t('Aktif') : t('Nonaktif')}
                            </Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEditDepartment(d)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button size="sm" variant="ghost" className="text-destructive hover:text-destructive" onClick={() => handleDelete(d.id, d.name)}>
                                <Trash2 className="size-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <PaginationBar
                    currentPage={paginatedDepartments.current_page}
                    lastPage={paginatedDepartments.last_page}
                    total={paginatedDepartments.total}
                    from={paginatedDepartments.from}
                    to={paginatedDepartments.to}
                    onPageChange={applySearch}
                  />
                </CardContent>
              </Card>
            )}
          </TabsContent>

          {/* Bureaus */}
          <TabsContent value="bureaus">
            {bureaus && (
              <Card>
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle className="text-base">{t('Daftar :unit', { unit: lvl3 })}</CardTitle>
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        applySearch(1);
                      }}
                      className="flex gap-2 w-full sm:w-80"
                    >
                      <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari kode atau nama...')} />
                      <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                    </form>
                  </div>
                </CardHeader>
                <CardContent className="p-0">
                  <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                      <tr>
                        <th className="px-4 py-3 text-left w-32">{t('Kode')}</th>
                        <th className="px-4 py-3 text-left">{t('Nama')}</th>
                        <th className="px-4 py-3 text-left">{`${lvl2} / ${lvl1}`}</th>
                        <th className="px-4 py-3 text-center w-24">{t('Users')}</th>
                        <th className="px-4 py-3 text-center w-24">{t('Status')}</th>
                        <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {bureaus.data.map((b) => (
                        <tr key={b.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{b.code}</td>
                          <td className="px-4 py-3 font-medium">{b.name}</td>
                          <td className="px-4 py-3 text-xs text-muted-foreground">
                            {b.department?.name ?? '-'}
                            {b.department?.directorate ? ` (${b.department.directorate.name})` : ''}
                          </td>
                          <td className="px-4 py-3 text-center"><Badge variant="outline">{b.users_count ?? 0}</Badge></td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant={b.is_active ? 'default' : 'secondary'}>
                              {b.is_active ? t('Aktif') : t('Nonaktif')}
                            </Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEditBureau(b)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button size="sm" variant="ghost" className="text-destructive hover:text-destructive" onClick={() => handleDelete(b.id, b.name)}>
                                <Trash2 className="size-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <PaginationBar
                    currentPage={bureaus.current_page}
                    lastPage={bureaus.last_page}
                    total={bureaus.total}
                    from={bureaus.from}
                    to={bureaus.to}
                    onPageChange={applySearch}
                  />
                </CardContent>
              </Card>
            )}
          </TabsContent>
        </Tabs>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editingId ? t('Edit :unit', { unit: currentLabel }) : t('Tambah :unit', { unit: currentLabel })}</DialogTitle>
            <DialogDescription>{t('Lengkapi informasi unit organisasi.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            {tab === 'departments' && (
              <div className="space-y-1.5">
                <Label>{lvl1}</Label>
                <select
                  value={parentId}
                  onChange={(e) => setParentId(e.target.value)}
                  required
                  className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('-- Pilih :unit --', { unit: lvl1 })}</option>
                  {dirOptions.map((d) => <option key={d.id} value={d.id}>{d.code} — {d.name}</option>)}
                </select>
              </div>
            )}
            {tab === 'bureaus' && (
              <div className="space-y-1.5">
                <Label>{lvl2}</Label>
                <select
                  value={parentId}
                  onChange={(e) => setParentId(e.target.value)}
                  required
                  className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('-- Pilih :unit --', { unit: lvl2 })}</option>
                  {deptOptions.map((d) => <option key={d.id} value={d.id}>{d.code} — {d.name}</option>)}
                </select>
              </div>
            )}
            <div className="space-y-1.5">
              <Label>{t('Kode')}</Label>
              <Input value={code} onChange={(e) => setCode(e.target.value)} required />
              {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
            </div>
            <div className="space-y-1.5">
              <Label>{t('Nama')}</Label>
              <Input value={name} onChange={(e) => setName(e.target.value)} required />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>
            <div className="space-y-1.5">
              <Label>{t('Deskripsi')}</Label>
              <textarea
                rows={2}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
              />
            </div>
            <div className="flex flex-wrap items-center gap-6">
              <label className="flex items-center gap-2 text-sm cursor-pointer">
                <input
                  type="checkbox"
                  checked={isActive}
                  onChange={(e) => setIsActive(e.target.checked)}
                  className="size-4 rounded border-border accent-primary"
                />
                <span>{t('Aktif')}</span>
              </label>
              {tab === 'departments' && (
                <label className="flex items-center gap-2 text-sm cursor-pointer">
                  <input
                    type="checkbox"
                    checked={isVerifier}
                    onChange={(e) => setIsVerifier(e.target.checked)}
                    className="size-4 rounded border-border accent-primary"
                  />
                  <span>{t(':unit Verifikator', { unit: lvl2 })}</span>
                </label>
              )}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setModalOpen(false)} disabled={saving}>{t('Batal')}</Button>
              <Button type="submit" disabled={saving}>{saving ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Organization Wording / Labels Modal */}
      <Dialog open={labelsModalOpen} onOpenChange={setLabelsModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('Konfigurasi Istilah Struktur Organisasi')}</DialogTitle>
            <DialogDescription>
              {t('Sesuaikan penamaan 3 level hierarki organisasi sesuai terminologi perusahaan Anda (misalnya: Divisi, Bagian, Sub Bagian).')}
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSaveLabels} className="space-y-4">
            <div className="space-y-1.5">
              <Label htmlFor="org-lvl-1">{t('Level 1 (Tingkat Atas)')}</Label>
              <Input
                id="org-lvl-1"
                value={label1}
                onChange={(e) => setLabel1(e.target.value)}
                placeholder={orgLabelMeta?.defaults.level_1 ?? 'Direktorat'}
                maxLength={50}
                required
              />
              <p className="text-xs text-muted-foreground">
                {t('Default (.env):')} {orgLabelMeta?.defaults.level_1 ?? 'Direktorat'}
              </p>
              {labelErrors.level_1 && <p className="text-xs text-destructive">{labelErrors.level_1}</p>}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="org-lvl-2">{t('Level 2 (Tingkat Menengah)')}</Label>
              <Input
                id="org-lvl-2"
                value={label2}
                onChange={(e) => setLabel2(e.target.value)}
                placeholder={orgLabelMeta?.defaults.level_2 ?? 'Departemen'}
                maxLength={50}
                required
              />
              <p className="text-xs text-muted-foreground">
                {t('Default (.env):')} {orgLabelMeta?.defaults.level_2 ?? 'Departemen'}
              </p>
              {labelErrors.level_2 && <p className="text-xs text-destructive">{labelErrors.level_2}</p>}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="org-lvl-3">{t('Level 3 (Unit Kerja / Pelaksana)')}</Label>
              <Input
                id="org-lvl-3"
                value={label3}
                onChange={(e) => setLabel3(e.target.value)}
                placeholder={orgLabelMeta?.defaults.level_3 ?? 'Biro'}
                maxLength={50}
                required
              />
              <p className="text-xs text-muted-foreground">
                {t('Default (.env):')} {orgLabelMeta?.defaults.level_3 ?? 'Biro'}
              </p>
              {labelErrors.level_3 && <p className="text-xs text-destructive">{labelErrors.level_3}</p>}
            </div>

            <div className="rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
              {t('Pratinjau hierarki:')}{' '}
              <span className="font-semibold text-foreground">
                {label1 || '-'} → {label2 || '-'} → {label3 || '-'}
              </span>
            </div>

            <DialogFooter className="gap-2 sm:justify-between">
              {orgLabelMeta?.isCustom ? (
                <Button type="button" variant="ghost" onClick={handleResetLabels} disabled={savingLabels}>
                  <RotateCcw className="size-3.5 mr-1.5" />
                  {t('Reset Default')}
                </Button>
              ) : (
                <span />
              )}
              <div className="flex items-center gap-2">
                <Button type="button" variant="outline" onClick={() => setLabelsModalOpen(false)} disabled={savingLabels}>
                  {t('Batal')}
                </Button>
                <Button type="submit" disabled={savingLabels}>
                  {savingLabels ? t('Menyimpan...') : t('Simpan')}
                </Button>
              </div>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
