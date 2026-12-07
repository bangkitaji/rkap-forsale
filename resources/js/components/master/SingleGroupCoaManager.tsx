import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Layers, Link2, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useTrans } from '@/lib/i18n';
import type { CoaItem, PaginatedResult } from '@/types/master-settings';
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

export interface GenericGroupRow {
  id: number;
  code: string;
  name: string;
  description?: string | null;
  coas_count?: number;
}

interface SingleGroupCoaManagerProps {
  baseUrl: string;
  groupCrudUrl: string;
  mapUrl: string;
  pageTitle: string;
  pageSubtitle: string;
  groupLabel: string;
  activeTab: string;
  groups: PaginatedResult<GenericGroupRow>;
  coas: PaginatedResult<CoaItem>;
  allGroups: { id: number; code: string; name: string }[];
  getAssignedGroup: (coa: CoaItem) => { id: number; code: string; name: string } | null | undefined;
  groupFilterParam: string;
  payloadGroupIdKey: 'coa_group_id' | 'cashflow_group_id';
  filters: {
    search: string;
    search_mapping: string;
    filter_group: string;
  };
}

export function SingleGroupCoaManager({
  baseUrl,
  groupCrudUrl,
  mapUrl,
  pageTitle,
  pageSubtitle,
  groupLabel,
  activeTab,
  groups,
  coas,
  allGroups,
  getAssignedGroup,
  groupFilterParam,
  payloadGroupIdKey,
  filters,
}: SingleGroupCoaManagerProps) {
  const { t } = useTrans();

  const [tab, setTab] = useState(activeTab);
  const [search, setSearch] = useState(filters.search);
  const [searchMapping, setSearchMapping] = useState(filters.search_mapping);
  const [filterGroup, setFilterGroup] = useState(filters.filter_group);
  const [selectedCoas, setSelectedCoas] = useState<number[]>([]);
  const [bulkGroupId, setBulkGroupId] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<GenericGroupRow | null>(null);
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const navigate = (overrides: Record<string, string | number | undefined>) => {
    router.get(
      baseUrl,
      {
        tab,
        search: search || undefined,
        search_mapping: searchMapping || undefined,
        [groupFilterParam]: filterGroup || undefined,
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

  const openEdit = (item: GenericGroupRow) => {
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
    const url = editing ? `${groupCrudUrl}/${editing.id}` : groupCrudUrl;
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

  const handleDelete = (item: GenericGroupRow) => {
    if (!window.confirm(t(`Hapus ${groupLabel} "${item.code} - ${item.name}"?`))) return;
    router.delete(`${groupCrudUrl}/${item.id}`, { preserveScroll: true });
  };

  const handleSingleMap = (coaId: number, targetGroupId: string) => {
    router.post(
      mapUrl,
      {
        coa_ids: [coaId],
        [payloadGroupIdKey]: targetGroupId ? Number(targetGroupId) : null,
      },
      { preserveScroll: true },
    );
  };

  const handleBulkMap = () => {
    if (selectedCoas.length === 0) return;
    router.post(
      mapUrl,
      {
        coa_ids: selectedCoas,
        [payloadGroupIdKey]: bulkGroupId ? Number(bulkGroupId) : null,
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

  const pageIds = coas.data.map((c) => c.id);
  const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedCoas.includes(id));

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-foreground">{pageTitle}</h1>
          <p className="text-sm text-muted-foreground">{pageSubtitle}</p>
        </div>
        {tab === 'groups' && (
          <Button onClick={openCreate}>
            <Plus className="size-4 mr-1.5" />
            {t(`Tambah ${groupLabel}`)}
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
            {t(`Daftar ${groupLabel}`)}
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
                <CardTitle className="text-base">{t(`Data ${groupLabel}`)}</CardTitle>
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
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                    <tr>
                      <th className="px-4 py-3 text-left font-medium w-40">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left font-medium">{t('Nama')}</th>
                      <th className="px-4 py-3 text-left font-medium">{t('Deskripsi')}</th>
                      <th className="px-4 py-3 text-center font-medium w-32">{t('Jumlah COA')}</th>
                      <th className="px-4 py-3 text-right font-medium w-28">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {groups.data.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">
                          {t('Tidak ada data.')}
                        </td>
                      </tr>
                    ) : (
                      groups.data.map((g) => (
                        <tr key={g.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{g.code}</td>
                          <td className="px-4 py-3 font-medium text-foreground">{g.name}</td>
                          <td className="px-4 py-3 text-xs text-muted-foreground">{g.description || '-'}</td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant="secondary">{g.coas_count ?? 0}</Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEdit(g)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => handleDelete(g)}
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
                currentPage={groups.current_page}
                lastPage={groups.last_page}
                total={groups.total}
                from={groups.from}
                to={groups.to}
                onPageChange={(page) => navigate({ groups_page: page })}
              />
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="mapping">
          <Card>
            <CardHeader className="pb-3 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <CardTitle className="text-base">{t(`Pemetaan COA ke ${groupLabel}`)}</CardTitle>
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
                      navigate({ [groupFilterParam]: e.target.value || undefined, mapping_page: 1 });
                    }}
                    className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                  >
                    <option value="">{t('Semua Status')}</option>
                    <option value="unmapped">{t('Belum Dipetakan')}</option>
                    {allGroups.map((g) => (
                      <option key={g.id} value={g.id}>
                        {g.code} — {g.name}
                      </option>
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
                  <span className="text-xs font-medium text-foreground">
                    {selectedCoas.length} {t('COA dipilih')}
                  </span>
                  <select
                    value={bulkGroupId}
                    onChange={(e) => setBulkGroupId(e.target.value)}
                    className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                  >
                    <option value="">{t('-- Lepas Pemetaan --')}</option>
                    {allGroups.map((g) => (
                      <option key={g.id} value={g.id}>
                        {g.code} — {g.name}
                      </option>
                    ))}
                  </select>
                  <Button size="sm" onClick={handleBulkMap}>
                    {t('Terapkan Massal')}
                  </Button>
                </div>
              )}
            </CardHeader>
            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                    <tr>
                      <th className="px-4 py-3 w-10">
                        <input
                          type="checkbox"
                          checked={allPageSelected}
                          onChange={(e) =>
                            setSelectedCoas(e.target.checked ? pageIds : [])
                          }
                          className="size-4 rounded border-border accent-primary"
                        />
                      </th>
                      <th className="px-4 py-3 text-left w-36">{t('Kode COA')}</th>
                      <th className="px-4 py-3 text-left">{t('Nama COA')}</th>
                      <th className="px-4 py-3 text-left w-72">{t(groupLabel)}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {coas.data.length === 0 ? (
                      <tr>
                        <td colSpan={4} className="px-4 py-10 text-center text-muted-foreground">
                          {t('Tidak ada data COA.')}
                        </td>
                      </tr>
                    ) : (
                      coas.data.map((coa) => {
                        const assigned = getAssignedGroup(coa);
                        return (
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
                              <select
                                value={assigned?.id ? String(assigned.id) : ''}
                                onChange={(e) => handleSingleMap(coa.id, e.target.value)}
                                className="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                              >
                                <option value="">{t('-- Belum Dipetakan --')}</option>
                                {allGroups.map((g) => (
                                  <option key={g.id} value={g.id}>
                                    {g.code} — {g.name}
                                  </option>
                                ))}
                              </select>
                            </td>
                          </tr>
                        );
                      })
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
                onPageChange={(page) => navigate({ mapping_page: page })}
              />
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? t(`Edit ${groupLabel}`) : t(`Tambah ${groupLabel}`)}</DialogTitle>
            <DialogDescription>{t('Lengkapi kode, nama, dan deskripsi group.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            <div className="space-y-1.5">
              <Label htmlFor="grp-code">{t('Kode')}</Label>
              <Input id="grp-code" value={code} onChange={(e) => setCode(e.target.value)} required />
              {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="grp-name">{t('Nama')}</Label>
              <Input id="grp-name" value={name} onChange={(e) => setName(e.target.value)} required />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="grp-desc">{t('Deskripsi')}</Label>
              <textarea
                id="grp-desc"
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
    </div>
  );
}
