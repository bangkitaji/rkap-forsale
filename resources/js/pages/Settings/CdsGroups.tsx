import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Layers, Link2, Pencil, Plus, Search, SlidersHorizontal, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type {
  CashflowGroupSimple,
  CdsGroupItem,
  CoaGroupSimple,
  PaginatedResult,
} from '@/types/master-settings';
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

interface CdsGroupsProps {
  activeTab: string;
  cdsGroups: PaginatedResult<CdsGroupItem>;
  mappedCdsGroups: PaginatedResult<CdsGroupItem>;
  allCoaGroups: CoaGroupSimple[];
  allCashflowGroups: CashflowGroupSimple[];
  filters: {
    search: string;
    search_mapping: string;
  };
}

export default function CdsGroups({
  activeTab,
  cdsGroups,
  mappedCdsGroups,
  allCoaGroups,
  allCashflowGroups,
  filters,
}: CdsGroupsProps) {
  const { t } = useTrans();

  const [tab, setTab] = useState(activeTab);
  const [search, setSearch] = useState(filters.search);
  const [searchMapping, setSearchMapping] = useState(filters.search_mapping);

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<CdsGroupItem | null>(null);
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const [mappingGroup, setMappingGroup] = useState<CdsGroupItem | null>(null);
  const [selectedCoaGroups, setSelectedCoaGroups] = useState<number[]>([]);
  const [selectedCashflowGroups, setSelectedCashflowGroups] = useState<number[]>([]);
  const [savingMapping, setSavingMapping] = useState(false);

  const navigate = (overrides: Record<string, string | number | undefined>) => {
    router.get(
      '/settings/cds-groups',
      {
        tab,
        search: search || undefined,
        search_mapping: searchMapping || undefined,
        ...overrides,
      },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setCode('');
    setName('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: CdsGroupItem) => {
    setEditing(item);
    setCode(item.code);
    setName(item.name);
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/settings/cds-groups/${editing.id}` : '/settings/cds-groups';
    const method = editing ? 'put' : 'post';
    router[method](
      url,
      { code, name },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: CdsGroupItem) => {
    if (!window.confirm(t(`Hapus CDS Group "${item.code} - ${item.name}"?`))) return;
    router.delete(`/settings/cds-groups/${item.id}`, { preserveScroll: true });
  };

  const openMappingModal = (item: CdsGroupItem) => {
    setMappingGroup(item);
    setSelectedCoaGroups((item.coa_groups ?? []).map((g) => g.id));
    setSelectedCashflowGroups((item.cashflow_groups ?? []).map((g) => g.id));
  };

  const saveMapping = () => {
    if (!mappingGroup) return;
    setSavingMapping(true);
    router.put(
      `/settings/cds-groups/${mappingGroup.id}/mapping`,
      {
        coa_group_ids: selectedCoaGroups,
        cashflow_group_ids: selectedCashflowGroups,
      },
      {
        preserveScroll: true,
        onSuccess: () => setMappingGroup(null),
        onFinish: () => setSavingMapping(false),
      },
    );
  };

  return (
    <AppLayout
      title={t('CDS Groups')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('CDS Groups') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Master CDS Groups')}</h1>
            <p className="text-sm text-muted-foreground">{t('Kelola kelompok Cash Disbursement Schedule (CDS) beserta pemetaan COA Group & Cashflow Group.')}</p>
          </div>
          {tab === 'groups' && (
            <Button onClick={openCreate}>
              <Plus className="size-4 mr-1.5" />
              {t('Tambah CDS Group')}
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
              {t('Daftar CDS Group')}
            </TabsTrigger>
            <TabsTrigger value="mapping" className="gap-1.5">
              <Link2 className="size-4" />
              {t('Pemetaan Group')}
            </TabsTrigger>
          </TabsList>

          <TabsContent value="groups">
            <Card>
              <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Data CDS Group')}</CardTitle>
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
                      <th className="px-4 py-3 text-left">{t('Nama CDS Group')}</th>
                      <th className="px-4 py-3 text-center w-44">{t('COA / CF Groups')}</th>
                      <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {cdsGroups.data.length === 0 ? (
                      <tr>
                        <td colSpan={4} className="px-4 py-10 text-center text-muted-foreground">{t('Tidak ada data.')}</td>
                      </tr>
                    ) : (
                      cdsGroups.data.map((cds) => (
                        <tr key={cds.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{cds.code}</td>
                          <td className="px-4 py-3 font-medium">{cds.name}</td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant="secondary">{(cds.coa_groups ?? []).length} COA</Badge>{' '}
                            <Badge variant="secondary">{(cds.cashflow_groups ?? []).length} CF</Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEdit(cds)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => handleDelete(cds)}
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
                  currentPage={cdsGroups.current_page}
                  lastPage={cdsGroups.last_page}
                  total={cdsGroups.total}
                  from={cdsGroups.from}
                  to={cdsGroups.to}
                  onPageChange={(page) => navigate({ groups_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="mapping">
            <Card>
              <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Pemetaan COA Group & Cashflow Group')}</CardTitle>
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      navigate({ search_mapping: searchMapping || undefined, mapping_page: 1 });
                    }}
                    className="flex gap-2 w-full sm:w-80"
                  >
                    <Input
                      value={searchMapping}
                      onChange={(e) => setSearchMapping(e.target.value)}
                      placeholder={t('Cari CDS Group...')}
                    />
                    <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                  </form>
                </div>
              </CardHeader>
              <CardContent className="p-0">
                <table className="w-full text-sm">
                  <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                    <tr>
                      <th className="px-4 py-3 text-left w-32">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left">{t('CDS Group')}</th>
                      <th className="px-4 py-3 text-left">{t('COA Groups Terhubung')}</th>
                      <th className="px-4 py-3 text-left">{t('Cashflow Groups Terhubung')}</th>
                      <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {mappedCdsGroups.data.map((cds) => (
                      <tr key={cds.id} className="hover:bg-muted/30">
                        <td className="px-4 py-3 font-mono text-xs font-semibold">{cds.code}</td>
                        <td className="px-4 py-3 font-medium">{cds.name}</td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap gap-1">
                            {(cds.coa_groups ?? []).length === 0 ? (
                              <span className="text-xs text-muted-foreground">-</span>
                            ) : (
                              (cds.coa_groups ?? []).map((g) => (
                                <Badge key={g.id} variant="outline" className="text-[11px]">{g.name}</Badge>
                              ))
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap gap-1">
                            {(cds.cashflow_groups ?? []).length === 0 ? (
                              <span className="text-xs text-muted-foreground">-</span>
                            ) : (
                              (cds.cashflow_groups ?? []).map((g) => (
                                <Badge key={g.id} variant="secondary" className="text-[11px]">{g.name}</Badge>
                              ))
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-3 text-right">
                          <Button size="sm" variant="outline" onClick={() => openMappingModal(cds)}>
                            <SlidersHorizontal className="size-3.5 mr-1" />
                            {t('Atur')}
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                <PaginationBar
                  currentPage={mappedCdsGroups.current_page}
                  lastPage={mappedCdsGroups.last_page}
                  total={mappedCdsGroups.total}
                  from={mappedCdsGroups.from}
                  to={mappedCdsGroups.to}
                  onPageChange={(page) => navigate({ mapping_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit CDS Group') : t('Tambah CDS Group')}</DialogTitle>
            <DialogDescription>{t('Lengkapi kode dan nama CDS Group.')}</DialogDescription>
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
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setModalOpen(false)} disabled={saving}>{t('Batal')}</Button>
              <Button type="submit" disabled={saving}>{saving ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={!!mappingGroup} onOpenChange={(v) => !v && setMappingGroup(null)}>
        <DialogContent className="sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>{t('Pemetaan Group ke CDS')}</DialogTitle>
            <DialogDescription>{mappingGroup ? `${mappingGroup.code} — ${mappingGroup.name}` : ''}</DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div className="space-y-2">
              <Label>{t('COA Groups')}</Label>
              <div className="max-h-64 overflow-y-auto rounded-md border border-border divide-y divide-border">
                {allCoaGroups.map((g) => (
                  <label key={g.id} className="flex items-center gap-2.5 px-3 py-2 text-xs cursor-pointer hover:bg-muted/40">
                    <input
                      type="checkbox"
                      checked={selectedCoaGroups.includes(g.id)}
                      onChange={() =>
                        setSelectedCoaGroups((prev) =>
                          prev.includes(g.id) ? prev.filter((id) => id !== g.id) : [...prev, g.id],
                        )
                      }
                      className="size-4 rounded border-border accent-primary"
                    />
                    <span className="font-mono font-semibold">{g.code}</span>
                    <span className="truncate">{g.name}</span>
                  </label>
                ))}
              </div>
            </div>
            <div className="space-y-2">
              <Label>{t('Cashflow Groups')}</Label>
              <div className="max-h-64 overflow-y-auto rounded-md border border-border divide-y divide-border">
                {allCashflowGroups.map((g) => (
                  <label key={g.id} className="flex items-center gap-2.5 px-3 py-2 text-xs cursor-pointer hover:bg-muted/40">
                    <input
                      type="checkbox"
                      checked={selectedCashflowGroups.includes(g.id)}
                      onChange={() =>
                        setSelectedCashflowGroups((prev) =>
                          prev.includes(g.id) ? prev.filter((id) => id !== g.id) : [...prev, g.id],
                        )
                      }
                      className="size-4 rounded border-border accent-primary"
                    />
                    <span className="font-mono font-semibold">{g.code}</span>
                    <span className="truncate">{g.name}</span>
                  </label>
                ))}
              </div>
            </div>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setMappingGroup(null)} disabled={savingMapping}>{t('Batal')}</Button>
            <Button type="button" onClick={saveMapping} disabled={savingMapping}>
              {savingMapping ? t('Menyimpan...') : t('Simpan Pemetaan')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
