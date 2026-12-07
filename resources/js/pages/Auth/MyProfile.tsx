import { useState, type FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import {
  AlertTriangle,
  Building2,
  CheckCircle2,
  Eye,
  EyeOff,
  Loader2,
  Lock,
  ShieldCheck,
  User,
} from 'lucide-react';
import type { AppPageProps } from '@/types/inertia';
import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface ProfileData {
  name: string;
  email: string;
  position: string;
  bureau_name: string;
  department_name: string;
  directorate_name: string;
  org_chain?: Array<{ id: number; code: string; name: string; level_name: string; depth: number }>;
  role_name: string;
  has_local_password?: boolean;
  google_linked?: boolean;
}

interface MyProfileProps {
  activeTab: 'profile' | 'security';
  profile: ProfileData;
}

export default function MyProfile({ activeTab, profile }: MyProfileProps) {
  const { flash, rkapConfig } = usePage<AppPageProps>().props;
  const { t } = useTrans();
  const [tab, setTab] = useState<'profile' | 'security'>(activeTab);
  const [showCurrent, setShowCurrent] = useState(false);
  const [showNew, setShowNew] = useState(false);

  const profileForm = useForm({
    name: profile.name,
    email: profile.email,
  });

  const passwordForm = useForm({
    current_password: '',
    new_password: '',
    new_password_confirmation: '',
  });

  const handleTabChange = (next: string) => {
    const validTab = next === 'security' ? 'security' : 'profile';
    setTab(validTab);
    router.visit(`/my-profile/${validTab}`, {
      preserveState: true,
      replace: true,
      only: ['activeTab'],
    });
  };

  const submitProfile = (e: FormEvent) => {
    e.preventDefault();
    profileForm.put('/my-profile', {
      preserveScroll: true,
    });
  };

  const submitPassword = (e: FormEvent) => {
    e.preventDefault();
    passwordForm.put('/my-profile/password', {
      preserveScroll: true,
      onSuccess: () => passwordForm.reset(),
    });
  };

  const orgLabels = rkapConfig?.org_labels ?? {
    level_1: 'Direktorat',
    level_2: 'Departemen',
    level_3: 'Biro',
  };

  return (
    <AppLayout
      title={t('My Profile & Settings')}
      breadcrumb={[
        { label: t('Account') },
        { label: t('My Profile & Settings') },
      ]}
    >
      <div className="space-y-6 max-w-4xl">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-foreground">
            {t('My Profile & Settings')}
          </h1>
          <p className="text-sm text-muted-foreground mt-1">
            {t('Kelola informasi akun, organisasi, dan keamanan kata sandi Anda.')}
          </p>
        </div>

        <Tabs value={tab} onValueChange={handleTabChange}>
          <TabsList>
            <TabsTrigger value="profile">
              <User className="size-4" />
              <span>{t('Profile Info')}</span>
            </TabsTrigger>
            <TabsTrigger value="security">
              <Lock className="size-4" />
              <span>{t('Security')}</span>
            </TabsTrigger>
          </TabsList>

          {/* Profile Info Tab */}
          <TabsContent value="profile">
            <Card>
              <CardHeader>
                <CardTitle>{t('Profile Details')}</CardTitle>
                <CardDescription>
                  {t('Perbarui nama tampilan dan alamat email akun Anda.')}
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-6">
                {flash.message_profile && (
                  <Alert variant="success">
                    <CheckCircle2 className="size-4" />
                    <AlertDescription>{flash.message_profile}</AlertDescription>
                  </Alert>
                )}

                <form onSubmit={submitProfile} className="space-y-6" noValidate>
                  <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2">
                      <Label htmlFor="name">{t('Full Name')}</Label>
                      <Input
                        id="name"
                        type="text"
                        value={profileForm.data.name}
                        onChange={(e) => profileForm.setData('name', e.target.value)}
                        className={profileForm.errors.name ? 'border-destructive' : ''}
                      />
                      {profileForm.errors.name && (
                        <p className="text-xs font-medium text-destructive">
                          {profileForm.errors.name}
                        </p>
                      )}
                    </div>

                    <div className="space-y-2">
                      <div className="flex items-center justify-between gap-2">
                        <Label htmlFor="email">{t('E-mail')}</Label>
                        {profile.google_linked && (
                          <Badge variant="secondary" className="text-[11px]">
                            {t('Terhubung Google Workspace')}
                          </Badge>
                        )}
                      </div>
                      <Input
                        id="email"
                        type="email"
                        value={profileForm.data.email}
                        onChange={(e) => profileForm.setData('email', e.target.value)}
                        readOnly={Boolean(profile.google_linked)}
                        className={profileForm.errors.email ? 'border-destructive' : ''}
                      />
                      {profile.google_linked && (
                        <p className="text-xs text-muted-foreground">
                          {t('Email dikunci karena akun terhubung dengan Google Workspace.')}
                        </p>
                      )}
                      {profileForm.errors.email && (
                        <p className="text-xs font-medium text-destructive">
                          {profileForm.errors.email}
                        </p>
                      )}
                    </div>
                  </div>

                  <Separator />

                  <div className="space-y-4">
                    <div className="flex items-center gap-2 text-sm font-semibold text-muted-foreground">
                      <Building2 className="size-4" />
                      <span>{t('Organization & Role Details (Read-only)')}</span>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                      {profile.org_chain && profile.org_chain.length > 0 ? (
                        profile.org_chain.map((node) => (
                          <div key={node.id} className="space-y-1.5">
                            <Label className="text-muted-foreground">{node.level_name}</Label>
                            <Input value={`${node.code} — ${node.name}`} readOnly />
                          </div>
                        ))
                      ) : (
                        <>
                          <div className="space-y-1.5">
                            <Label className="text-muted-foreground">{orgLabels.level_1}</Label>
                            <Input value={profile.directorate_name} readOnly />
                          </div>
                          <div className="space-y-1.5">
                            <Label className="text-muted-foreground">{orgLabels.level_2}</Label>
                            <Input value={profile.department_name} readOnly />
                          </div>
                          <div className="space-y-1.5">
                            <Label className="text-muted-foreground">{orgLabels.level_3}</Label>
                            <Input value={profile.bureau_name} readOnly />
                          </div>
                        </>
                      )}
                      <div className="space-y-1.5">
                        <Label className="text-muted-foreground">{t('Job Position')}</Label>
                        <Input value={profile.position} readOnly />
                      </div>
                      <div className="space-y-1.5 sm:col-span-2">
                        <Label className="text-muted-foreground">{t('System Role')}</Label>
                        <div className="flex flex-wrap gap-2 pt-1">
                          {profile.role_name.split(',').map((role) => (
                            <Badge key={role.trim()} variant="default" className="px-3 py-1 text-xs">
                              {role.trim()}
                            </Badge>
                          ))}
                        </div>
                      </div>
                    </div>
                  </div>

                  <div className="flex justify-end pt-2">
                    <Button type="submit" disabled={profileForm.processing}>
                      {profileForm.processing && <Loader2 className="size-4 animate-spin" />}
                      <span>{t('Save Profile Changes')}</span>
                    </Button>
                  </div>
                </form>
              </CardContent>
            </Card>
          </TabsContent>

          {/* Security Tab */}
          <TabsContent value="security">
            <Card>
              <CardHeader>
                <div className="flex items-center gap-2">
                  <ShieldCheck className="size-5 text-brand-primary" />
                  <CardTitle>{t('Security & Password')}</CardTitle>
                </div>
                <CardDescription>
                  {t('Gunakan kata sandi minimal 8 karakter yang kuat dan unik.')}
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-5">
                {flash.force_password_change && (
                  <Alert variant="warning">
                    <AlertTriangle className="size-4" />
                    <AlertDescription>{flash.force_password_change}</AlertDescription>
                  </Alert>
                )}

                {flash.message_security && (
                  <Alert variant="success">
                    <CheckCircle2 className="size-4" />
                    <AlertDescription>{flash.message_security}</AlertDescription>
                  </Alert>
                )}

                <form onSubmit={submitPassword} className="space-y-4 max-w-md" noValidate>
                  {profile.has_local_password !== false ? (
                    <div className="space-y-2">
                      <Label htmlFor="current_password">{t('Current Password')}</Label>
                      <div className="relative">
                        <Input
                          id="current_password"
                          type={showCurrent ? 'text' : 'password'}
                          value={passwordForm.data.current_password}
                          onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                          placeholder="••••••••"
                          autoComplete="current-password"
                          className={
                            passwordForm.errors.current_password ? 'pr-10 border-destructive' : 'pr-10'
                          }
                        />
                        <button
                          type="button"
                          onClick={() => setShowCurrent((v) => !v)}
                          className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                          aria-label="Toggle current password"
                        >
                          {showCurrent ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                        </button>
                      </div>
                      {passwordForm.errors.current_password && (
                        <p className="text-xs font-medium text-destructive">
                          {passwordForm.errors.current_password}
                        </p>
                      )}
                    </div>
                  ) : (
                    <Alert>
                      <AlertDescription className="text-xs">
                        {t('Akun ini belum memiliki password lokal (SSO-only). Anda dapat membuat password lokal di bawah ini jika ingin mengaktifkan login hybrid.')}
                      </AlertDescription>
                    </Alert>
                  )}

                  <div className="space-y-2">
                    <Label htmlFor="new_password">{t('New Password')}</Label>
                    <div className="relative">
                      <Input
                        id="new_password"
                        type={showNew ? 'text' : 'password'}
                        value={passwordForm.data.new_password}
                        onChange={(e) => passwordForm.setData('new_password', e.target.value)}
                        placeholder="••••••••"
                        autoComplete="new-password"
                        className={
                          passwordForm.errors.new_password ? 'pr-10 border-destructive' : 'pr-10'
                        }
                      />
                      <button
                        type="button"
                        onClick={() => setShowNew((v) => !v)}
                        className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                        aria-label="Toggle new password"
                      >
                        {showNew ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                      </button>
                    </div>
                    {passwordForm.errors.new_password && (
                      <p className="text-xs font-medium text-destructive">
                        {passwordForm.errors.new_password}
                      </p>
                    )}
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="new_password_confirmation">{t('Confirm New Password')}</Label>
                    <Input
                      id="new_password_confirmation"
                      type={showNew ? 'text' : 'password'}
                      value={passwordForm.data.new_password_confirmation}
                      onChange={(e) =>
                        passwordForm.setData('new_password_confirmation', e.target.value)
                      }
                      placeholder="••••••••"
                      autoComplete="new-password"
                    />
                  </div>

                  <Button type="submit" className="w-full" disabled={passwordForm.processing}>
                    {passwordForm.processing && <Loader2 className="size-4 animate-spin" />}
                    <span>{t('Save Password')}</span>
                  </Button>
                </form>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>
    </AppLayout>
  );
}
