import { useEffect, useState, type ReactNode } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
  ChevronDown,
  ChevronRight,
  Globe,
  Lock,
  LogOut,
  Menu,
  Moon,
  PanelLeftClose,
  PanelLeftOpen,
  Sun,
  User,
  X,
} from 'lucide-react';
import { toast } from 'sonner';
import type { AppPageProps, NavigationEntry, NavLinkItem } from '@/types/inertia';
import { cn } from '@/lib/cn';
import { useTrans } from '@/lib/i18n';
import { useTheme } from '@/hooks/use-theme';
import { NavIcon } from '@/components/rkap/NavIcon';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';

interface AppLayoutProps {
  title?: string;
  breadcrumb?: { label: string; href?: string }[];
  children: ReactNode;
}

function itemMatchesRoute(item: NavLinkItem, currentRoute: string | null): boolean {
  if (!currentRoute) return false;
  if (item.slugs.includes(currentRoute)) return true;
  return item.children.some((c) => itemMatchesRoute(c, currentRoute));
}

function getInitials(name: string): string {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join('');
}

function SidebarItem({
  item,
  currentRoute,
  collapsed,
  depth = 0,
  onNavigate,
}: {
  item: NavLinkItem;
  currentRoute: string | null;
  collapsed: boolean;
  depth?: number;
  onNavigate?: () => void;
}) {
  const { t } = useTrans();
  const isActive = itemMatchesRoute(item, currentRoute);
  const hasChildren = item.children.length > 0;
  const [open, setOpen] = useState(isActive);

  useEffect(() => {
    if (isActive) setOpen(true);
  }, [isActive]);

  const label = t(item.label);

  if (hasChildren) {
    return (
      <div>
        <button
          type="button"
          onClick={() => setOpen((v) => !v)}
          className={cn(
            'group flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors cursor-pointer',
            depth > 0 && 'pl-8 text-[13px]',
            isActive
              ? 'bg-white/12 text-white'
              : 'text-white/75 hover:bg-white/8 hover:text-white',
          )}
        >
          <NavIcon name={item.icon} className="size-4 shrink-0 opacity-85" />
          {!collapsed && (
            <>
              <span className="flex-1 truncate text-left">{label}</span>
              {open ? (
                <ChevronDown className="size-3.5 shrink-0 opacity-70" />
              ) : (
                <ChevronRight className="size-3.5 shrink-0 opacity-70" />
              )}
            </>
          )}
        </button>

        {!collapsed && open && (
          <div className="mt-1 space-y-0.5 border-l border-white/15 ml-5 pl-2">
            {item.children.map((child) => (
              <SidebarItem
                key={`${child.label}-${child.url ?? 'group'}`}
                item={child}
                currentRoute={currentRoute}
                collapsed={false}
                depth={depth + 1}
                onNavigate={onNavigate}
              />
            ))}
          </div>
        )}
      </div>
    );
  }

  const baseClass = cn(
    'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-all',
    depth > 0 && 'py-1.5 text-[13px]',
    isActive
      ? 'bg-brand-primary text-white shadow-sm'
      : 'text-white/75 hover:bg-white/8 hover:text-white',
  );

  const inner = (
    <>
      <NavIcon name={item.icon} className="size-4 shrink-0" />
      {!collapsed && <span className="truncate">{label}</span>}
    </>
  );

  const linkEl = item.inertia ? (
    <Link
      href={item.url ?? '/'}
      prefetch="hover"
      onClick={onNavigate}
      className={baseClass}
    >
      {inner}
    </Link>
  ) : (
    <a href={item.url ?? '/'} onClick={onNavigate} className={baseClass}>
      {inner}
    </a>
  );

  if (collapsed) {
    return (
      <Tooltip>
        <TooltipTrigger asChild>{linkEl}</TooltipTrigger>
        <TooltipContent side="right">{label}</TooltipContent>
      </Tooltip>
    );
  }

  return linkEl;
}

