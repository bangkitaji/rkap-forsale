import { useState } from 'react';
import { router } from '@inertiajs/react';
import { FileSpreadsheet, Link2, Plus, Search, Unlink } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { ActivityItem, CoaSimple, PaginatedResult } from '@/types/master-settings';
import { ExcelImportModal } from '@/components/master/ExcelImportModal';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface ActivityCoaMappingProps {
  activities: ActivityItem[];
  selectedActivity: ActivityItem | null;
  mappedCoas: PaginatedResult<CoaSimple> | null;
  unmappedCoas: PaginatedResult<CoaSimple> | null;
  mappedIds: number[];
  filters: {
    activity_id: number | null;
    search_activity: string;
    search_mapped: string;
    search_unmapped: string;
  };
}

export default function ActivityCoaMapping({
  activities,
  selectedActivity,
  mappedCoas,
  unmappedCoas,
  filters,
}: ActivityCoaMappingProps) {
  const { t } = useTrans();

  const [searchActivity, setSearchActivity] = useState(filters.search_activity);
  const [searchMapped, setSearchMapped] = useState(filters.search_mapped);
  const [searchUnmapped, setSearchUnmapped] = useState(filters.search_unmapped);
  const [selectedToAdd, setSelectedToAdd] = useState<number[]>([]);
  const [importOpen, setImportOpen] = useState(false);

  const navigate = (overrides: Record<string, string | number | undefined>) => {
    router.get(
      '/master-data/activity-coa-mapping',
      {
        activity_id: filters.activity_id ?? undefined,
        search_activity: searchActivity || undefined,
        search_mapped: searchMapped || undefined,
        search_unmapped: searchUnmapped || undefined,
        ...overrides,
      },
      { preserveState: true, replace: true },
    );
  };

  const handleBulkAttach = () => {
    if (!selectedActivity || selectedToAdd.length === 0) return;
    router.post(
      `/master-data/activity-coa-mapping/${selectedActivity.id}/attach`,
      { coa_ids: selectedToAdd },
      {
        preserveScroll: true,
        onSuccess: () => setSelectedToAdd([]),
      },
    );
  };

  const handleSingleAttach = (coaId: number) => {
    if (!selectedActivity) return;
    router.post(
      `/master-data/activity-coa-mapping/${selectedActivity.id}/attach`,
      { coa_ids: [coaId] },
      { preserveScroll: true },
    );
  };

  const handleDetach = (coaId: number) => {
    if (!selectedActivity) return;
    router.delete(`/master-data/activity-coa-mapping/${selectedActivity.id}/detach/${coaId}`, {
      preserveScroll: true,
    });
  };

  return (
    <AppLayout
      title={t('Pemetaan Kegiatan - COA')}
      breadcrumb={[
        { label: t('Master Data') },
        { label: t('Pemetaan Kegiatan - COA') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Pemetaan Kegiatan - COA')}</h1>
            <p className="text-sm text-muted-foreground">{t('Kelola daftar akun COA yang diizinkan pada setiap Kegiatan.')}</p>
          </div>
          <Button variant="outline" onClick={() => setImportOpen(true)}>
            <FileSpreadsheet className="size-4 mr-1.5" />
            {t('Import Excel')}
          </Button>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
          {/* Activity list */}
          <Card className="lg:col-span-4">
            <CardHeader className="pb-3">
              <CardTitle className="text-base">{t('Pilih Kegiatan')}</CardTitle>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  navigate({ search_activity: searchActivity || undefined });
                }}
                className="flex gap-2 pt-2"
              >
                <div className="relative flex-1">
                  <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                  <Input
                    value={searchActivity}
                    onChange={(e) => setSearchActivity(e.target.value)}
                    placeholder={t('Cari kegiatan...')}
                    className="pl-9"
                  />
                </div>
                <Button type="submit" size="sm" variant="secondary">
                  {t('Cari')}
                </Button>
              </form>
            </CardHeader>
            <CardContent className="p-0">
              <div className="max-h-[580px] overflow-y-auto divide-y divide-border">
                {activities.length === 0 ? (
                  <p className="p-6 text-center text-sm text-muted-foreground">{t('Tidak ada kegiatan.')}</p>
                ) : (
                  activities.map((act) => {
                    const active = selectedActivity?.id === act.id;
                    return (
                      <button
                        key={act.id}
                        type="button"
                        onClick={() => {
                          setSelectedToAdd([]);
                          navigate({ activity_id: act.id, mapped_page: undefined, unmapped_page: undefined });
                        }}
                        className={`w-full text-left px-4 py-3 transition-colors flex items-start justify-between gap-2 ${
                          active ? 'bg-primary/10 border-l-2 border-primary' : 'hover:bg-muted/40'
                        }`}
                      >
                        <div className="min-w-0">
                          <div className="font-mono text-xs font-semibold text-primary">{act.code}</div>
                          <div className="text-sm font-medium text-foreground truncate">{act.title}</div>
                          {act.work_plan && (
                            <div className="text-[11px] text-muted-foreground truncate">{act.work_plan.title}</div>
                          )}
                        </div>
                        <Badge variant={active ? 'default' : 'secondary'} className="shrink-0">
                          {act.coas_count ?? 0}
                        </Badge>
                      </button>
                    );
                  })
                )}
              </div>
            </CardContent>
          </Card>

          {/* Right side: Mapped + Unmapped COAs */}
          <div className="lg:col-span-8 space-y-5">
            {!selectedActivity ? (
              <Card>
                <CardContent className="py-12 text-center text-muted-foreground">
                  {t('Pilih kegiatan di panel kiri untuk melihat dan mengatur pemetaan COA.')}
                </CardContent>
              </Card>
            ) : (
              <>
                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <div>
                        <CardTitle className="text-base flex items-center gap-2">
                          <Link2 className="size-4 text-primary" />
                          {t('COA Terpetakan')} ({mappedCoas?.total ?? 0})
                        </CardTitle>
                        <CardDescription>
                          {selectedActivity.code} — {selectedActivity.title}
                        </CardDescription>
                      </div>
                      <form
                        onSubmit={(e) => {
                          e.preventDefault();
                          navigate({ search_mapped: searchMapped || undefined, mapped_page: 1 });
                        }}
                        className="flex gap-2 w-full sm:w-64"
                      >
                        <Input
                          value={searchMapped}
                          onChange={(e) => setSearchMapped(e.target.value)}
                          placeholder={t('Cari COA terpetakan...')}
                        />
                        <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                      </form>
                    </div>
                  </CardHeader>
                  <CardContent className="p-0">
                    <table className="w-full text-sm">
                      <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                        <tr>
                          <th className="px-4 py-2.5 text-left w-36">{t('Kode')}</th>
                          <th className="px-4 py-2.5 text-left">{t('Nama Akun')}</th>
                          <th className="px-4 py-2.5 text-right w-24">{t('Aksi')}</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {!mappedCoas || mappedCoas.data.length === 0 ? (
                          <tr>
                            <td colSpan={3} className="px-4 py-6 text-center text-muted-foreground">
                              {t('Belum ada COA terpetakan pada kegiatan ini.')}
                            </td>
                          </tr>
                        ) : (
                          mappedCoas.data.map((coa) => (
                            <tr key={coa.id} className="hover:bg-muted/30">
                              <td className="px-4 py-2.5 font-mono text-xs font-semibold">{coa.code}</td>
                              <td className="px-4 py-2.5">{coa.title}</td>
                              <td className="px-4 py-2.5 text-right">
                                <Button
                                  size="sm"
                                  variant="ghost"
                                  className="text-destructive hover:text-destructive"
                                  onClick={() => handleDetach(coa.id)}
                                >
                                  <Unlink className="size-3.5 mr-1" />
                                  {t('Lepas')}
                                </Button>
                              </td>
                            </tr>
                          ))
                        )}
                      </tbody>
                    </table>
                    {mappedCoas && (
                      <PaginationBar
                        currentPage={mappedCoas.current_page}
                        lastPage={mappedCoas.last_page}
                        total={mappedCoas.total}
                        from={mappedCoas.from}
                        to={mappedCoas.to}
                        onPageChange={(page) => navigate({ mapped_page: page })}
                      />
                    )}
                  </CardContent>
                </Card>

                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <CardTitle className="text-base">{t('Tambah COA ke Kegiatan')}</CardTitle>
                      <div className="flex flex-wrap items-center gap-2">
                        {selectedToAdd.length > 0 && (
                          <Button size="sm" onClick={handleBulkAttach}>
                            <Plus className="size-3.5 mr-1" />
                            {t('Tambahkan')} ({selectedToAdd.length})
                          </Button>
                        )}
                        <form
                          onSubmit={(e) => {
                            e.preventDefault();
                            navigate({ search_unmapped: searchUnmapped || undefined, unmapped_page: 1 });
                          }}
                          className="flex gap-2"
                        >
                          <Input
                            value={searchUnmapped}
                            onChange={(e) => setSearchUnmapped(e.target.value)}
                            placeholder={t('Cari COA tersedia...')}
                            className="w-52"
                          />
                          <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                        </form>
                      </div>
                    </div>
                  </CardHeader>
                  <CardContent className="p-0">
                    <table className="w-full text-sm">
                      <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                        <tr>
                          <th className="px-4 py-2.5 w-10"></th>
                          <th className="px-4 py-2.5 text-left w-36">{t('Kode')}</th>
                          <th className="px-4 py-2.5 text-left">{t('Nama Akun')}</th>
                          <th className="px-4 py-2.5 text-right w-28">{t('Aksi')}</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {!unmappedCoas || unmappedCoas.data.length === 0 ? (
                          <tr>
                            <td colSpan={4} className="px-4 py-6 text-center text-muted-foreground">
                              {t('Semua COA sudah dipetakan atau tidak cocok pencarian.')}
                            </td>
                          </tr>
                        ) : (
                          unmappedCoas.data.map((coa) => {
                            const checked = selectedToAdd.includes(coa.id);
                            return (
                              <tr key={coa.id} className="hover:bg-muted/30">
                                <td className="px-4 py-2.5">
                                  <input
                                    type="checkbox"
                                    checked={checked}
                                    onChange={() =>
                                      setSelectedToAdd((prev) =>
                                        prev.includes(coa.id) ? prev.filter((id) => id !== coa.id) : [...prev, coa.id],
                                      )
                                    }
                                    className="size-4 rounded border-border accent-primary"
                                  />
                                </td>
                                <td className="px-4 py-2.5 font-mono text-xs font-semibold">{coa.code}</td>
                                <td className="px-4 py-2.5">{coa.title}</td>
                                <td className="px-4 py-2.5 text-right">
                                  <Button size="sm" variant="outline" onClick={() => handleSingleAttach(coa.id)}>
                                    <Plus className="size-3.5 mr-1" />
                                    {t('Tambah')}
                                  </Button>
                                </td>
                              </tr>
                            );
                          })
                        )}
                      </tbody>
                    </table>
                    {unmappedCoas && (
                      <PaginationBar
                        currentPage={unmappedCoas.current_page}
                        lastPage={unmappedCoas.last_page}
                        total={unmappedCoas.total}
                        from={unmappedCoas.from}
                        to={unmappedCoas.to}
                        onPageChange={(page) => navigate({ unmapped_page: page })}
                      />
                    )}
                  </CardContent>
                </Card>
              </>
            )}
          </div>
        </div>
      </div>

      <ExcelImportModal
        open={importOpen}
        onOpenChange={setImportOpen}
        title={t('Import Pemetaan Kegiatan - COA')}
        description={t('Unggah file Excel/CSV berisi pasangan activity_code dan coa_code.')}
        templateHref="/templates/activity_coa_mapping_template.xlsx"
        importUrl="/master-data/activity-coa-mapping/import"
        columnsHint={t('Kolom wajib: activity_code, coa_code')}
      />
    </AppLayout>
  );
}
