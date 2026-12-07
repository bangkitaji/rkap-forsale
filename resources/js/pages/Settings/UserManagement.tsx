import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { KeyRound, Pencil, Plus, Search, Shield, Trash2, Users } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import type { PaginatedResult } from '@/types/master-settings';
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

interface UserRow {
  id: number;
  name: string;
  email: string;
  position: string | null;
  organization_unit_id?: number | null;
  organization_unit_name?: string;
  organization_unit_path?: string | null;
  bureau_id: number | null;
  department_id: number | null;
  directorate_id: number | null;
  google_linked?: boolean;
  has_local_password?: boolean;
  roles: { id: number; name: string }[];
  bureau?: { id: number; code: string; name: string } | null;
  department?: { id: number; code: string; name: string } | null;
  directorate?: { id: number; code: string; name: string } | null;
}

interface RoleRow {
  id: number;
  name: string;
  permissions: { id: number; name: string }[];
}

interface PermissionRow {
  id: number;
  name: string;
}

interface OrgOption {
  id: number;
  code: string;
  name: string;
}

interface OrgLevelOption {
  id: number;
  depth: number;
  code: string;
  name: string;
}

interface OrgUnitOption {
  id: number;
  organization_level_id: number;
  parent_id: number | null;
  code: string;
  name: string;
  depth: number;
  path: string;
}

interface UserManagementProps {
  tab: 'users' | 'roles' | 'permissions';
  users?: PaginatedResult<UserRow>;
  roles?: PaginatedResult<RoleRow> | { id: number; name: string }[];
  permissions?: PaginatedResult<PermissionRow> | PermissionRow[];
  orgLevels?: OrgLevelOption[];
  orgUnits?: OrgUnitOption[];
  bureaus?: OrgOption[];
  departments?: OrgOption[];
  directorates?: OrgOption[];
  filters: { search: string };
}

