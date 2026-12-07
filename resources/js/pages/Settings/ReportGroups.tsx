import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Layers, Link2, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type {
  CashflowGroupSimple,
  CoaGroupSimple,
  PaginatedResult,
  ReportGroupItem,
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

interface ReportGroupsProps {
  activeTab: string;
  reportGroups: PaginatedResult<ReportGroupItem>;
  coaGroups: PaginatedResult<CoaGroupSimple>;
  cashflowGroups: PaginatedResult<CashflowGroupSimple>;
  allReportGroups: ReportGroupItem[];
  filters: {
    search: string;
    search_mapping: string;
    filter_report_group: string;
    search_cashflow: string;
    filter_cashflow_report_group: string;
  };
}

export default function ReportGroups({
  activeTab,
  reportGroups,
  coaGroups,
  cashflowGroups,
  allReportGroups,
  filters,
}: ReportGroupsProps) {
  const { t } = useTrans();

  const [tab, setTab] = useState(activeTab);
  const [search, setSearch] = useState(filters.search);
  const [searchMapping, setSearchMapping] = useState(filters.search_mapping);
  const [filterReportGroup, setFilterReportGroup] = useState(filters.filter_report_group);
  const [searchCashflow, setSearchCashflow] = useState(filters.search_cashflow);
  const [filterCashflowRg, setFilterCashflowRg] = useState(filters.filter_cashflow_report_group);

  const [selectedCoaGroups, setSelectedCoaGroups] = useState<number[]>([]);
  const [bulkCoaRg, setBulkCoaRg] = useState('');
  const [selectedCashflowGroups, setSelectedCashflowGroups] = useState<number[]>([]);
  const [bulkCfRg, setBulkCfRg] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<ReportGroupItem | null>(null);
  const [code, setCode] = useState('');
  const [type, setType] = useState<'PL' | 'BS' | 'CF'>('PL');
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const navigate = (overrides: Record<string, string | number | undefined>) => {
    router.get(
      '/settings/report-groups',
      {
        tab,
        search: search || undefined,
        search_mapping: searchMapping || undefined,
        filter_report_group: filterReportGroup || undefined,
        search_cashflow: searchCashflow || undefined,
        filter_cashflow_report_group: filterCashflowRg || undefined,
        ...overrides,
      },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setCode('');
    setType('PL');
    setName('');
    setDescription('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: ReportGroupItem) => {
    setEditing(item);
    setCode(item.code);
    setType(item.type);
    setName(item.name);
    setDescription(item.description ?? '');
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/settings/report-groups/${editing.id}` : '/settings/report-groups';
    const method = editing ? 'put' : 'post';
    router[method](
      url,
      { code, type, name, description },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: ReportGroupItem) => {
    if (!window.confirm(t(`Hapus Report Group "${item.code} - ${item.name}"?`))) return;
    router.delete(`/settings/report-groups/${item.id}`, { preserveScroll: true });
  };

  const mapCoaGroups = (ids: number[], reportGroupId: string, clearSelection = false) => {
    if (ids.length === 0) return;
    router.post(
      '/settings/report-groups/map-coa-groups',
      {
        coa_group_ids: ids,
        report_group_id: reportGroupId ? Number(reportGroupId) : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          if (clearSelection) {
            setSelectedCoaGroups([]);
            setBulkCoaRg('');
          }
        },
      },
    );
  };

  const mapCashflowGroups = (ids: number[], reportGroupId: string, clearSelection = false) => {
    if (ids.length === 0) return;
    router.post(
      '/settings/report-groups/map-cashflow-groups',
      {
        cashflow_group_ids: ids,
        report_group_id: reportGroupId ? Number(reportGroupId) : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          if (clearSelection) {
            setSelectedCashflowGroups([]);
            setBulkCfRg('');
          }
        },
      },
    );
  };

  const coaPageIds = coaGroups.data.map((g) => g.id);
  const allCoaPageSelected = coaPageIds.length > 0 && coaPageIds.every((id) => selectedCoaGroups.includes(id));

  const cfPageIds = cashflowGroups.data.map((g) => g.id);
  const allCfPageSelected = cfPageIds.length > 0 && cfPageIds.every((id) => selectedCashflowGroups.includes(id));

  return (
    <AppLayout
      title={t('Report Groups')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Report Groups') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Master Report Groups')}</h1>
            <p className="text-sm text-muted-foreground">{t('Kelompok laporan (PL, BS, CF) beserta pemetaan COA Group & Cashflow Group.')}</p>
          </div>
          {tab === 'groups' && (
            <Button onClick={openCreate}>
              <Plus className="size-4 mr-1.5" />
              {t('Tambah Report Group')}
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
              {t('Daftar Report Group')}
            </TabsTrigger>
            <TabsTrigger value="mapping" className="gap-1.5">
              <Link2 className="size-4" />
              {t('Pemetaan COA Group')}
            </TabsTrigger>
            <TabsTrigger value="cashflow" className="gap-1.5">
              <Link2 className="size-4" />
              {t('Pemetaan Cashflow Group')}
            </TabsTrigger>
          </TabsList>

          {/* Tab 1: Report Groups CRUD */}
          <TabsContent value="groups">
            <Card>
              <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Data Report Group')}</CardTitle>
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
                        placeholder={t('Cari kode, nama, tipe...')}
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
                      <th className="px-4 py-3 text-center w-24">{t('Tipe')}</th>
                      <th className="px-4 py-3 text-left">{t('Nama')}</th>
                      <th className="px-4 py-3 text-center w-36">{t('COA / CF Groups')}</th>
                      <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {reportGroups.data.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-4 py-10 text-center text-muted-foreground">{t('Tidak ada data.')}</td>
                      </tr>
                    ) : (
                      reportGroups.data.map((rg) => (
                        <tr key={rg.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs font-semibold">{rg.code}</td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant="outline">{rg.type}</Badge>
                          </td>
                          <td className="px-4 py-3">
                            <div className="font-medium text-foreground">{rg.name}</div>
                            {rg.description && <div className="text-xs text-muted-foreground">{rg.description}</div>}
                          </td>
                          <td className="px-4 py-3 text-center text-xs text-muted-foreground">
                            <Badge variant="secondary">{rg.coa_groups_count ?? 0} COA</Badge>{' '}
                            <Badge variant="secondary">{rg.cashflow_groups_count ?? 0} CF</Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openEdit(rg)}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => handleDelete(rg)}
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
                  currentPage={reportGroups.current_page}
                  lastPage={reportGroups.last_page}
                  total={reportGroups.total}
                  from={reportGroups.from}
                  to={reportGroups.to}
                  onPageChange={(page) => navigate({ groups_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>

          {/* Tab 2: COA Group -> Report Group */}
          <TabsContent value="mapping">
            <Card>
              <CardHeader className="pb-3 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Pemetaan COA Group ke Report Group')}</CardTitle>
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      navigate({ search_mapping: searchMapping || undefined, mapping_page: 1 });
                    }}
                    className="flex flex-wrap items-center gap-2"
                  >
                    <select
                      value={filterReportGroup}
                      onChange={(e) => {
                        setFilterReportGroup(e.target.value);
                        navigate({ filter_report_group: e.target.value || undefined, mapping_page: 1 });
                      }}
                      className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('Semua Report Group')}</option>
                      <option value="unmapped">{t('Belum Dipetakan')}</option>
                      {allReportGroups.map((rg) => (
                        <option key={rg.id} value={rg.id}>[{rg.type}] {rg.name}</option>
                      ))}
                    </select>
                    <Input
                      value={searchMapping}
                      onChange={(e) => setSearchMapping(e.target.value)}
                      placeholder={t('Cari COA Group...')}
                      className="w-52"
                    />
                    <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                  </form>
                </div>

                {selectedCoaGroups.length > 0 && (
                  <div className="flex flex-wrap items-center gap-3 rounded-lg border border-primary/25 bg-primary/5 px-3 py-2">
                    <span className="text-xs font-medium">{selectedCoaGroups.length} {t('COA Group dipilih')}</span>
                    <select
                      value={bulkCoaRg}
                      onChange={(e) => setBulkCoaRg(e.target.value)}
                      className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                    >
                      <option value="">{t('-- Lepas Pemetaan --')}</option>
                      {allReportGroups.map((rg) => (
                        <option key={rg.id} value={rg.id}>[{rg.type}] {rg.name}</option>
                      ))}
                    </select>
                    <Button size="sm" onClick={() => mapCoaGroups(selectedCoaGroups, bulkCoaRg, true)}>
                      {t('Terapkan Massal')}
                    </Button>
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
                          checked={allCoaPageSelected}
                          onChange={(e) => setSelectedCoaGroups(e.target.checked ? coaPageIds : [])}
                          className="size-4 rounded border-border accent-primary"
                        />
                      </th>
                      <th className="px-4 py-3 text-left w-36">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left">{t('Nama COA Group')}</th>
                      <th className="px-4 py-3 text-left w-72">{t('Report Group')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {coaGroups.data.map((cg) => (
                      <tr key={cg.id} className="hover:bg-muted/30">
                        <td className="px-4 py-2.5">
                          <input
                            type="checkbox"
                            checked={selectedCoaGroups.includes(cg.id)}
                            onChange={() =>
                              setSelectedCoaGroups((prev) =>
                                prev.includes(cg.id) ? prev.filter((id) => id !== cg.id) : [...prev, cg.id],
                              )
                            }
                            className="size-4 rounded border-border accent-primary"
                          />
                        </td>
                        <td className="px-4 py-2.5 font-mono text-xs font-semibold">{cg.code}</td>
                        <td className="px-4 py-2.5">{cg.name}</td>
                        <td className="px-4 py-2.5">
                          <select
                            value={cg.report_group_id ? String(cg.report_group_id) : ''}
                            onChange={(e) => mapCoaGroups([cg.id], e.target.value)}
                            className="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                          >
                            <option value="">{t('-- Belum Dipetakan --')}</option>
                            {allReportGroups.map((rg) => (
                              <option key={rg.id} value={rg.id}>[{rg.type}] {rg.name}</option>
                            ))}
                          </select>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                <PaginationBar
                  currentPage={coaGroups.current_page}
                  lastPage={coaGroups.last_page}
                  total={coaGroups.total}
                  from={coaGroups.from}
                  to={coaGroups.to}
                  onPageChange={(page) => navigate({ mapping_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>

          {/* Tab 3: Cashflow Group -> Report Group */}
          <TabsContent value="cashflow">
            <Card>
              <CardHeader className="pb-3 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <CardTitle className="text-base">{t('Pemetaan Cashflow Group ke Report Group')}</CardTitle>
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      navigate({ search_cashflow: searchCashflow || undefined, cashflow_page: 1 });
                    }}
                    className="flex flex-wrap items-center gap-2"
                  >
                    <select
                      value={filterCashflowRg}
                      onChange={(e) => {
                        setFilterCashflowRg(e.target.value);
                        navigate({ filter_cashflow_report_group: e.target.value || undefined, cashflow_page: 1 });
                      }}
                      className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('Semua Report Group')}</option>
                      <option value="unmapped">{t('Belum Dipetakan')}</option>
                      {allReportGroups.map((rg) => (
                        <option key={rg.id} value={rg.id}>[{rg.type}] {rg.name}</option>
                      ))}
                    </select>
                    <Input
                      value={searchCashflow}
                      onChange={(e) => setSearchCashflow(e.target.value)}
                      placeholder={t('Cari Cashflow Group...')}
                      className="w-52"
                    />
                    <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                  </form>
                </div>

                {selectedCashflowGroups.length > 0 && (
                  <div className="flex flex-wrap items-center gap-3 rounded-lg border border-primary/25 bg-primary/5 px-3 py-2">
                    <span className="text-xs font-medium">{selectedCashflowGroups.length} {t('Cashflow Group dipilih')}</span>
                    <select
                      value={bulkCfRg}
                      onChange={(e) => setBulkCfRg(e.target.value)}
                      className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                    >
                      <option value="">{t('-- Lepas Pemetaan --')}</option>
                      {allReportGroups.map((rg) => (
                        <option key={rg.id} value={rg.id}>[{rg.type}] {rg.name}</option>
                      ))}
                    </select>
                    <Button size="sm" onClick={() => mapCashflowGroups(selectedCashflowGroups, bulkCfRg, true)}>
                      {t('Terapkan Massal')}
                    </Button>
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
                          checked={allCfPageSelected}
                          onChange={(e) => setSelectedCashflowGroups(e.target.checked ? cfPageIds : [])}
                          className="size-4 rounded border-border accent-primary"
                        />
                      </th>
                      <th className="px-4 py-3 text-left w-36">{t('Kode')}</th>
                      <th className="px-4 py-3 text-left">{t('Nama Cashflow Group')}</th>
                      <th className="px-4 py-3 text-left w-72">{t('Report Group')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {cashflowGroups.data.map((cf) => (
                      <tr key={cf.id} className="hover:bg-muted/30">
                        <td className="px-4 py-2.5">
                          <input
                            type="checkbox"
                            checked={selectedCashflowGroups.includes(cf.id)}
                            onChange={() =>
                              setSelectedCashflowGroups((prev) =>
                                prev.includes(cf.id) ? prev.filter((id) => id !== cf.id) : [...prev, cf.id],
                              )
                            }
                            className="size-4 rounded border-border accent-primary"
                          />
                        </td>
                        <td className="px-4 py-2.5 font-mono text-xs font-semibold">{cf.code}</td>
                        <td className="px-4 py-2.5">{cf.name}</td>
                        <td className="px-4 py-2.5">
                          <select
                            value={cf.report_group_id ? String(cf.report_group_id) : ''}
                            onChange={(e) => mapCashflowGroups([cf.id], e.target.value)}
                            className="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                          >
                            <option value="">{t('-- Belum Dipetakan --')}</option>
                            {allReportGroups.map((rg) => (
                              <option key={rg.id} value={rg.id}>[{rg.type}] {rg.name}</option>
                            ))}
                          </select>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                <PaginationBar
                  currentPage={cashflowGroups.current_page}
                  lastPage={cashflowGroups.last_page}
                  total={cashflowGroups.total}
                  from={cashflowGroups.from}
                  to={cashflowGroups.to}
                  onPageChange={(page) => navigate({ cashflow_page: page })}
                />
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>

      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit Report Group') : t('Tambah Report Group')}</DialogTitle>
            <DialogDescription>{t('Tentukan kode, jenis laporan, dan nama Report Group.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label htmlFor="rg-code">{t('Kode')}</Label>
                <Input id="rg-code" value={code} onChange={(e) => setCode(e.target.value)} required />
                {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="rg-type">{t('Tipe Laporan')}</Label>
                <select
                  id="rg-type"
                  value={type}
                  onChange={(e) => setType(e.target.value as 'PL' | 'BS' | 'CF')}
                  className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="PL">PL (Laba Rugi)</option>
                  <option value="BS">BS (Neraca)</option>
                  <option value="CF">CF (Cashflow)</option>
                </select>
              </div>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="rg-name">{t('Nama')}</Label>
              <Input id="rg-name" value={name} onChange={(e) => setName(e.target.value)} required />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="rg-desc">{t('Deskripsi')}</Label>
              <textarea
                id="rg-desc"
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
    </AppLayout>
  );
}
