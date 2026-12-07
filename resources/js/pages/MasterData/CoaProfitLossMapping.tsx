import { useState } from 'react';
import { router } from '@inertiajs/react';
import { CheckCircle2, Layers, Search, XCircle } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { CoaCategoryItem, CoaGroupSimple, CoaItem, PaginatedResult } from '@/types/master-settings';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface CoaProfitLossMappingProps {
  coas: PaginatedResult<CoaItem>;
  coaGroups: CoaGroupSimple[];
  coaCategories: CoaCategoryItem[];
  stats: { total: number; mapped: number; unmapped: number };
  filters: {
    search: string;
    filter_coa_group: string;
    filter_profit_loss_group: string;
  };
}

export default function CoaProfitLossMapping({
  coas,
  coaGroups,
  coaCategories,
  stats,
  filters,
}: CoaProfitLossMappingProps) {
  const { t } = useTrans();

  const [search, setSearch] = useState(filters.search);
  const [filterCoaGroup, setFilterCoaGroup] = useState(filters.filter_coa_group);
  const [filterPlGroup, setFilterPlGroup] = useState(filters.filter_profit_loss_group);
  const [selectedCoas, setSelectedCoas] = useState<number[]>([]);
  const [bulkCategory, setBulkCategory] = useState('');

  const applyFilter = (overrides: Record<string, string | number | undefined>) => {
    router.get(
      '/master-data/coa-profit-loss-mapping',
      {
        search: search || undefined,
        filter_coa_group: filterCoaGroup || undefined,
        filter_profit_loss_group: filterPlGroup || undefined,
        ...overrides,
      },
      { preserveState: true, replace: true },
    );
  };

  const handleInlineUpdate = (coaId: number, categoryId: string) => {
    router.patch(
      `/master-data/coa-profit-loss-mapping/${coaId}`,
      { coa_category_id: categoryId ? Number(categoryId) : null },
      { preserveScroll: true },
    );
  };

  const handleBulkMap = () => {
    if (selectedCoas.length === 0 || !bulkCategory) return;
    router.post(
      '/master-data/coa-profit-loss-mapping/bulk',
      { coa_ids: selectedCoas, target_category_id: bulkCategory },
      {
        preserveScroll: true,
        onSuccess: () => {
          setSelectedCoas([]);
          setBulkCategory('');
        },
      },
    );
  };

  const pageIds = coas.data.map((c) => c.id);
  const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedCoas.includes(id));

  return (
    <AppLayout
      title={t('Pemetaan Laba Rugi')}
      breadcrumb={[
        { label: t('Master Data') },
        { label: t('Pemetaan COA - Laba Rugi') },
      ]}
    >
      <div className="space-y-5">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Pemetaan COA - Laba Rugi (P&L)')}</h1>
          <p className="text-sm text-muted-foreground">{t('Tentukan kategori pos Laba Rugi untuk setiap kode akun COA.')}</p>
        </div>

        {/* Summary KPI */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <Card>
            <CardContent className="p-4 flex items-center justify-between">
              <div>
                <p className="text-xs text-muted-foreground">{t('Total COA')}</p>
                <p className="text-2xl font-bold text-foreground tabular-nums">{stats.total}</p>
              </div>
              <Layers className="size-8 text-muted-foreground/40" />
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 flex items-center justify-between">
              <div>
                <p className="text-xs text-muted-foreground">{t('Sudah Dipetakan')}</p>
                <p className="text-2xl font-bold text-emerald-600 tabular-nums">{stats.mapped}</p>
              </div>
              <CheckCircle2 className="size-8 text-emerald-500/40" />
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 flex items-center justify-between">
              <div>
                <p className="text-xs text-muted-foreground">{t('Belum Dipetakan')}</p>
                <p className="text-2xl font-bold text-amber-600 tabular-nums">{stats.unmapped}</p>
              </div>
              <XCircle className="size-8 text-amber-500/40" />
            </CardContent>
          </Card>
        </div>

        <Card>
          <CardHeader className="pb-3 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <CardTitle className="text-base">{t('Daftar Pemetaan COA')}</CardTitle>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  applyFilter({ search: search || undefined, page: 1 });
                }}
                className="flex flex-wrap items-center gap-2"
              >
                <select
                  value={filterCoaGroup}
                  onChange={(e) => {
                    setFilterCoaGroup(e.target.value);
                    applyFilter({ filter_coa_group: e.target.value || undefined, page: 1 });
                  }}
                  className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('Semua COA Group')}</option>
                  {coaGroups.map((g) => (
                    <option key={g.id} value={g.id}>
                      {g.code} — {g.name}
                    </option>
                  ))}
                </select>
                <select
                  value={filterPlGroup}
                  onChange={(e) => {
                    setFilterPlGroup(e.target.value);
                    applyFilter({ filter_profit_loss_group: e.target.value || undefined, page: 1 });
                  }}
                  className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('Semua Kategori P&L')}</option>
                  <option value="unmapped">{t('Belum Dipetakan')}</option>
                  <option value="mapped">{t('Sudah Dipetakan')}</option>
                  {coaCategories.map((cat) => (
                    <option key={cat.id} value={cat.id}>
                      {cat.label} ({cat.group})
                    </option>
                  ))}
                </select>
                <div className="relative w-56">
                  <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                  <Input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder={t('Cari kode/nama COA...')}
                    className="pl-9"
                  />
                </div>
                <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
              </form>
            </div>

            {selectedCoas.length > 0 && (
              <div className="flex flex-wrap items-center gap-3 rounded-lg border border-primary/25 bg-primary/5 px-3 py-2">
                <span className="text-xs font-medium">{selectedCoas.length} {t('COA dipilih')}</span>
                <select
                  value={bulkCategory}
                  onChange={(e) => setBulkCategory(e.target.value)}
                  className="h-8 rounded-md border border-input bg-background px-2.5 text-xs"
                >
                  <option value="">{t('-- Pilih Kategori P&L --')}</option>
                  <option value="__reset__">{t('Kosongkan Pemetaan')}</option>
                  {coaCategories.map((cat) => (
                    <option key={cat.id} value={cat.id}>
                      {cat.label} ({cat.group})
                    </option>
                  ))}
                </select>
                <Button size="sm" onClick={handleBulkMap} disabled={!bulkCategory}>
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
                        onChange={(e) => setSelectedCoas(e.target.checked ? pageIds : [])}
                        className="size-4 rounded border-border accent-primary"
                      />
                    </th>
                    <th className="px-4 py-3 text-left w-36">{t('Kode COA')}</th>
                    <th className="px-4 py-3 text-left">{t('Nama Akun')}</th>
                    <th className="px-4 py-3 text-left">{t('COA Group')}</th>
                    <th className="px-4 py-3 text-left w-72">{t('Kategori Laba Rugi')}</th>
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
                        <td className="px-4 py-2.5 text-xs text-muted-foreground">
                          {coa.coa_group ? (
                            <Badge variant="outline">{coa.coa_group.name}</Badge>
                          ) : (
                            '-'
                          )}
                        </td>
                        <td className="px-4 py-2.5">
                          <select
                            value={coa.coa_category_id ? String(coa.coa_category_id) : ''}
                            onChange={(e) => handleInlineUpdate(coa.id, e.target.value)}
                            className="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                          >
                            <option value="">{t('-- Belum Dipetakan --')}</option>
                            {coaCategories.map((cat) => (
                              <option key={cat.id} value={cat.id}>
                                {cat.label} ({cat.group})
                              </option>
                            ))}
                          </select>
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
              onPageChange={(page) => applyFilter({ page })}
            />
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