export default function UserManagement({
  tab,
  users,
  roles,
  permissions,
  orgLevels = [],
  orgUnits = [],
  bureaus = [],
  departments = [],
  directorates = [],
  filters,
}: UserManagementProps) {
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();
  const [search, setSearch] = useState(filters.search);

  // User modal state
  const [userModal, setUserModal] = useState(false);
  const [editingUser, setEditingUser] = useState<UserRow | null>(null);
  const [uName, setUName] = useState('');
  const [uEmail, setUEmail] = useState('');
  const [uPassword, setUPassword] = useState('');
  const [uSsoOnly, setUSsoOnly] = useState(false);
  const [uPosition, setUPosition] = useState('');
  const [uRoles, setURoles] = useState<string[]>([]);
  const [orgType, setOrgType] = useState('');
  const [selectedUnitChain, setSelectedUnitChain] = useState<Record<number, string>>({});
  const [bureauId, setBureauId] = useState('');
  const [departmentId, setDepartmentId] = useState('');
  const [directorateId, setDirectorateId] = useState('');

  // Role modal state
  const [roleModal, setRoleModal] = useState(false);
  const [editingRole, setEditingRole] = useState<RoleRow | null>(null);
  const [rName, setRName] = useState('');
  const [rPermissions, setRPermissions] = useState<string[]>([]);

  // Permission modal state
  const [permModal, setPermModal] = useState(false);
  const [editingPerm, setEditingPerm] = useState<PermissionRow | null>(null);
  const [pName, setPName] = useState('');

  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const switchTab = (nextTab: string) => {
    setSearch('');
    router.get(`/settings/user-management/${nextTab}`);
  };

  const applySearch = (page = 1) => {
    router.get(
      `/settings/user-management/${tab}`,
      { search: search || undefined, page: page > 1 ? page : undefined },
      { preserveState: true, replace: true },
    );
  };

  const openCreateUser = () => {
    setEditingUser(null);
    setUName('');
    setUEmail('');
    setUPassword('');
    setUSsoOnly(false);
    setUPosition('');
    setURoles([]);
    setOrgType('');
    setSelectedUnitChain({});
    setBureauId('');
    setDepartmentId('');
    setDirectorateId('');
    setErrors({});
    setUserModal(true);
  };

  const openEditUser = (u: UserRow) => {
    setEditingUser(u);
    setUName(u.name);
    setUEmail(u.email);
    setUPassword('');
    setUSsoOnly(u.has_local_password === false);
    setUPosition(u.position ?? '');
    setURoles(u.roles.map((r) => r.name));
    if (u.organization_unit_path) {
      const ids = u.organization_unit_path.split('/').filter(Boolean).map(Number);
      const chain: Record<number, string> = {};
      for (const uid of ids) {
        const unit = orgUnits.find((x) => x.id === uid);
        if (unit) {
          chain[unit.depth] = String(unit.id);
        }
      }
      setSelectedUnitChain(chain);
    } else {
      setSelectedUnitChain({});
    }
    if (u.bureau_id) {
      setOrgType('bureau');
      setBureauId(String(u.bureau_id));
      setDepartmentId('');
      setDirectorateId('');
    } else if (u.department_id) {
      setOrgType('department');
      setDepartmentId(String(u.department_id));
      setBureauId('');
      setDirectorateId('');
    } else if (u.directorate_id) {
      setOrgType('directorate');
      setDirectorateId(String(u.directorate_id));
      setBureauId('');
      setDepartmentId('');
    } else {
      setOrgType('');
      setBureauId('');
      setDepartmentId('');
      setDirectorateId('');
    }
    setErrors({});
    setUserModal(true);
  };

  const saveUser = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editingUser ? `/settings/user-management/users/${editingUser.id}` : '/settings/user-management/users';
    const method = editingUser ? 'put' : 'post';

    const deepestUnitId = orgLevels.length > 0
      ? [...orgLevels]
          .sort((a, b) => b.depth - a.depth)
          .map((l) => selectedUnitChain[l.depth])
          .find((v) => Boolean(v))
      : undefined;

    router[method](
      url,
      {
        name: uName,
        email: uEmail,
        sso_only: uSsoOnly,
        password: uSsoOnly ? null : uPassword || null,
        position: uPosition || null,
        roles: uRoles,
        organization_unit_id: deepestUnitId ? Number(deepestUnitId) : null,
        organization_type: orgType || null,
        bureau_id: orgType === 'bureau' && bureauId ? Number(bureauId) : null,
        department_id: orgType === 'department' && departmentId ? Number(departmentId) : null,
        directorate_id: orgType === 'directorate' && directorateId ? Number(directorateId) : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => setUserModal(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const saveRole = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editingRole ? `/settings/user-management/roles/${editingRole.id}` : '/settings/user-management/roles';
    const method = editingRole ? 'put' : 'post';
    router[method](
      url,
      { name: rName, permissions: rPermissions },
      {
        preserveScroll: true,
        onSuccess: () => setRoleModal(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const savePerm = (e: FormEvent) => {
    e.preventDefault();
    setSaving(true);
    const url = editingPerm
      ? `/settings/user-management/permissions/${editingPerm.id}`
      : '/settings/user-management/permissions';
    const method = editingPerm ? 'put' : 'post';
    router[method](
      url,
      { name: pName },
      {
        preserveScroll: true,
        onSuccess: () => setPermModal(false),
        onError: (errs) => setErrors(errs),
        onFinish: () => setSaving(false),
      },
    );
  };

  const allRoleOptions = Array.isArray(roles) ? roles : [];
  const paginatedRoles = !Array.isArray(roles) ? roles : undefined;
  const allPermissionOptions = Array.isArray(permissions) ? permissions : [];
  const paginatedPermissions = !Array.isArray(permissions) ? permissions : undefined;

  return (
    <AppLayout
      title={t('Manajemen Pengguna')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Manajemen Pengguna') },
      ]}
    >
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-foreground">{t('Manajemen Pengguna & Akses')}</h1>
            <p className="text-sm text-muted-foreground">{t('Kelola akun pengguna, role, dan izin akses sistem.')}</p>
          </div>
          {tab === 'users' && (
            <Button onClick={openCreateUser}><Plus className="size-4 mr-1.5" />{t('Tambah Pengguna')}</Button>
          )}
          {tab === 'roles' && (
            <Button
              onClick={() => {
                setEditingRole(null);
                setRName('');
                setRPermissions([]);
                setErrors({});
                setRoleModal(true);
              }}
            >
              <Plus className="size-4 mr-1.5" />{t('Tambah Role')}
            </Button>
          )}
          {tab === 'permissions' && (
            <Button
              onClick={() => {
                setEditingPerm(null);
                setPName('');
                setErrors({});
                setPermModal(true);
              }}
            >
              <Plus className="size-4 mr-1.5" />{t('Tambah Permission')}
            </Button>
          )}
        </div>

        <Tabs value={tab} onValueChange={switchTab}>
          <TabsList>
            <TabsTrigger value="users" className="gap-1.5"><Users className="size-4" />{t('Pengguna')}</TabsTrigger>
            <TabsTrigger value="roles" className="gap-1.5"><Shield className="size-4" />{t('Role')}</TabsTrigger>
            <TabsTrigger value="permissions" className="gap-1.5"><KeyRound className="size-4" />{t('Permission')}</TabsTrigger>
          </TabsList>

          {/* Users Tab */}
          <TabsContent value="users">
            {users && (
              <Card>
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle className="text-base">{t('Daftar Pengguna')}</CardTitle>
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        applySearch(1);
                      }}
                      className="flex gap-2 w-full sm:w-80"
                    >
                      <div className="relative flex-1">
                        <Search className="size-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                        <Input
                          value={search}
                          onChange={(e) => setSearch(e.target.value)}
                          placeholder={t('Cari nama atau email...')}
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
                          <th className="px-4 py-3 text-left">{t('Pengguna')}</th>
                          <th className="px-4 py-3 text-left">{t('Unit Organisasi')}</th>
                          <th className="px-4 py-3 text-left">{t('Role')}</th>
                          <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {users.data.map((u) => (
                          <tr key={u.id} className="hover:bg-muted/30">
                            <td className="px-4 py-3">
                              <div className="flex flex-wrap items-center gap-1.5">
                                <span className="font-medium text-foreground">{u.name}</span>
                                {u.has_local_password === false && (
                                  <Badge variant="outline" className="text-[10px]">SSO-Only</Badge>
                                )}
                                {u.google_linked && (
                                  <Badge variant="secondary" className="text-[10px]">Google</Badge>
                                )}
                              </div>
                              <div className="text-xs text-muted-foreground">{u.email}</div>
                              {u.position && <div className="text-[11px] text-primary">{u.position}</div>}
                            </td>
                            <td className="px-4 py-3 text-xs text-muted-foreground">
                              {u.organization_unit_name || u.bureau?.name || u.department?.name || u.directorate?.name || '-'}
                            </td>
                            <td className="px-4 py-3">
                              <div className="flex flex-wrap gap-1">
                                {u.roles.map((r) => (
                                  <Badge key={r.id} variant="secondary" className="text-[11px]">{r.name}</Badge>
                                ))}
                              </div>
                            </td>
                            <td className="px-4 py-3 text-right">
                              <div className="inline-flex items-center gap-1">
                                <Button size="sm" variant="ghost" onClick={() => openEditUser(u)}>
                                  <Pencil className="size-3.5" />
                                </Button>
                                <Button
                                  size="sm"
                                  variant="ghost"
                                  className="text-destructive hover:text-destructive"
                                  onClick={() => {
                                    if (window.confirm(t(`Hapus pengguna "${u.name}"?`))) {
                                      router.delete(`/settings/user-management/users/${u.id}`, { preserveScroll: true });
                                    }
                                  }}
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
                  <PaginationBar
                    currentPage={users.current_page}
                    lastPage={users.last_page}
                    total={users.total}
                    from={users.from}
                    to={users.to}
                    onPageChange={applySearch}
                  />
                </CardContent>
              </Card>
            )}
          </TabsContent>

          {/* Roles Tab */}
          <TabsContent value="roles">
            {paginatedRoles && (
              <Card>
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle className="text-base">{t('Daftar Role')}</CardTitle>
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        applySearch(1);
                      }}
                      className="flex gap-2 w-full sm:w-80"
                    >
                      <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari role...')} />
                      <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                    </form>
                  </div>
                </CardHeader>
                <CardContent className="p-0">
                  <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                      <tr>
                        <th className="px-4 py-3 text-left w-56">{t('Nama Role')}</th>
                        <th className="px-4 py-3 text-left">{t('Permissions')}</th>
                        <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {paginatedRoles.data.map((role) => (
                        <tr key={role.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-medium">{role.name}</td>
                          <td className="px-4 py-3">
                            <div className="flex flex-wrap gap-1">
                              {role.permissions.slice(0, 6).map((p) => (
                                <Badge key={p.id} variant="outline" className="text-[11px]">{p.name}</Badge>
                              ))}
                              {role.permissions.length > 6 && (
                                <Badge variant="secondary" className="text-[11px]">+{role.permissions.length - 6}</Badge>
                              )}
                            </div>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                  setEditingRole(role);
                                  setRName(role.name);
                                  setRPermissions(role.permissions.map((p) => p.name));
                                  setErrors({});
                                  setRoleModal(true);
                                }}
                              >
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => {
                                  if (window.confirm(t(`Hapus role "${role.name}"?`))) {
                                    router.delete(`/settings/user-management/roles/${role.id}`, { preserveScroll: true });
                                  }
                                }}
                              >
                                <Trash2 className="size-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <PaginationBar
                    currentPage={paginatedRoles.current_page}
                    lastPage={paginatedRoles.last_page}
                    total={paginatedRoles.total}
                    from={paginatedRoles.from}
                    to={paginatedRoles.to}
                    onPageChange={applySearch}
                  />
                </CardContent>
              </Card>
            )}
          </TabsContent>

          {/* Permissions Tab */}
          <TabsContent value="permissions">
            {paginatedPermissions && (
              <Card>
                <CardHeader className="pb-3">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle className="text-base">{t('Daftar Permission')}</CardTitle>
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        applySearch(1);
                      }}
                      className="flex gap-2 w-full sm:w-80"
                    >
                      <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Cari permission...')} />
                      <Button type="submit" size="sm" variant="secondary">{t('Cari')}</Button>
                    </form>
                  </div>
                </CardHeader>
                <CardContent className="p-0">
                  <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-xs uppercase text-muted-foreground border-y border-border">
                      <tr>
                        <th className="px-4 py-3 text-left">{t('Nama Permission')}</th>
                        <th className="px-4 py-3 text-right w-28">{t('Aksi')}</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {paginatedPermissions.data.map((perm) => (
                        <tr key={perm.id} className="hover:bg-muted/30">
                          <td className="px-4 py-3 font-mono text-xs">{perm.name}</td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1">
                              <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => {
                                  setEditingPerm(perm);
                                  setPName(perm.name);
                                  setErrors({});
                                  setPermModal(true);
                                }}
                              >
                                <Pencil className="size-3.5" />
                              </Button>
                              <Button
                                size="sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                onClick={() => {
                                  if (window.confirm(t(`Hapus permission "${perm.name}"?`))) {
                                    router.delete(`/settings/user-management/permissions/${perm.id}`, { preserveScroll: true });
                                  }
                                }}
                              >
                                <Trash2 className="size-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <PaginationBar
                    currentPage={paginatedPermissions.current_page}
                    lastPage={paginatedPermissions.last_page}
                    total={paginatedPermissions.total}
                    from={paginatedPermissions.from}
                    to={paginatedPermissions.to}
                    onPageChange={applySearch}
                  />
                </CardContent>
              </Card>
            )}
          </TabsContent>
        </Tabs>
      </div>

      {/* User Modal */}
      <Dialog open={userModal} onOpenChange={setUserModal}>
        <DialogContent className="sm:max-w-lg max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editingUser ? t('Edit Pengguna') : t('Tambah Pengguna')}</DialogTitle>
            <DialogDescription>{t('Lengkapi identitas akun, unit organisasi, dan role pengguna.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={saveUser} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label>{t('Nama')}</Label>
                <Input value={uName} onChange={(e) => setUName(e.target.value)} required />
                {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
              </div>
              <div className="space-y-1.5">
                <Label>{t('Email')}</Label>
                <Input type="email" value={uEmail} onChange={(e) => setUEmail(e.target.value)} required />
                {errors.email && <p className="text-xs text-destructive">{errors.email}</p>}
              </div>
            </div>
            <label className="flex items-center gap-2 text-xs font-medium cursor-pointer rounded-md border border-border bg-muted/30 px-3 py-2">
              <input
                type="checkbox"
                checked={uSsoOnly}
                onChange={(e) => {
                  const checked = e.target.checked;
                  setUSsoOnly(checked);
                  if (checked) setUPassword('');
                }}
                className="size-4 rounded border-border accent-primary"
              />
              <span>{t('Login via Google SSO saja (tanpa password lokal)')}</span>
            </label>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label>
                  {uSsoOnly
                    ? t('Password (Nonaktif — SSO Only)')
                    : editingUser && editingUser.has_local_password !== false
                      ? t('Password Baru (Opsional)')
                      : t('Password')}
                </Label>
                <Input
                  type="password"
                  value={uPassword}
                  onChange={(e) => setUPassword(e.target.value)}
                  disabled={uSsoOnly}
                  required={!uSsoOnly && (!editingUser || editingUser.has_local_password === false)}
                />
                {errors.password && <p className="text-xs text-destructive">{errors.password}</p>}
              </div>
              <div className="space-y-1.5">
                <Label>{t('Jabatan')}</Label>
                <Input value={uPosition} onChange={(e) => setUPosition(e.target.value)} />
              </div>
            </div>
            {orgLevels.length > 0 ? (
              <div className="space-y-2">
                <Label>{t('Unit Organisasi (Bertingkat)')}</Label>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  {orgLevels.map((lvl) => {
                    const parentSelectedId = lvl.depth > 1 ? selectedUnitChain[lvl.depth - 1] : undefined;
                    const parentMissing = lvl.depth > 1 && !parentSelectedId;
                    const options = orgUnits.filter((u) => {
                      if (u.depth !== lvl.depth) return false;
                      if (lvl.depth > 1 && parentSelectedId) {
                        return String(u.parent_id) === parentSelectedId;
                      }
                      return lvl.depth === 1;
                    });
                    return (
                      <div key={lvl.id} className="space-y-1">
                        <Label className="text-xs text-muted-foreground">L{lvl.depth}: {lvl.name}</Label>
                        <select
                          value={selectedUnitChain[lvl.depth] ?? ''}
                          disabled={parentMissing}
                          onChange={(e) => {
                            const val = e.target.value;
                            setSelectedUnitChain((prev) => {
                              const next: Record<number, string> = {};
                              for (const [k, v] of Object.entries(prev)) {
                                if (Number(k) < lvl.depth) next[Number(k)] = v;
                              }
                              if (val) next[lvl.depth] = val;
                              return next;
                            });
                          }}
                          className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm disabled:opacity-50"
                        >
                          <option value="">{t('-- Tidak Ada / Semua di Atas --')}</option>
                          {options.map((o) => (
                            <option key={o.id} value={o.id}>{o.code} — {o.name}</option>
                          ))}
                        </select>
                      </div>
                    );
                  })}
                </div>
              </div>
            ) : (
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div className="space-y-1.5">
                  <Label>{t('Tipe Unit Organisasi')}</Label>
                  <select
                    value={orgType}
                    onChange={(e) => setOrgType(e.target.value)}
                    className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                  >
                    <option value="">{t('-- Tidak Ada --')}</option>
                    <option value="directorate">{lvl1}</option>
                    <option value="department">{lvl2}</option>
                    <option value="bureau">{lvl3}</option>
                  </select>
                </div>
                {orgType === 'directorate' && (
                  <div className="space-y-1.5">
                    <Label>{lvl1}</Label>
                    <select
                      value={directorateId}
                      onChange={(e) => setDirectorateId(e.target.value)}
                      className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('-- Pilih --')}</option>
                      {directorates.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                    </select>
                  </div>
                )}
                {orgType === 'department' && (
                  <div className="space-y-1.5">
                    <Label>{lvl2}</Label>
                    <select
                      value={departmentId}
                      onChange={(e) => setDepartmentId(e.target.value)}
                      className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('-- Pilih --')}</option>
                      {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                    </select>
                  </div>
                )}
                {orgType === 'bureau' && (
                  <div className="space-y-1.5">
                    <Label>{lvl3}</Label>
                    <select
                      value={bureauId}
                      onChange={(e) => setBureauId(e.target.value)}
                      className="flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                    >
                      <option value="">{t('-- Pilih --')}</option>
                      {bureaus.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                    </select>
                  </div>
                )}
              </div>
            )}
            <div className="space-y-1.5">
              <Label>{t('Role Pengguna')}</Label>
              <div className="grid grid-cols-2 gap-2 rounded-md border border-border p-3 max-h-40 overflow-y-auto">
                {allRoleOptions.map((r) => (
                  <label key={r.id} className="flex items-center gap-2 text-xs cursor-pointer">
                    <input
                      type="checkbox"
                      checked={uRoles.includes(r.name)}
                      onChange={() =>
                        setURoles((prev) =>
                          prev.includes(r.name) ? prev.filter((x) => x !== r.name) : [...prev, r.name],
                        )
                      }
                      className="size-4 rounded border-border accent-primary"
                    />
                    <span>{r.name}</span>
                  </label>
                ))}
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setUserModal(false)} disabled={saving}>{t('Batal')}</Button>
              <Button type="submit" disabled={saving}>{saving ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Role Modal */}
      <Dialog open={roleModal} onOpenChange={setRoleModal}>
        <DialogContent className="sm:max-w-lg max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editingRole ? t('Edit Role') : t('Tambah Role')}</DialogTitle>
            <DialogDescription>{t('Tentukan nama role dan izin aksesnya.')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={saveRole} className="space-y-4">
            <div className="space-y-1.5">
              <Label>{t('Nama Role')}</Label>
              <Input value={rName} onChange={(e) => setRName(e.target.value)} required />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>
            <div className="space-y-1.5">
              <Label>{t('Permissions')}</Label>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 rounded-md border border-border p-3 max-h-64 overflow-y-auto">
                {allPermissionOptions.map((p) => (
                  <label key={p.id} className="flex items-center gap-2 text-xs cursor-pointer">
                    <input
                      type="checkbox"
                      checked={rPermissions.includes(p.name)}
                      onChange={() =>
                        setRPermissions((prev) =>
                          prev.includes(p.name) ? prev.filter((x) => x !== p.name) : [...prev, p.name],
                        )
                      }
                      className="size-4 rounded border-border accent-primary"
                    />
                    <span className="truncate font-mono">{p.name}</span>
                  </label>
                ))}
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setRoleModal(false)} disabled={saving}>{t('Batal')}</Button>
              <Button type="submit" disabled={saving}>{saving ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Permission Modal */}
      <Dialog open={permModal} onOpenChange={setPermModal}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editingPerm ? t('Edit Permission') : t('Tambah Permission')}</DialogTitle>
            <DialogDescription>{t('Masukkan nama kunci permission (contoh: rkap.submission.view).')}</DialogDescription>
          </DialogHeader>
          <form onSubmit={savePerm} className="space-y-4">
            <div className="space-y-1.5">
              <Label>{t('Nama Permission')}</Label>
              <Input value={pName} onChange={(e) => setPName(e.target.value)} required />
              {errors.name && <p className="text-xs text-destructive">{errors.name}</p>}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setPermModal(false)} disabled={saving}>{t('Batal')}</Button>
              <Button type="submit" disabled={saving}>{saving ? t('Menyimpan...') : t('Simpan')}</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </AppLayout>
  );
}
