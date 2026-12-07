import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowRightLeft, Eye, Plus, Search, X } from 'lucide-react';
import type { PaginatedResult } from '@/types/rkap';
import { AppLayout } from '@/layouts/AppLayout';
import { PaginationBar } from '@/components/rkap/PaginationBar';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';

interface TransferRow {
  id: number;
  period_title: string;
  source_bureau_name: string;
  source_department_name: string;
  target_bureau_name: string;
  target_department_name: string;
  requester_name: string;
  total_amount: number;
  status_label: string;
  status_color: string;
  is_cross_department: boolean;
  can_review: boolean;
  can_cancel: boolean;
  notes: string | null;
  created_at: string | null;
}

interface BudgetTransferListProps {
  activeTab: 'incoming' | 'outgoing';
  filters: { search: string; status: string; period_id: number | null };
  periods: Array<{ id: number; year: number; title: string }>;
  canCreate: boolean;
  transfers: PaginatedResult<TransferRow>;
}

export default function BudgetTransferList({
  activeTab,
  filters,
  periods,
  canCreate,
  transfers,
}: BudgetTransferListProps) {
  const { t } = useTrans();
  const { lvl2, lvl3 } = useOrgLabels();
  const [search, setSearch] = useState(filters.search);

  const visitWith = (overrides: Record<string, unknown>) => {
    router.get(
      '/rkap/budget-transfers',
      {
        tab: activeTab,
        search,
        status: filters.status,
        period_id: filters.period_id ?? '',
        ...overrides,
      },
      { preserveState: true, preserveScroll: true },
    );
  };

  return (
    <AppLayout
      title={t('Transfer Budget')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Transfer Budget') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Transfer Budget RKAP')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Kelola pengajuan pemindahan anggaran antar :lvl3 dan antar :lvl2', {
                lvl3: lvl3.toLowerCase(),
                lvl2: lvl2.toLowerCase(),
              })}
            </p>
          </div>
          {canCreate && (
            <Button asChild>
              <Link href="/rkap/budget-transfers/create">
                <Plus className="size-4" />
                {t('Ajukan Transfer')}
              </Link>
            </Button>
          )}
        </div>

        <div className="flex flex-wrap items-center justify-between gap-4">
          <Tabs value={activeTab} onValueChange={(v) => visitWith({ tab: v, page: 1 })}>
            <TabsList>
              <TabsTrigger value="incoming">{t('Transfer Masuk')}</TabsTrigger>
              <TabsTrigger value="outgoing">{t('Transfer Keluar')}</TabsTrigger>
            </TabsList>
          </Tabs>

          <div className="flex flex-wrap items-center gap-2">
            <form
              onSubmit={(e) => {
                e.preventDefault();
                visitWith({ search, page: 1 });
              }}
              className="flex items-center gap-2"
            >
              <div className="relative">
                <Search className="size-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                <Input
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder={t('Cari :unit / catatan...', { unit: lvl3.toLowerCase() })}
                  className="h-9 pl-8 w-52"
                />
              </div>
              <Button type="submit" size="sm" variant="outline">
                {t('Cari')}
              </Button>
            </form>

            <select
              value={filters.period_id ?? ''}
              onChange={(e) => visitWith({ period_id: e.target.value, page: 1 })}
              className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
            >
              <option value="">{t('Semua Periode')}</option>
              {periods.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.title}
                </option>
              ))}
            </select>

            <select
              value={filters.status}
              onChange={(e) => visitWith({ status: e.target.value, page: 1 })}
              className="h-9 rounded-lg border border-border bg-card px-3 text-xs"
            >
              <option value="">{t('Semua Status')}</option>
              <option value="pending_all">{t('Semua Pending')}</option>
              <option value="approved">{t('Disetujui')}</option>
              <option value="rejected">{t('Ditolak')}</option>
              <option value="cancelled">{t('Dibatalkan')}</option>
            </select>
          </div>
        </div>

        <Card>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                    <th className="px-4 py-3 text-left font-semibold">{t('Periode / Pengusul')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t('Asal → Tujuan')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Nominal')}</th>
                    <th className="px-4 py-3 text-center font-semibold">{t('Status')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Aksi')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {transfers.data.map((tr) => (
                    <tr key={tr.id} className="hover:bg-muted/30">
                      <td className="px-4 py-3">
                        <div className="font-semibold">{tr.period_title}</div>
                        <div className="text-xs text-muted-foreground">
                          {tr.requester_name} • {tr.created_at}
                        </div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-1.5 font-medium">
                          <span>{tr.source_bureau_name}</span>
                          <ArrowRightLeft className="size-3.5 text-muted-foreground" />
                          <span>{tr.target_bureau_name}</span>
                        </div>
                        <div className="text-xs text-muted-foreground mt-0.5">
                          {tr.is_cross_department ? (
                            <Badge variant="outline">{t('Antar :unit', { unit: lvl2 })}</Badge>
                          ) : (
                            <Badge variant="secondary">{t('Intra :unit', { unit: lvl2 })}</Badge>
                          )}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-right font-mono font-semibold">
                        {formatIdr(tr.total_amount)}
                      </td>
                      <td className="px-4 py-3 text-center">
                        <StatusBadge label={tr.status_label} color={tr.status_color} />
                      </td>
                      <td className="px-4 py-3 text-right">
                        <div className="inline-flex items-center gap-1">
                          <Button asChild size="sm" variant={tr.can_review ? 'default' : 'outline'}>
                            <Link href={`/rkap/budget-transfers/${tr.id}/review`}>
                              <Eye className="size-3.5" />
                              {tr.can_review ? t('Review') : t('Detail')}
                            </Link>
                          </Button>
                          {tr.can_cancel && (
                            <Button
                              size="sm"
                              variant="ghost"
                              className="text-destructive"
                              onClick={() => {
                                if (window.confirm(t('Batalkan pengajuan transfer ini?'))) {
                                  router.post(`/rkap/budget-transfers/${tr.id}/cancel`);
                                }
                              }}
                            >
                              <X className="size-3.5" />
                            </Button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                  {transfers.data.length === 0 && (
                    <tr>
                      <td colSpan={5} className="px-4 py-12 text-center text-muted-foreground">
                        {t('Belum ada data transfer budget.')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
            <PaginationBar
              currentPage={transfers.current_page}
              lastPage={transfers.last_page}
              total={transfers.total}
              from={transfers.from}
              to={transfers.to}
              onPageChange={(page) => visitWith({ page })}
            />
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
