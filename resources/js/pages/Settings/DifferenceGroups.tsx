import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Layers, Link2, Pencil, Plus, Search, SlidersHorizontal, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { CoaItem, DifferenceGroupSimple, PaginatedResult } from '@/types/master-settings';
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

interface DifferenceGroupsProps {
  activeTab: string;
  differenceGroups: PaginatedResult<DifferenceGroupSimple>;
  coas: PaginatedResult<CoaItem>;
  allDifferenceGroups: DifferenceGroupSimple[];
  filters: {
    search: string;
    search_mapping: string;
    filter_difference_group: string;
  };
}

export default function DifferenceGroups({
  activeTab,
  differenceGroups,
  coas,
  allDifferenceGroups,
  filters,
}: DifferenceGroupsProps) {
  const { t } = useTrans();

  const [tab, setTab] = useState(activeTab);
  const [search, setSearch] = useState(filters.search);
  const [searchMapping, setSearchMapping] = useState(filters.search_mapping);
  const [filterGroup, setFilterGroup] = useState(filters.filter_difference_group);
  const [selectedCoas, setSelectedCoas] = useState<number[]>([]);
  const [bulkGroupId, setBulkGroupId] = useState('');

  // CRUD Modal
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<DifferenceGroupSimple | null>(null);
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  // Multi-group mapping modal per COA
  const [mappingCoa, setMappingCoa] = useState<CoaItem | null>(null);
  const [tempGroups, setTempGroups] = useState<number[]>([]);
  const [savingMapping, setSavingMapping] = useState(false);

  const navigate = (overrides: Record<string, string | number | undefined>) => {
    router.get(
      '/settings/difference-groups',
      {
        tab,
        search: search || undefined,
        search_mapping: searchMapping || undefined,
        filter_difference_group: filterGroup || undefined,
        ...overrides,
      },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setCode('');
    setName('');
    setDescription('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: DifferenceGroupSimple) => {
    setEditing(item);
    setCode(item.code);
    setName(item.name);
    setDescription(item.description ?? '');
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/settings/difference-groups/${editing.id}` : '/settings/difference-groups';
    const method = editing ? 'put' : 'post';
    router[method](
      url,
      { code, name, description },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: DifferenceGroupSimple) => {
    if (!window.confirm(t(`Hapus Group Difference "${item.code} - ${item.name}"?`))) return;
    router.delete(`/settings/difference-groups/${item.id}`, { preserveScroll: true });
  };

  const handleBulkMap = () => {
    if (selectedCoas.length === 0) return;
    router.post(
      '/settings/difference-groups/bulk-map',
      {
        coa_ids: selectedCoas,
        difference_group_id: bulkGroupId ? Number(bulkGroupId) : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setSelectedCoas([]);
          setBulkGroupId('');
        },
      },
    );
  };

  const openCoaMappingModal = (coa: CoaItem) => {
    setMappingCoa(coa);
    setTempGroups((coa.difference_groups ?? []).map((g) => g.id));
  };

  const saveCoaMapping = () => {
    if (!mappingCoa) return;
    setSavingMapping(true);
    router.put(
      `/settings/difference-groups/coa/${mappingCoa.id}`,
      { difference_group_ids: tempGroups },
      {
        preserveScroll: true,
        onSuccess: () => setMappingCoa(null),
        onFinish: () => setSavingMapping(false),
      },
    );
  };

  const pageIds = coas.data.map((c) => c.id);
  const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedCoas.includes(id));

  return (
    <AppLayout
      title={t('Difference Groups')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Difference Groups') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Master Group Difference')}</h1>
            <p className="text-sm text-muted-foreground">{t('Kelola kelompok koreksi fiskal / difference dan pemetaannya pada COA.')}</p>
          </div>
          {tab === 'groups' && (
            <Button onClick={openCreate}>
              <Plus className="size-4 mr-1.5" />
              {t('Tambah Group Difference')}
            </Button>
          )}
        </div>

        <Tabs
          value={tab}
          onValueChange={(nextTab) => {
            setTab(nextTab);
            navigate({ tab: nextTab });
          }}
        >
          <TabsList>
            <TabsTrigger value="groups" className="gap-1.5">
              <Layers className="size-4" />
              {t('Daftar Difference Group')}
            </TabsTrigger>
            <TabsTrigger value="mapping" className="gap-1.5">
              <Link2 className="size-4" />
              {t('Pemetaan COA')}
            </TabsTrigger>
          </TabsList>

          <TabsContent value="groups">
            <Card>
              <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Data Difference Group')}</CardTitle>
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      navigate({ search: search || undefined, groups_page: 1 });
                    }}
                    className="flex gap-2 w-full sm:w-80"
                  >
                    <div className="relative flex-1">
                      <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                      <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder={t('Cari kode atau nama...')}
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
                      <th className="px-4 py-3 text-left w-36">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left">{t('Nama')}</th>
                      <th className="px-4 py-3 text-left">{t('Deskripsi')}</th>
                      <th className="px-4 py-3 text-center w-32">{t('Jumlah COA')}</th>
                      <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {differenceGroups.data.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">{t('Tidak ada data.')}</td>
                      </tr>
                    ) : (
                      differenceGroups.data.map((dg) => (
                        <tr key={dg.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{dg.code}</td>
                          <td className="px-4 py-3 font-medium">{dg.name}</td>
                          <td className="px-4 py-3 text-xs text-muted-foreground">{dg.description || '-'}</td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant="secondary">{dg.coas_count ?? 0}</Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEdit(dg)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => handleDelete(dg)}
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
                  currentPage={differenceGroups.current_page}
                  lastPage={differenceGroups.last_page}
                  total={differenceGroups.total}
                  from={differenceGroups.from}
                  to={differenceGroups.to}
                  onPageChange={(page) => navigate({ groups_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="mapping">
            <Card>
              <CardHeader className="pb-3 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Pemetaan Multi-Group Difference per COA')}</CardTitle>
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      navigate({ search_mapping: searchMapping || undefined, mapping_page: 1 });
                    }}
                    className="flex flex-wrap items-center gap-2"
                  >
                    <select
                      value={filterGroup}
                      onChange={(e) => {
                        setFilterGroup(e.target.value);
                        navigate({ filter_difference_group: e.target.value || undefined, mapping_page: 1 });
                      }}
                      className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('Semua Status')}</option>
                      <option value="unmapped">{t('Belum Dipetakan')}</option>
                      {allDifferenceGroups.map((dg) => (
                        <option key={dg.id} value={dg.id}>{dg.code} — {dg.name}</option>
                      ))}
                    </select>
                    <Input
                      value={searchMapping}
                      onChange={(e) => setSearchMapping(e.target.value)}
                      placeholder={t('Cari kode/nama COA...')}
                      className="w-56"
                    />
                    <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                  </form>
                </div>

                {selectedCoas.length > 0 && (
                  <div className="flex flex-wrap items-center gap-3 rounded-lg border border-primary/25 bg-primary/5 px-3 py-2">
                    <span className="text-xs font-medium">{selectedCoas.length} {t('COA dipilih')}</span>
                    <select
                      value={bulkGroupId}
                      onChange={(e) => setBulkGroupId(e.target.value)}
                      className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                    >
                      <option value="">{t('-- Kosongkan Pemetaan --')}</option>
                      {allDifferenceGroups.map((dg) => (
                        <option key={dg.id} value={dg.id}>{dg.code} — {dg.name}</option>
                      ))}
                    </select>
                    <Button size="sm" onClick={handleBulkMap}>{t('Tambahkan Massal')}</Button>
                  </div>
                )}
              </CardHeader>
              <CardContent className="p-0">
                <table className="w-full text-sm">
                  <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                    <tr>
                      <th className="px-4 py-3 w-10">
                        <input
                          type="checkbox"
                          checked={allPageSelected}
                          onChange={(e) => setSelectedCoas(e.target.checked ? pageIds : [])}
                          className="size-4 rounded border-border accent-primary"
                        />
                      </th>
                      <th className="px-4 py-3 text-left w-36">{t('Kode COA')}</th>
                      <th className="px-4 py-3 text-left">{t('Nama COA')}</th>
                      <th className="px-4 py-3 text-left">{t('Difference Groups')}</th>
                      <th className="px-4 py-3 text-right w-32">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {coas.data.map((coa) => (
                      <tr key={coa.id} className="hover:bg-muted/30">
                        <td className="px-4 py-2.5">
                          <input
                            type="checkbox"
                            checked={selectedCoas.includes(coa.id)}
                            onChange={() =>
                              setSelectedCoas((prev) =>
                                prev.includes(coa.id) ? prev.filter((id) => id !== coa.id) : [...prev, coa.id],
                              )
                            }
                            className="size-4 rounded border-border accent-primary"
                          />
                        </td>
                        <td className="px-4 py-2.5 font-mono text-xs font-semibold">{coa.code}</td>
                        <td className="px-4 py-2.5">{coa.title}</td>
                        <td className="px-4 py-2.5">
                          <div className="flex flex-wrap gap-1">
                            {(coa.difference_groups ?? []).length === 0 ? (
                              <span className="text-xs text-muted-foreground">-</span>
                            ) : (
                              (coa.difference_groups ?? []).map((dg) => (
                                <Badge key={dg.id} variant="secondary" className="text-[11px]">{dg.code} - {dg.name}</Badge>
                              ))
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-2.5 text-right">
                          <Button size="sm" variant="outline" onClick={() => openCoaMappingModal(coa)}>
                            <SlidersHorizontal className="size-3.5 mr-1" />
                            {t('Atur')}
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                <PaginationBar
                  currentPage={coas.current_page}
                  lastPage={coas.last_page}
                  total={coas.total}
                  from={coas.from}
                  to={coas.to}
                  onPageChange={(page) => navigate({ mapping_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>

      {/* CRUD Dialog */}
      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit Difference Group') : t('Tambah Difference Group')}</DialogTitle>
            <DialogDescription>{t('Lengkapi kode dan nama group.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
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
                rows={3}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
              />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setModalOpen(false)} disabled={saving}>{t('Batal')}</Button>
              <Button type="submit" disabled={saving}>{saving ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Multi-select COA Difference Mapping Dialog */}
      <Dialog open={!!mappingCoa} onOpenChange={(v) => !v && setMappingCoa(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('Atur Difference Group COA')}</DialogTitle>
            <DialogDescription>
              {mappingCoa ? `${mappingCoa.code} — ${mappingCoa.title}` : ''}
            </DialogDescription>
          </DialogHeader>
          <div className="max-h-72 overflow-y-auto rounded-md border border-border divide-y divide-border">
            {allDifferenceGroups.map((dg) => (
              <label key={dg.id} className="flex items-center gap-3 px-3 py-2.5 text-sm cursor-pointer hover:bg-muted/40">
                <input
                  type="checkbox"
                  checked={tempGroups.includes(dg.id)}
                  onChange={() =>
                    setTempGroups((prev) =>
                      prev.includes(dg.id) ? prev.filter((id) => id !== dg.id) : [...prev, dg.id],
                    )
                  }
                  className="size-4 rounded border-border accent-primary"
                />
                <span className="font-mono text-xs font-semibold w-24 shrink-0">{dg.code}</span>
                <span>{dg.name}</span>
              </label>
            ))}
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setMappingCoa(null)} disabled={savingMapping}>{t('Batal')}</Button>
            <Button type="button" onClick={saveCoaMapping} disabled={savingMapping}>
              {savingMapping ? t('Menyimpan...') : t('Simpan Pemetaan')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