export function AppLayout({ title, breadcrumb, children }: AppLayoutProps) {
  const { auth, brand, locale, currentRoute, navigation, flash } =
    usePage<AppPageProps>().props;
  const { t } = useTrans();
  const { theme, toggleTheme } = useTheme();
  const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);

  useEffect(() => {
    if (flash.success) toast.success(flash.success);
    if (flash.error) toast.error(flash.error);
    if (flash.warning) toast.warning(flash.warning);
  }, [flash.success, flash.error, flash.warning]);

  const handleLogout = () => {
    router.post('/logout');
  };

  const renderSidebarContent = (isMobile = false) => {
    const collapsed = isMobile ? false : sidebarCollapsed;
    return (
      <div className="flex h-full flex-col">
        {/* Brand Header */}
        <div className="flex h-16 shrink-0 items-center justify-between border-b border-white/10 px-4">
          <a href="/" className="flex items-center gap-2.5 min-w-0">
            <img
              src={brand.logos.sidebar}
              alt={brand.company_name}
              className={cn(
                'h-8 w-auto object-contain transition-all',
                collapsed && 'max-w-8',
              )}
            />
            {!collapsed && (
              <span className="truncate text-sm font-bold tracking-tight text-white">
                {brand.app_short_title}
              </span>
            )}
          </a>
          {isMobile && (
            <button
              type="button"
              onClick={() => setMobileOpen(false)}
              className="rounded-lg p-1.5 text-white/75 hover:bg-white/10 hover:text-white"
              aria-label="Close menu"
            >
              <X className="size-5" />
            </button>
          )}
        </div>

        {/* Navigation Items */}
        <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4">
          {navigation.map((entry: NavigationEntry, idx) => {
            if (entry.type === 'header') {
              if (collapsed) {
                return <div key={`hdr-${idx}`} className="my-2 border-t border-white/10" />;
              }
              return (
                <div
                  key={`hdr-${idx}`}
                  className="px-3 pt-4 pb-1 text-[11px] font-semibold tracking-wider text-white/45 uppercase"
                >
                  {t(entry.label)}
                </div>
              );
            }
            return (
              <SidebarItem
                key={`nav-${idx}-${entry.label}`}
                item={entry}
                currentRoute={currentRoute}
                collapsed={collapsed}
                onNavigate={isMobile ? () => setMobileOpen(false) : undefined}
              />
            );
          })}
        </nav>

        {/* Sidebar Footer */}
        {!collapsed && (
          <div className="shrink-0 border-t border-white/10 px-4 py-3 text-[11px] text-white/50">
            <div className="truncate font-medium text-white/75">{brand.company_name}</div>
            <div className="truncate">{brand.company_tagline}</div>
          </div>
        )}
      </div>
    );
  };

  return (
    <div className="min-h-screen bg-background text-foreground flex">
      {title && <Head title={title} />}

      {/* Desktop Sidebar */}
      <aside
        style={{ backgroundColor: 'var(--brand-dark)' }}
        className={cn(
          'hidden lg:flex lg:flex-col lg:fixed lg:inset-y-0 lg:z-30 transition-all duration-200 border-r border-white/10',
          sidebarCollapsed ? 'lg:w-[70px]' : 'lg:w-64',
        )}
      >
        {renderSidebarContent(false)}
      </aside>

      {/* Mobile Sidebar Overlay */}
      {mobileOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <div
            className="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"
            onClick={() => setMobileOpen(false)}
          />
          <aside
            style={{ backgroundColor: 'var(--brand-dark)' }}
            className="relative z-10 flex w-72 max-w-[85vw] flex-col shadow-2xl"
          >
            {renderSidebarContent(true)}
          </aside>
        </div>
      )}

      {/* Main Column */}
      <div
        className={cn(
          'flex min-h-screen flex-1 flex-col transition-all duration-200',
          sidebarCollapsed ? 'lg:pl-[70px]' : 'lg:pl-64',
        )}
      >
        {/* Top Navbar */}
        <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-border bg-card/85 px-4 backdrop-blur-md sm:px-6">
          <div className="flex items-center gap-3 min-w-0">
            <Button
              variant="ghost"
              size="icon"
              className="lg:hidden"
              onClick={() => setMobileOpen(true)}
              aria-label="Open menu"
            >
              <Menu className="size-5" />
            </Button>
            <Button
              variant="ghost"
              size="icon"
              className="hidden lg:inline-flex text-muted-foreground"
              onClick={() => setSidebarCollapsed((v) => !v)}
              aria-label="Toggle sidebar"
            >
              {sidebarCollapsed ? (
                <PanelLeftOpen className="size-4" />
              ) : (
                <PanelLeftClose className="size-4" />
              )}
            </Button>

            {breadcrumb && breadcrumb.length > 0 ? (
              <nav className="flex items-center gap-1.5 text-sm truncate">
                {breadcrumb.map((crumb, idx) => (
                  <span key={`${crumb.label}-${idx}`} className="flex items-center gap-1.5 truncate">
                    {idx > 0 && <span className="text-muted-foreground/50">/</span>}
                    {crumb.href ? (
                      <a
                        href={crumb.href}
                        className="text-muted-foreground hover:text-foreground transition-colors truncate"
                      >
                        {crumb.label}
                      </a>
                    ) : (
                      <span className="font-semibold text-foreground truncate">{crumb.label}</span>
                    )}
                  </span>
                ))}
              </nav>
            ) : (
              title && <h1 className="text-sm font-semibold text-foreground truncate">{title}</h1>
            )}
          </div>

          <div className="flex items-center gap-1.5 sm:gap-2">
            {/* Language Switcher */}
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="sm" className="gap-1.5 text-muted-foreground">
                  <Globe className="size-4" />
                  <span className="uppercase text-xs font-semibold">{locale}</span>
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="min-w-36">
                <DropdownMenuLabel>{t('Bahasa')}</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                  <a href="/lang/id" className="flex items-center justify-between w-full">
                    <span>Bahasa Indonesia</span>
                    {locale === 'id' && <span className="text-brand-primary font-bold">•</span>}
                  </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                  <a href="/lang/en" className="flex items-center justify-between w-full">
                    <span>English</span>
                    {locale === 'en' && <span className="text-brand-primary font-bold">•</span>}
                  </a>
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>

            {/* Theme Toggle */}
            <Button
              variant="ghost"
              size="icon"
              onClick={toggleTheme}
              className="text-muted-foreground"
              aria-label="Toggle color theme"
            >
              {theme === 'dark' ? <Sun className="size-4" /> : <Moon className="size-4" />}
            </Button>

            {/* User Profile Menu */}
            {auth.user && (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <button
                    type="button"
                    className="flex items-center gap-2.5 rounded-full py-1 pl-1 pr-2.5 hover:bg-accent transition-colors cursor-pointer"
                  >
                    <Avatar className="h-8 w-8">
                      <AvatarImage src={brand.logos.avatar} alt={auth.user.name} />
                      <AvatarFallback>{getInitials(auth.user.name)}</AvatarFallback>
                    </Avatar>
                    <div className="hidden sm:block text-left leading-tight">
                      <div className="text-xs font-semibold text-foreground max-w-36 truncate">
                        {auth.user.name}
                      </div>
                      <div className="text-[11px] text-muted-foreground max-w-36 truncate">
                        {auth.user.organization_name}
                      </div>
                    </div>
                  </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-60">
                  <DropdownMenuLabel className="font-normal">
                    <div className="flex flex-col space-y-0.5">
                      <p className="text-sm font-semibold text-foreground">{auth.user.name}</p>
                      <p className="text-xs text-muted-foreground truncate">{auth.user.email}</p>
                    </div>
                  </DropdownMenuLabel>
                  <DropdownMenuSeparator />
                  <DropdownMenuItem asChild>
                    <Link href="/my-profile" prefetch="hover">
                      <User className="size-4" />
                      <span>{t('My Profile')}</span>
                    </Link>
                  </DropdownMenuItem>
                  <DropdownMenuItem asChild>
                    <Link href="/my-profile/security" prefetch="hover">
                      <Lock className="size-4" />
                      <span>{t('Security & Password')}</span>
                    </Link>
                  </DropdownMenuItem>
                  <DropdownMenuSeparator />
                  <DropdownMenuItem
                    onClick={handleLogout}
                    className="text-destructive focus:text-destructive"
                  >
                    <LogOut className="size-4" />
                    <span>{t('Logout')}</span>
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            )}
          </div>
        </header>

        {/* Main Content */}
        <main className="flex-1 p-4 sm:p-6 lg:p-8 max-w-[1600px] w-full mx-auto">
          {children}
        </main>
      </div>
    </div>
  );
}
