import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import {
  Building2,
  GitFork,
  Layers,
  Network,
  Pencil,
  Plus,
  RotateCcw,
  Search,
  Settings2,
  SlidersHorizontal,
  Trash2,
} from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import type { BureauItem, DepartmentItem, DirectorateItem, PaginatedResult } from '@/types/master-settings';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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

interface OrgLevelRow {
  id: number;
  depth: number;
  code: string;
  name: string;
  name_en: string | null;
  can_submit_rkap: boolean;
  requires_approval: boolean;
  approval_role_name: string | null;
  is_summary_level: boolean;
  is_active: boolean;
  units_count?: number;
}

interface OrgUnitRow {
  id: number;
  organization_level_id: number;
  parent_id: number | null;
  code: string;
  name: string;
  name_en: string | null;
  description: string | null;
  path: string;
  depth: number;
  is_verifier: boolean;
  is_active: boolean;
  children_count?: number;
  users_count?: number;
  rkap_submissions_count?: number;
  level?: { id: number; depth: number; name: string } | null;
  parent?: { id: number; code: string; name: string; depth: number } | null;
}

interface OrganizationProps {
  tab: 'units' | 'tree' | 'levels' | 'directorates' | 'departments' | 'bureaus';
  levels?: OrgLevelRow[];
  activeLevelId?: number | null;
  units?: PaginatedResult<OrgUnitRow> | null;
  treeUnits?: OrgUnitRow[] | null;
  parentOptions?: { id: number; organization_level_id: number; parent_id: number | null; code: string; name: string; depth: number }[];
  allUnits?: { id: number; organization_level_id: number; parent_id: number | null; code: string; name: string; depth: number }[];
  roles?: string[];
  directorates?: PaginatedResult<DirectorateItem> | { id: number; code: string; name: string }[];
  departments?: PaginatedResult<DepartmentItem> | { id: number; directorate_id: number; code: string; name: string; directorate?: { name: string } | null }[];
  bureaus?: PaginatedResult<BureauItem>;
  orgLabelMeta?: {
    defaults: { level_1: string; level_2: string; level_3: string };
    isCustom: boolean;
  };
  filters: { search: string };
}

