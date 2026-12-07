import type { PageProps as InertiaPageProps } from '@inertiajs/core';

export interface AuthUserFlags {
  is_admin: boolean;
  is_kepala_biro: boolean;
  is_kepala_departemen: boolean;
  is_direksi: boolean;
  is_verifikator: boolean;
  is_direktur_utama: boolean;
  is_direktur_finance: boolean;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  position: string | null;
  organization_name: string;
  must_change_password: boolean;
  roles: string[];
  permissions: string[];
  flags: AuthUserFlags;
}

export interface BrandLogos {
  sidebar: string;
  navbar: string;
  login: string;
  login_hero: string;
  avatar: string;
  favicon: string;
}

export interface BrandConfig {
  company_name: string;
  company_short_name: string;
  company_tagline: string;
  company_url: string;
  app_short_title: string;
  email_domain: string;
  theme_primary: string;
  theme_primary_rgb: string;
  theme_dark: string;
  theme_dark_rgb: string;
  theme_accent: string;
  theme_accent_rgb: string;
  logos: BrandLogos;
}

export interface OrgLevelConfig {
  id: number;
  depth: number;
  code: string;
  name: string;
  name_en: string | null;
  can_submit_rkap: boolean;
  requires_approval: boolean;
  is_summary_level: boolean;
}

export interface RkapConfig {
  org_labels: {
    level_1: string;
    level_2: string;
    level_3: string;
  };
  org_levels?: OrgLevelConfig[];
  role_labels: Record<string, string>;
  forex_coa_codes: string[];
}

export interface NavHeader {
  type: 'header';
  label: string;
}

export interface NavLinkItem {
  type: 'item';
  label: string;
  url: string | null;
  icon: string;
  slugs: string[];
  inertia: boolean;
  children: NavLinkItem[];
}

export type NavigationEntry = NavHeader | NavLinkItem;

export interface FlashMessages {
  success: string | null;
  error: string | null;
  warning: string | null;
  force_password_change: string | null;
  message_profile: string | null;
  message_security: string | null;
}

export interface AppPageProps extends InertiaPageProps {
  auth: {
    user: AuthUser | null;
  };
  brand: BrandConfig;
  rkapConfig?: RkapConfig;
  locale: 'id' | 'en' | string;
  i18nVersion: string;
  currentRoute: string | null;
  navigation: NavigationEntry[];
  flash: FlashMessages;
  errors: Record<string, string>;
}
