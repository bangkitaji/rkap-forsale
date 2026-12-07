import { useState, type FormEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import { FileSpreadsheet, Link2, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { AppPageProps } from '@/types/inertia';
import type { ActivityItem, CoaSimple, PaginatedResult, WorkPlanItem } from '@/types/master-settings';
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

interface ActivitiesProps {
  activities: PaginatedResult<ActivityItem>;
  workPlans: WorkPlanItem[];
  allCoas: CoaSimple[];
  unmappedCount: number;
  nextCode: string;
  filters: { search: string; only_unmapped: boolean };
}

export default function Activities({
  activities,
  workPlans,
  allCoas,
  unmappedCount,
  nextCode,
  filters,
}: ActivitiesProps) {
  const { t } = useTrans();
  const { auth } = usePage<AppPageProps>().props;
  const canManage = auth.user?.permissions.includes('masterdata.activity.manage') ?? false;

  const [search, setSearch] = useState(filters.search);
  const [onlyUnmapped, setOnlyUnmapped] = useState(filters.only_unmapped);

  const [modalOpen, setModalOpen] = useState(false);
  const [importOpen, setImportOpen] = useState(false);
  const [editing, setEditing] = useState<ActivityItem | null>(null);
  const [workPlanId, setWorkPlanId] = useState<string>('');
  const [code, setCode] = useState('');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  // COA Mapping modal
  const [mappingActivity, setMappingActivity] = useState<ActivityItem | null>(null);
  const [coaSearch, setCoaSearch] = useState('');
  const [selectedCoaIds, setSelectedCoaIds] = useState<number[]>([]);
  const [savingMap, setSavingMap] = useState(false);

  const applyFilter = (nextSearch = search, nextUnmapped = onlyUnmapped, page = 1) => {
    router.get(
      '/master-data/activities',
      {
        search: nextSearch || undefined,
        only_unmapped: nextUnmapped ? 1 : undefined,
        page: page > 1 ? page : undefined,
      },
      { preserveState: true, replace: true },
    );
  };

  const openCreate = () => {
    setEditing(null);
    setWorkPlanId(workPlans[0] ? String(workPlans[0].id) : '');
    setCode(nextCode);
    setTitle('');
    setDescription('');
    setErrors({});
    setModalOpen(true);
  };

  const openEdit = (item: ActivityItem) => {
    setEditing(item);
    setWorkPlanId(String(item.work_plan_id));
    setCode(item.code);
    setTitle(item.title);
    setDescription(item.description ?? '');
    setErrors({});
    setModalOpen(true);
  };

  const handleSave = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editing ? `/master-data/activities/${editing.id}` : '/master-data/activities';
    const method = editing ? 'put' : 'post';

    router[method](
      url,
      {
        work_plan_id: Number(workPlanId),
        code,
        title,
        description,
      },
      {
        preserveScroll: true,
        onSuccess: () => setModalOpen(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const handleDelete = (item: ActivityItem) => {
    if (!window.confirm(t(`Hapus Kegiatan "${item.code} - ${item.title}"?`))) {
      return;
    }
    router.delete(`/master-data/activities/${item.id}`, { preserveScroll: true });
  };

  const openMappingModal = (item: ActivityItem) => {
    setMappingActivity(item);
    setSelectedCoaIds((item.coas ?? []).map((c) => c.id));
    setCoaSearch('');
  };

  const toggleCoa = (coaId: number) => {
    setSelectedCoaIds((prev) =>
      prev.includes(coaId) ? prev.filter((id) => id !== coaId) : [...prev, coaId],
    );
  };

  const handleSaveMapping = () => {
    if (!mappingActivity) return;
    setSavingMap(true);
    router.put(
      `/master-data/activities/${mappingActivity.id}/coas`,
      { coa_ids: selectedCoaIds },
      {
        preserveScroll: true,
        onSuccess: () => setMappingActivity(null),
        onFinish: () => setSavingMap(false),
      },
    );
  };

  const filteredCoas = allCoas.filter((c) => {
    if (!coaSearch.trim()) return true;
    const q = coaSearch.toLowerCase();
    return c.code.toLowerCase().includes(q) || c.title.toLowerCase().includes(q);
  });

  return (
    <AppLayout
      title={t('Kegiatan')}
      breadcrumb={[
        { label: t('Master Data') },
        { label: t('Kegiatan') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Master Kegiatan')}</h1>
            <p className="text-sm text-muted-foreground">{t('Kelola daftar kegiatan yang terhubung ke Program Kerja dan COA.')}</p>
          </div>
          {canManage && (
            <div className="flex flex-wrap items-center gap-2">
              <Button variant="outline" onClick={() => setImportOpen(true)}>
                <FileSpreadsheet className="size-4 mr-1.5" />
                {t('Import Excel')}
              </Button>
              <Button onClick={openCreate}>
                <Plus className="size-4 mr-1.5" />
                {t('Tambah Kegiatan')}
              </Button>
            </div>
          )}
        </div>

        <Card>
          <CardHeader className="pb-3">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-3">
                <CardTitle className="text-base">{t('Daftar Kegiatan')}</CardTitle>
                <Button
                  type="button"
                  size="sm"
                  variant={onlyUnmapped ? 'default' : 'outline'}
                  onClick={() => {
                    const next = !onlyUnmapped;
                    setOnlyUnmapped(next);
                    applyFilter(search, next, 1);
                  }}
                >
                  {t('Belum Ada COA')} ({unmappedCount})
                </Button>
              </div>
              <form
                onSubmit={(e) => {
                  e.preventDefault();
                  applyFilter(search, onlyUnmapped, 1);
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
                    <th className="px-4 py-3 text-left font-medium w-40">{t('Kode')}</th>
                    <th className="px-4 py-3 text-left font-medium">{t('Kegiatan')}</th>
                    <th className="px-4 py-3 text-left font-medium">{t('Program Kerja')}</th>
                    <th className="px-4 py-3 text-left font-medium w-56">{t('COA Terpetakan')}</th>
                    {canManage && <th className="px-4 py-3 text-right font-medium w-36">{t('Aksi')}</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {activities.data.length === 0 ? (
                    <tr>
                      <td colSpan={canManage ? 5 : 4} className="px-4 py-10 text-center text-muted-foreground">
                        {t('Tidak ada data Kegiatan.')}
                      </td>
                    </tr>
                  ) : (
                    activities.data.map((act) => (
                      <tr key={act.id} className="hover:bg-muted/30 transition-colors">
                        <td className="px-4 py-3 font-mono text-xs font-semibold text-foreground">{act.code}</td>
                        <td className="px-4 py-3">
                          <div className="font-medium text-foreground">{act.title}</div>
                          {act.description && <div className="text-xs text-muted-foreground line-clamp-1">{act.description}</div>}
                        </td>
                        <td className="px-4 py-3 text-xs text-muted-foreground">
                          {act.work_plan ? `${act.work_plan.code} — ${act.work_plan.title}` : '-'}
                        </td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap gap-1">
                            {(act.coas ?? []).length === 0 ? (
                              <Badge variant="outline" className="text-amber-600 border-amber-300 bg-amber-50">
                                {t('Belum dipetakan')}
                              </Badge>
                            ) : (
                              <>
                                {(act.coas ?? []).slice(0, 3).map((c) => (
                                  <Badge key={c.id} variant="secondary" className="font-mono text-[11px]">
                                    {c.code}
                                  </Badge>
                                ))}
                                {(act.coas ?? []).length > 3 && (
                                  <Badge variant="outline" className="text-[11px]">+{(act.coas ?? []).length - 3}</Badge>
                                )}
                              </>
                            )}
                          </div>
                        </td>
                        {canManage && (
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button size="sm" variant="ghost" onClick={() => openMappingModal(act)} title={t('Atur COA')}>
                                <Link2 className="size-3.5 text-primary" />
                              </Button>
                              <Button size="sm" variant="ghost" onClick={() => openEdit(act)} title={t('Edit')}>
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => handleDelete(act)}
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
              currentPage={activities.current_page}
              lastPage={activities.last_page}
              total={activities.total}
              from={activities.from}
              to={activities.to}
              onPageChange={(page) => applyFilter(search, onlyUnmapped, page)}
            />
          </CardContent>
        </Card>
      </div>

      {/* Create/Edit Activity Dialog */}
      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{editing ? t('Edit Kegiatan') : t('Tambah Kegiatan')}</DialogTitle>
            <DialogDescription>{t('Tentukan Program Kerja induk dan detail kegiatan.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            <div className="space-y-1.5">
              <Label htmlFor="act-wp">{t('Program Kerja')}</Label>
              <select
                id="act-wp"
                value={workPlanId}
                onChange={(e) => setWorkPlanId(e.target.value)}
                required
                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
              >
                <option value="">{t('-- Pilih Program Kerja --')}</option>
                {workPlans.map((wp) => (
                  <option key={wp.id} value={wp.id}>
                    {wp.code} — {wp.title}
                  </option>
                ))}
              </select>
              {errors.work_plan_id && <p className="text-xs text-destructive">{errors.work_plan_id}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="act-code">{t('Kode Kegiatan')}</Label>
              <Input id="act-code" value={code} onChange={(e) => setCode(e.target.value)} required />
              {errors.code && <p className="text-xs text-destructive">{errors.code}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="act-title">{t('Judul Kegiatan')}</Label>
              <Input id="act-title" value={title} onChange={(e) => setTitle(e.target.value)} required />
              {errors.title && <p className="text-xs text-destructive">{errors.title}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="act-desc">{t('Deskripsi')}</Label>
              <textarea
                id="act-desc"
                rows={3}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                className="flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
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

      {/* Inline COA Mapping Dialog */}
      <Dialog open={!!mappingActivity} onOpenChange={(v) => !v && setMappingActivity(null)}>
        <DialogContent className="sm:max-w-xl">
          <DialogHeader>
            <DialogTitle>{t('Pemetaan COA Kegiatan')}</DialogTitle>
            <DialogDescription>
              {mappingActivity ? `${mappingActivity.code} — ${mappingActivity.title}` : ''}
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-3">
            <Input
              value={coaSearch}
              onChange={(e) => setCoaSearch(e.target.value)}
              placeholder={t('Filter COA berdasarkan kode atau nama...')}
            />
            <div className="max-h-72 overflow-y-auto rounded-md border border-border divide-y divide-border">
              {filteredCoas.map((coa) => {
                const checked = selectedCoaIds.includes(coa.id);
                return (
                  <label
                    key={coa.id}
                    className="flex items-center gap-3 px-3 py-2 text-sm hover:bg-muted/40 cursor-pointer"
                  >
                    <input
                      type="checkbox"
                      checked={checked}
                      onChange={() => toggleCoa(coa.id)}
                      className="size-4 rounded border-border accent-primary"
                    />
                    <span className="font-mono text-xs font-semibold w-28 shrink-0">{coa.code}</span>
                    <span className="text-foreground truncate">{coa.title}</span>
                  </label>
                );
              })}
            </div>
            <p className="text-xs text-muted-foreground">
              {t('Dipilih')}: <strong className="text-foreground">{selectedCoaIds.length}</strong> COA
            </p>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setMappingActivity(null)} disabled={savingMap}>
              {t('Batal')}
            </Button>
            <Button type="button" onClick={handleSaveMapping} disabled={savingMap}>
              {savingMap ? t('Menyimpan...') : t('Simpan Pemetaan')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <ExcelImportModal
        open={importOpen}
        onOpenChange={setImportOpen}
        title={t('Import Kegiatan')}
        description={t('Unggah file Excel/CSV untuk menambahkan atau memperbarui Kegiatan.')}
        templateHref="/templates/activity_template.xlsx"
        importUrl="/master-data/activities/import"
        columnsHint={t('Kolom wajib: work_plan_code, code, title, description')}
      />
    </AppLayout>
  );
}