export default function Organization({
  tab,
  levels = [],
  activeLevelId,
  units,
  treeUnits,
  allUnits = [],
  roles = [],
  directorates,
  departments,
  bureaus,
  orgLabelMeta,
  filters,
}: OrganizationProps) {
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();

  const isLegacyTab = tab === 'directorates' || tab === 'departments' || tab === 'bureaus';
  const activeLevel = levels.find((l) => l.id === activeLevelId) ?? levels[0];

  const [search, setSearch] = useState(filters.search);
  const [modalOpen, setModalOpen] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [unitLevelId, setUnitLevelId] = useState<string>(activeLevel ? String(activeLevel.id) : '');
  const [parentId, setParentId] = useState('');
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [nameEn, setNameEn] = useState('');
  const [description, setDescription] = useState('');
  const [isVerifier, setIsVerifier] = useState(false);
  const [isActive, setIsActive] = useState(true);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  // Level modal state
  const [levelModalOpen, setLevelModalOpen] = useState(false);
  const [editingLevel, setEditingLevel] = useState<OrgLevelRow | null>(null);
  const [lvlName, setLvlName] = useState('');
  const [lvlNameEn, setLvlNameEn] = useState('');
  const [lvlDepth, setLvlDepth] = useState('');
  const [lvlCanSubmit, setLvlCanSubmit] = useState(false);
  const [lvlRequiresApproval, setLvlRequiresApproval] = useState(false);
  const [lvlApprovalRole, setLvlApprovalRole] = useState('');
  const [lvlIsSummary, setLvlIsSummary] = useState(false);
  const [lvlIsActive, setLvlIsActive] = useState(true);
  const [savingLevel, setSavingLevel] = useState(false);
  const [levelErrors, setLevelErrors] = useState<Record<string, string>>({});

  // Quick labels modal state
  const [labelsModalOpen, setLabelsModalOpen] = useState(false);
  const [label1, setLabel1] = useState(lvl1);
  const [label2, setLabel2] = useState(lvl2);
  const [label3, setLabel3] = useState(lvl3);
  const [savingLabels, setSavingLabels] = useState(false);
  const [labelErrors, setLabelErrors] = useState<Record<string, string>>({});

  const switchDynamicTab = (val: string) => {
    setSearch('');
    if (val === 'levels') {
      router.get('/settings/organization/levels');
    } else if (val === 'tree') {
      router.get('/settings/organization/units', { view: 'tree' });
    } else if (val.startsWith('level-')) {
      const id = Number(val.replace('level-', ''));
      router.get('/settings/organization/units', { level_id: id });
    }
  };

  const switchLegacyTab = (nextTab: string) => {
    setSearch('');
    router.get(`/settings/organization/${nextTab}`);
  };

  const applySearch = (page = 1) => {
    if (isLegacyTab) {
      router.get(
        `/settings/organization/${tab}`,
        { search: search || undefined, page: page > 1 ? page : undefined },
        { preserveState: true, replace: true },
      );
      return;
    }

    router.get(
      '/settings/organization/units',
      {
        view: tab === 'tree' ? 'tree' : undefined,
        level_id: tab === 'units' && activeLevel ? activeLevel.id : undefined,
        search: search || undefined,
        page: page > 1 ? page : undefined,
      },
      { preserveState: true, replace: true },
    );
  };

  const dirOptions = Array.isArray(directorates) ? directorates : [];
  const paginatedDirectorates = !Array.isArray(directorates) ? directorates : undefined;
  const deptOptions = Array.isArray(departments) ? departments : [];
  const paginatedDepartments = !Array.isArray(departments) ? departments : undefined;

  const selectedModalLevel = levels.find((l) => String(l.id) === unitLevelId) ?? activeLevel;
  const validParentsForModalLevel = selectedModalLevel && selectedModalLevel.depth > 1
    ? allUnits.filter((u) => u.depth === selectedModalLevel.depth - 1 && u.id !== editingId)
    : [];

  const openCreateUnit = (presetLevelId?: number, presetParentId?: number | null) => {
    const targetLevel = levels.find((l) => l.id === (presetLevelId ?? activeLevel?.id)) ?? levels[0];
    setEditingId(null);
    setUnitLevelId(targetLevel ? String(targetLevel.id) : '');
    const defaultParents = targetLevel && targetLevel.depth > 1
      ? allUnits.filter((u) => u.depth === targetLevel.depth - 1)
      : [];
    setParentId(
      presetParentId
        ? String(presetParentId)
        : (defaultParents[0] ? String(defaultParents[0].id) : ''),
    );
    setCode('');
    setName('');
    setNameEn('');
    setDescription('');
    setIsVerifier(false);
    setIsActive(true);
    setErrors({});
    setModalOpen(true);
  };

  const openEditUnit = (u: OrgUnitRow) => {
    setEditingId(u.id);
    setUnitLevelId(String(u.organization_level_id));
    setParentId(u.parent_id ? String(u.parent_id) : '');
    setCode(u.code);
    setName(u.name);
    setNameEn(u.name_en ?? '');
    setDescription(u.description ?? '');
    setIsVerifier(u.is_verifier);
    setIsActive(u.is_active);
    setErrors({});
    setModalOpen(true);
  };

  const openCreateLegacy = () => {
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

    if (!isLegacyTab) {
      const url = editingId ? `/settings/organization/units/${editingId}` : '/settings/organization/units';
      const method = editingId ? 'put' : 'post';
      router[method](
        url,
        {
          organization_level_id: Number(unitLevelId),
          parent_id: parentId ? Number(parentId) : null,
          code,
          name,
          name_en: nameEn || null,
          description: description || null,
          is_verifier: isVerifier,
          is_active: isActive,
        },
        {
          preserveScroll: true,
          onSuccess: () => setModalOpen(false),
          onError: (errs) => setErrors(errs),
          onFinish: () => setSaving(false),
        },
      );
      return;
    }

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
    const url = isLegacyTab ? `/settings/organization/${tab}/${id}` : `/settings/organization/units/${id}`;
    router.delete(url, { preserveScroll: true });
  };

  // Level modal actions
  const openCreateLevel = () => {
    setEditingLevel(null);
    setLvlName('');
    setLvlNameEn('');
    setLvlDepth(String((levels.length || 0) + 1));
    setLvlCanSubmit(false);
    setLvlRequiresApproval(false);
    setLvlApprovalRole('');
    setLvlIsSummary(false);
    setLvlIsActive(true);
    setLevelErrors({});
    setLevelModalOpen(true);
  };

  const openEditLevel = (lvl: OrgLevelRow) => {
    setEditingLevel(lvl);
    setLvlName(lvl.name);
    setLvlNameEn(lvl.name_en ?? '');
    setLvlDepth(String(lvl.depth));
    setLvlCanSubmit(lvl.can_submit_rkap);
    setLvlRequiresApproval(lvl.requires_approval);
    setLvlApprovalRole(lvl.approval_role_name ?? '');
    setLvlIsSummary(lvl.is_summary_level);
    setLvlIsActive(lvl.is_active);
    setLevelErrors({});
    setLevelModalOpen(true);
  };

  const handleSaveLevel = (e: FormEvent) => {
    e.preventDefault();
    setSavingLevel(true);
    const url = editingLevel ? `/settings/organization/levels/${editingLevel.id}` : '/settings/organization/levels';
    const method = editingLevel ? 'put' : 'post';

    router[method](
      url,
      {
        name: lvlName,
        name_en: lvlNameEn || null,
        depth: editingLevel ? undefined : Number(lvlDepth || levels.length + 1),
        can_submit_rkap: lvlCanSubmit,
        requires_approval: lvlRequiresApproval,
        approval_role_name: lvlRequiresApproval && lvlApprovalRole ? lvlApprovalRole : null,
        is_summary_level: lvlIsSummary,
        is_active: lvlIsActive,
      },
      {
        preserveScroll: true,
        onSuccess: () => setLevelModalOpen(false),
        onError: (errs) => setLevelErrors(errs),
        onFinish: () => setSavingLevel(false),
      },
    );
  };

  const handleDeleteLevel = (lvl: OrgLevelRow) => {
    if (!window.confirm(t(`Hapus level "${lvl.name}"?`))) return;
    router.delete(`/settings/organization/levels/${lvl.id}`, { preserveScroll: true });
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

  const currentLegacyLabel = tab === 'directorates' ? lvl1 : tab === 'departments' ? lvl2 : lvl3;
  const activeDynamicTabValue =
    tab === 'levels' ? 'levels' : tab === 'tree' ? 'tree' : activeLevel ? `level-${activeLevel.id}` : 'levels';

  const levelChainText = levels.length > 0
    ? levels.map((l) => l.name).join(' → ')
    : `${lvl1} → ${lvl2} → ${lvl3}`;

  // Build recursive tree rows for Tree View
  const renderTreeRows = (parentUnitId: number | null = null, indent = 0): React.ReactNode[] => {
    if (!treeUnits) return [];
    const children = treeUnits.filter((u) => (u.parent_id ?? null) === parentUnitId);
    const out: React.ReactNode[] = [];
    for (const u of children) {
      const childLevel = levels.find((l) => l.depth === u.depth + 1);
      out.push(
        <tr key={u.id} className="hover:bg-muted/30">
          <td className="px-4 py-2.5 font-mono text-xs font-semibold">{u.code}</td>
          <td className="px-4 py-2.5">
            <div className="flex items-center gap-2" style={{ paddingLeft: `${indent * 22}px` }}>
              {indent > 0 && <span className="text-muted-foreground">└─</span>}
              <span className="font-medium text-foreground">{u.name}</span>
              {u.is_verifier && <Badge variant="default" className="text-[10px]">Verifier</Badge>}
            </div>
          </td>
          <td className="px-4 py-2.5 text-xs">
            <Badge variant="outline">L{u.depth}: {u.level?.name ?? `Level ${u.depth}`}</Badge>
          </td>
          <td className="px-4 py-2.5 text-center text-xs">
            <Badge variant="secondary">{u.users_count ?? 0}</Badge>
          </td>
          <td className="px-4 py-2.5 text-center">
            <button
              type="button"
              onClick={() => router.patch(`/settings/organization/units/${u.id}/toggle`, {}, { preserveScroll: true })}
            >
              <Badge variant={u.is_active ? 'default' : 'secondary'}>
                {u.is_active ? t('Aktif') : t('Nonaktif')}
              </Badge>
            </button>
          </td>
          <td className="px-4 py-2.5 text-right">
            <div className="inline-flex items-center gap-1">
              {childLevel && (
                <Button
                  size="sm"
                  variant="ghost"
                  title={t('Tambah :unit', { unit: childLevel.name })}
                  onClick={() => openCreateUnit(childLevel.id, u.id)}
                >
                  <Plus className="size-3.5" />
                </Button>
              )}
              <Button size="sm" variant="ghost" onClick={() => openEditUnit(u)}>
                <Pencil className="size-3.5" />
              </Button>
              <Button
                size="sm"
                variant="ghost"
                className="text-destructive hover:text-destructive"
                onClick={() => handleDelete(u.id, u.name)}
              >
                <Trash2 className="size-3.5" />
              </Button>
            </div>
          </td>
        </tr>,
      );
      out.push(...renderTreeRows(u.id, indent + 1));
    }
    return out;
  };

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
              {isLegacyTab
                ? t('Kelola hierarki :lvl1, :lvl2, dan :lvl3.', { lvl1, lvl2, lvl3 })
                : `${t('Hierarki aktif:')} ${levelChainText}`}
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {isLegacyTab ? (
              <>
                <Button variant="outline" onClick={() => router.get('/settings/organization/levels')}>
                  <SlidersHorizontal className="size-4 mr-1.5" />
                  {t('Konfigurasi Level')}
                </Button>
                <Button variant="outline" onClick={openLabelsModal}>
                  <Settings2 className="size-4 mr-1.5" />
                  {t('Atur Istilah')}
                </Button>
                <Button onClick={openCreateLegacy}>
                  <Plus className="size-4 mr-1.5" />
                  {t('Tambah :unit', { unit: currentLegacyLabel })}
                </Button>
              </>
            ) : tab === 'levels' ? (
              <Button onClick={openCreateLevel}>
                <Plus className="size-4 mr-1.5" />
                {t('Tambah Level')}
              </Button>
            ) : (
              <>
                <Button variant="outline" onClick={() => router.get('/settings/organization/levels')}>
                  <SlidersHorizontal className="size-4 mr-1.5" />
                  {t('Konfigurasi Level')}
                </Button>
                <Button onClick={() => openCreateUnit()}>
                  <Plus className="size-4 mr-1.5" />
                  {t('Tambah :unit', { unit: activeLevel?.name ?? t('Unit') })}
                </Button>
              </>
            )}
          </div>
        </div>

        {/* Dynamic N-Level Organization View */}
        {!isLegacyTab && (
          <Tabs value={activeDynamicTabValue} onValueChange={switchDynamicTab}>
            <TabsList className="flex-wrap h-auto">
              {levels.map((lvl) => (
                <TabsTrigger key={lvl.id} value={`level-${lvl.id}`} className="gap-1.5">
                  <Building2 className="size-4" />
                  <span>{lvl.name}</span>
                  <Badge variant="secondary" className="ml-1 text-[10px] px-1.5 py-0">
                    L{lvl.depth}
                  </Badge>
                </TabsTrigger>
              ))}
              <TabsTrigger value="tree" className="gap-1.5">
                <GitFork className="size-4" />
                {t('Tree Hierarki')}
              </TabsTrigger>
              <TabsTrigger value="levels" className="gap-1.5">
                <SlidersHorizontal className="size-4" />
                {t('Konfigurasi Level')}
              </TabsTrigger>
            </TabsList>

            {/* Units Tab per Active Level */}
            {tab === 'units' && units && activeLevel && (
              <TabsContent value={`level-${activeLevel.id}`}>
                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <div>
                        <CardTitle className="text-base">{t('Daftar :unit', { unit: activeLevel.name })}</CardTitle>
                        <CardDescription className="text-xs mt-0.5 flex flex-wrap gap-2">
                          <span>Level {activeLevel.depth}</span>
                          {activeLevel.can_submit_rkap && <Badge variant="default" className="text-[10px]">{t('Pengaju RKAP')}</Badge>}
                          {activeLevel.requires_approval && (
                            <Badge variant="outline" className="text-[10px]">
                              {t('Approval:')} {activeLevel.approval_role_name || '-'}
                            </Badge>
                          )}
                          {activeLevel.is_summary_level && <Badge variant="secondary" className="text-[10px]">{t('Level Summary')}</Badge>}
                        </CardDescription>
                      </div>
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
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                          <tr>
                            <th className="px-4 py-3 text-left w-32">{t('Kode')}</th>
                            <th className="px-4 py-3 text-left">{t('Nama')}</th>
                            {activeLevel.depth > 1 && <th className="px-4 py-3 text-left">{t('Induk')}</th>}
                            <th className="px-4 py-3 text-center w-36">{t('Sub-Unit / User')}</th>
                            <th className="px-4 py-3 text-center w-28">{t('Verifikator')}</th>
                            <th className="px-4 py-3 text-center w-24">{t('Status')}</th>
                            <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                          {units.data.map((u) => (
                            <tr key={u.id} className="hover:bg-muted/30">
                              <td className="px-4 py-3 font-mono text-xs font-semibold">{u.code}</td>
                              <td className="px-4 py-3">
                                <div className="font-medium">{u.name}</div>
                                {u.description && <div className="text-xs text-muted-foreground">{u.description}</div>}
                              </td>
                              {activeLevel.depth > 1 && (
                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                  {u.parent ? `${u.parent.code} — ${u.parent.name}` : '-'}
                                </td>
                              )}
                              <td className="px-4 py-3 text-center text-xs">
                                <Badge variant="secondary">{u.children_count ?? 0}</Badge>{' '}
                                <Badge variant="outline">{u.users_count ?? 0}</Badge>
                              </td>
                              <td className="px-4 py-3 text-center">
                                {u.is_verifier && <Badge variant="default">Verifier</Badge>}
                              </td>
                              <td className="px-4 py-3 text-center">
                                <button
                                  type="button"
                                  onClick={() => router.patch(`/settings/organization/units/${u.id}/toggle`, {}, { preserveScroll: true })}
                                >
                                  <Badge variant={u.is_active ? 'default' : 'secondary'}>
                                    {u.is_active ? t('Aktif') : t('Nonaktif')}
                                  </Badge>
                                </button>
                              </td>
                              <td className="px-4 py-3 text-right">
                                <div className="inline-flex items-center gap-1">
                                  <Button size="sm" variant="ghost" onClick={() => openEditUnit(u)}>
                                    <Pencil className="size-3.5" />
                                  </Button>
                                  <Button
                                    size="sm"
                                    variant="ghost"
                                    className="text-destructive hover:text-destructive"
                                    onClick={() => handleDelete(u.id, u.name)}
                                  >
                                    <Trash2 className="size-3.5" />
                                  </Button>
                                </div>
                              </td>
                            </tr>
                          ))}
                          {units.data.length === 0 && (
                            <tr>
                              <td colSpan={activeLevel.depth > 1 ? 7 : 6} className="px-4 py-10 text-center text-muted-foreground text-xs">
                                {t('Belum ada unit pada level ini.')}
                              </td>
                            </tr>
                          )}
                        </tbody>
                      </table>
                    </div>
                    <PaginationBar
                      currentPage={units.current_page}
                      lastPage={units.last_page}
                      total={units.total}
                      from={units.from}
                      to={units.to}
                      onPageChange={applySearch}
                    />
                  </CardContent>
                </Card>
              </TabsContent>
            )}

            {/* Tree Tab */}
            {tab === 'tree' && (
              <TabsContent value="tree">
                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <CardTitle className="text-base">{t('Pohon Struktur Organisasi')}</CardTitle>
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
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                          <tr>
                            <th className="px-4 py-3 text-left w-32">{t('Kode')}</th>
                            <th className="px-4 py-3 text-left">{t('Unit Organisasi')}</th>
                            <th className="px-4 py-3 text-left w-40">{t('Level')}</th>
                            <th className="px-4 py-3 text-center w-24">{t('User')}</th>
                            <th className="px-4 py-3 text-center w-24">{t('Status')}</th>
                            <th className="px-4 py-3 text-right w-32">{t('Aksi')}</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                          {search.trim() !== '' && treeUnits
                            ? treeUnits.map((u) => (
                                <tr key={u.id} className="hover:bg-muted/30">
                                  <td className="px-4 py-2.5 font-mono text-xs font-semibold">{u.code}</td>
                                  <td className="px-4 py-2.5 font-medium">{u.name}</td>
                                  <td className="px-4 py-2.5 text-xs"><Badge variant="outline">L{u.depth}: {u.level?.name}</Badge></td>
                                  <td className="px-4 py-2.5 text-center"><Badge variant="secondary">{u.users_count ?? 0}</Badge></td>
                                  <td className="px-4 py-2.5 text-center">
                                    <Badge variant={u.is_active ? 'default' : 'secondary'}>{u.is_active ? t('Aktif') : t('Nonaktif')}</Badge>
                                  </td>
                                  <td className="px-4 py-2.5 text-right">
                                    <Button size="sm" variant="ghost" onClick={() => openEditUnit(u)}><Pencil className="size-3.5" /></Button>
                                  </td>
                                </tr>
                              ))
                            : renderTreeRows(null, 0)}
                        </tbody>
                      </table>
                    </div>
                  </CardContent>
                </Card>
              </TabsContent>
            )}

            {/* Levels Configuration Tab */}
            {tab === 'levels' && (
              <TabsContent value="levels">
                <Card>
                  <CardHeader>
                    <CardTitle className="text-base">{t('Konfigurasi Tingkatan (Level) Organisasi')}</CardTitle>
                    <CardDescription>
                      {t('Tambah, ubah urutan/nama, atau hapus level kosong sesuai struktur perusahaan. Penambahan level baru aman dilakukan kapan saja; penghapusan level hanya diizinkan bila tidak memiliki unit.')}
                    </CardDescription>
                  </CardHeader>
                  <CardContent className="p-0">
                    <div className="overflow-x-auto">
                      <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                          <tr>
                            <th className="px-4 py-3 text-center w-20">{t('Urutan')}</th>
                            <th className="px-4 py-3 text-left">{t('Nama Level')}</th>
                            <th className="px-4 py-3 text-left">{t('Peran & Alur RKAP')}</th>
                            <th className="px-4 py-3 text-center w-24">{t('Unit')}</th>
                            <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                          {levels.map((lvl) => (
                            <tr key={lvl.id} className="hover:bg-muted/30">
                              <td className="px-4 py-3 text-center font-mono font-bold">L{lvl.depth}</td>
                              <td className="px-4 py-3">
                                <div className="font-semibold text-foreground">{lvl.name}</div>
                                {lvl.name_en && <div className="text-xs text-muted-foreground">{lvl.name_en}</div>}
                              </td>
                              <td className="px-4 py-3">
                                <div className="flex flex-wrap gap-1.5">
                                  {lvl.can_submit_rkap && <Badge variant="default">{t('Pengaju RKAP')}</Badge>}
                                  {lvl.requires_approval && (
                                    <Badge variant="outline">
                                      {t('Approval:')} {lvl.approval_role_name || '-'}
                                    </Badge>
                                  )}
                                  {lvl.is_summary_level && <Badge variant="secondary">{t('Level Summary')}</Badge>}
                                  {!lvl.is_active && <Badge variant="destructive">{t('Nonaktif')}</Badge>}
                                </div>
                              </td>
                              <td className="px-4 py-3 text-center">
                                <Badge variant="secondary">{lvl.units_count ?? 0}</Badge>
                              </td>
                              <td className="px-4 py-3 text-right">
                                <div className="inline-flex items-center gap-1">
                                  <Button size="sm" variant="ghost" onClick={() => openEditLevel(lvl)}>
                                    <Pencil className="size-3.5" />
                                  </Button>
                                  <Button
                                    size="sm"
                                    variant="ghost"
                                    disabled={(lvl.units_count ?? 0) > 0 || levels.length <= 1}
                                    className="text-destructive hover:text-destructive disabled:opacity-30"
                                    title={(lvl.units_count ?? 0) > 0 ? t('Tidak dapat dihapus selama masih ada unit') : t('Hapus level')}
                                    onClick={() => handleDeleteLevel(lvl)}
                                  >
                                    <Trash2 className="size-3.5" />
                                  </Button>
                                </div>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </CardContent>
                </Card>
              </TabsContent>
            )}
          </Tabs>
        )}

        {/* Legacy 3-Level View (preserved for direct legacy routes) */}
        {isLegacyTab && (
          <Tabs value={tab} onValueChange={switchLegacyTab}>
            <TabsList>
              <TabsTrigger value="directorates" className="gap-1.5"><Building2 className="size-4" />{lvl1}</TabsTrigger>
              <TabsTrigger value="departments" className="gap-1.5"><Network className="size-4" />{lvl2}</TabsTrigger>
              <TabsTrigger value="bureaus" className="gap-1.5"><Layers className="size-4" />{lvl3}</TabsTrigger>
            </TabsList>

            <TabsContent value="directorates">
              {paginatedDirectorates && (
                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <CardTitle className="text-base">{t('Daftar :unit', { unit: lvl1 })}</CardTitle>
                      <form onSubmit={(e) => { e.preventDefault(); applySearch(1); }} className="flex gap-2 w-full sm:w-80">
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
                              <button type="button" onClick={() => router.patch(`/settings/organization/directorates/${d.id}/toggle`, {}, { preserveScroll: true })}>
                                <Badge variant={d.is_active ? 'default' : 'secondary'}>{d.is_active ? t('Aktif') : t('Nonaktif')}</Badge>
                              </button>
                            </td>
                            <td className="px-4 py-3 text-right">
                              <div className="inline-flex items-center gap-1">
                                <Button size="sm" variant="ghost" onClick={() => openEditDirectorate(d)}><Pencil className="size-3.5" /></Button>
                                <Button size="sm" variant="ghost" className="text-destructive hover:text-destructive" onClick={() => handleDelete(d.id, d.name)}><Trash2 className="size-3.5" /></Button>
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

            <TabsContent value="departments">
              {paginatedDepartments && (
                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <CardTitle className="text-base">{t('Daftar :unit', { unit: lvl2 })}</CardTitle>
                      <form onSubmit={(e) => { e.preventDefault(); applySearch(1); }} className="flex gap-2 w-full sm:w-80">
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
                            <td className="px-4 py-3 text-center">{d.is_verifier && <Badge variant="default">Verifier</Badge>}</td>
                            <td className="px-4 py-3 text-center"><Badge variant={d.is_active ? 'default' : 'secondary'}>{d.is_active ? t('Aktif') : t('Nonaktif')}</Badge></td>
                            <td className="px-4 py-3 text-right">
                              <div className="inline-flex items-center gap-1">
                                <Button size="sm" variant="ghost" onClick={() => openEditDepartment(d)}><Pencil className="size-3.5" /></Button>
                                <Button size="sm" variant="ghost" className="text-destructive hover:text-destructive" onClick={() => handleDelete(d.id, d.name)}><Trash2 className="size-3.5" /></Button>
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

            <TabsContent value="bureaus">
              {bureaus && (
                <Card>
                  <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <CardTitle className="text-base">{t('Daftar :unit', { unit: lvl3 })}</CardTitle>
                      <form onSubmit={(e) => { e.preventDefault(); applySearch(1); }} className="flex gap-2 w-full sm:w-80">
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
                            <td className="px-4 py-3 text-center"><Badge variant={b.is_active ? 'default' : 'secondary'}>{b.is_active ? t('Aktif') : t('Nonaktif')}</Badge></td>
                            <td className="px-4 py-3 text-right">
                              <div className="inline-flex items-center gap-1">
                                <Button size="sm" variant="ghost" onClick={() => openEditBureau(b)}><Pencil className="size-3.5" /></Button>
                                <Button size="sm" variant="ghost" className="text-destructive hover:text-destructive" onClick={() => handleDelete(b.id, b.name)}><Trash2 className="size-3.5" /></Button>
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
        )}
      </div>

      {/* Create / Edit Unit Modal */}
      <Dialog open={modalOpen} onOpenChange={setModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {isLegacyTab
                ? (editingId ? t('Edit :unit', { unit: currentLegacyLabel }) : t('Tambah :unit', { unit: currentLegacyLabel }))
                : (editingId ? t('Edit :unit', { unit: selectedModalLevel?.name ?? t('Unit') }) : t('Tambah :unit', { unit: selectedModalLevel?.name ?? t('Unit') }))}
            </DialogTitle>
            <DialogDescription>{t('Lengkapi informasi unit organisasi.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSave} className="space-y-4">
            {!isLegacyTab && (
              <>
                <div className="space-y-1.5">
                  <Label>{t('Level')}</Label>
                  <select
                    value={unitLevelId}
                    onChange={(e) => {
                      const nextLvlId = e.target.value;
                      setUnitLevelId(nextLvlId);
                      const nextLvl = levels.find((l) => String(l.id) === nextLvlId);
                      if (nextLvl && nextLvl.depth > 1) {
                        const candidates = allUnits.filter((u) => u.depth === nextLvl.depth - 1 && u.id !== editingId);
                        setParentId(candidates[0] ? String(candidates[0].id) : '');
                      } else {
                        setParentId('');
                      }
                    }}
                    required
                    className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                  >
                    {levels.map((l) => (
                      <option key={l.id} value={l.id}>L{l.depth} — {l.name}</option>
                    ))}
                  </select>
                </div>
                {selectedModalLevel && selectedModalLevel.depth > 1 && (
                  <div className="space-y-1.5">
                    <Label>{t('Unit Induk')}</Label>
                    <select
                      value={parentId}
                      onChange={(e) => setParentId(e.target.value)}
                      required
                      className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('-- Pilih Unit Induk --')}</option>
                      {validParentsForModalLevel.map((p) => (
                        <option key={p.id} value={p.id}>{p.code} — {p.name}</option>
                      ))}
                    </select>
                    {errors.parent_id && <p className="text-xs text-destructive">{errors.parent_id}</p>}
                  </div>
                )}
              </>
            )}

            {isLegacyTab && tab === 'departments' && (
              <div className="space-y-1.5">
                <Label>{lvl1}</Label>
                <select value={parentId} onChange={(e) => setParentId(e.target.value)} required className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm">
                  <option value="">{t('-- Pilih :unit --', { unit: lvl1 })}</option>
                  {dirOptions.map((d) => <option key={d.id} value={d.id}>{d.code} — {d.name}</option>)}
                </select>
              </div>
            )}
            {isLegacyTab && tab === 'bureaus' && (
              <div className="space-y-1.5">
                <Label>{lvl2}</Label>
                <select value={parentId} onChange={(e) => setParentId(e.target.value)} required className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm">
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
            {!isLegacyTab && (
              <div className="space-y-1.5">
                <Label>{t('Nama (English, Opsional)')}</Label>
                <Input value={nameEn} onChange={(e) => setNameEn(e.target.value)} />
              </div>
            )}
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
              {((!isLegacyTab) || tab === 'departments') && (
                <label className="flex items-center gap-2 text-sm cursor-pointer">
                  <input
                    type="checkbox"
                    checked={isVerifier}
                    onChange={(e) => setIsVerifier(e.target.checked)}
                    className="size-4 rounded border-border accent-primary"
                  />
                  <span>{isLegacyTab ? t(':unit Verifikator', { unit: lvl2 }) : t('Unit Verifikator')}</span>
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

      {/* Level Config Modal */}
      <Dialog open={levelModalOpen} onOpenChange={setLevelModalOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editingLevel ? t('Edit Level Organisasi') : t('Tambah Level Organisasi')}</DialogTitle>
            <DialogDescription>
              {t('Tentukan nama level, hak pengajuan RKAP, peran approval, dan status level summary.')}
            </DialogDescription>
          </DialogHeader>
          <form onSubmit={handleSaveLevel} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label>{t('Nama Level (ID)')}</Label>
                <Input value={lvlName} onChange={(e) => setLvlName(e.target.value)} placeholder="Divisi / Bagian / Seksi" required />
                {levelErrors.name && <p className="text-xs text-destructive">{levelErrors.name}</p>}
              </div>
              <div className="space-y-1.5">
                <Label>{t('Nama Level (EN, Opsional)')}</Label>
                <Input value={lvlNameEn} onChange={(e) => setLvlNameEn(e.target.value)} placeholder="Division / Section" />
              </div>
            </div>

            {!editingLevel && (
              <div className="space-y-1.5">
                <Label>{t('Posisi Urutan Level (1 = Paling Atas)')}</Label>
                <Input
                  type="number"
                  min={1}
                  max={levels.length + 1}
                  value={lvlDepth}
                  onChange={(e) => setLvlDepth(e.target.value)}
                />
                <p className="text-xs text-muted-foreground">
                  {t('Level di bawah posisi ini akan otomatis bergeser turun 1 tingkat.')}
                </p>
              </div>
            )}

            <div className="space-y-2 rounded-md border border-border p-3 bg-muted/20">
              <label className="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" checked={lvlCanSubmit} onChange={(e) => setLvlCanSubmit(e.target.checked)} className="size-4 rounded border-border accent-primary" />
                <span>{t('Dapat Mengajukan RKAP (can_submit_rkap)')}</span>
              </label>
              <label className="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" checked={lvlRequiresApproval} onChange={(e) => setLvlRequiresApproval(e.target.checked)} className="size-4 rounded border-border accent-primary" />
                <span>{t('Menjadi Tahap Approval RKAP (requires_approval)')}</span>
              </label>
              <label className="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" checked={lvlIsSummary} onChange={(e) => setLvlIsSummary(e.target.checked)} className="size-4 rounded border-border accent-primary" />
                <span>{t('Level Agregasi Summary & Kelengkapan')}</span>
              </label>
              <label className="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" checked={lvlIsActive} onChange={(e) => setLvlIsActive(e.target.checked)} className="size-4 rounded border-border accent-primary" />
                <span>{t('Aktif')}</span>
              </label>
            </div>

            {lvlRequiresApproval && (
              <div className="space-y-1.5">
                <Label>{t('Role Approver untuk Level Ini')}</Label>
                <select
                  value={lvlApprovalRole}
                  onChange={(e) => setLvlApprovalRole(e.target.value)}
                  className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">{t('-- Pilih Role --')}</option>
                  {roles.map((r) => (
                    <option key={r} value={r}>{r}</option>
                  ))}
                </select>
              </div>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setLevelModalOpen(false)} disabled={savingLevel}>{t('Batal')}</Button>
              <Button type="submit" disabled={savingLevel}>{savingLevel ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Organization Wording / Labels Modal (Legacy 3-Level quick shortcut) */}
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
              <Input id="org-lvl-1" value={label1} onChange={(e) => setLabel1(e.target.value)} placeholder={orgLabelMeta?.defaults.level_1 ?? 'Direktorat'} maxLength={50} required />
              <p className="text-xs text-muted-foreground">{t('Default (.env):')} {orgLabelMeta?.defaults.level_1 ?? 'Direktorat'}</p>
              {labelErrors.level_1 && <p className="text-xs text-destructive">{labelErrors.level_1}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="org-lvl-2">{t('Level 2 (Tingkat Menengah)')}</Label>
              <Input id="org-lvl-2" value={label2} onChange={(e) => setLabel2(e.target.value)} placeholder={orgLabelMeta?.defaults.level_2 ?? 'Departemen'} maxLength={50} required />
              <p className="text-xs text-muted-foreground">{t('Default (.env):')} {orgLabelMeta?.defaults.level_2 ?? 'Departemen'}</p>
              {labelErrors.level_2 && <p className="text-xs text-destructive">{labelErrors.level_2}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="org-lvl-3">{t('Level 3 (Unit Kerja / Pelaksana)')}</Label>
              <Input id="org-lvl-3" value={label3} onChange={(e) => setLabel3(e.target.value)} placeholder={orgLabelMeta?.defaults.level_3 ?? 'Biro'} maxLength={50} required />
              <p className="text-xs text-muted-foreground">{t('Default (.env):')} {orgLabelMeta?.defaults.level_3 ?? 'Biro'}</p>
              {labelErrors.level_3 && <p className="text-xs text-destructive">{labelErrors.level_3}</p>}
            </div>
            <div className="rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
              {t('Pratinjau hierarki:')}{' '}
              <span className="font-semibold text-foreground">{label1 || '-'} → {label2 || '-'} → {label3 || '-'}</span>
            </div>
            <DialogFooter className="gap-2 sm:justify-between">
              {orgLabelMeta?.isCustom ? (
                <Button type="button" variant="ghost" onClick={handleResetLabels} disabled={savingLabels}>
                  <RotateCcw className="size-3.5 mr-1.5" />
                  {t('Reset Default')}
                </Button>
              ) : <span />}
              <div className="flex items-center gap-2">
                <Button type="button" variant="outline" onClick={() => setLabelsModalOpen(false)} disabled={savingLabels}>{t('Batal')}</Button>
                <Button type="submit" disabled={savingLabels}>{savingLabels ? t('Menyimpan...') : t('Simpan')}</Button>
              </div>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
