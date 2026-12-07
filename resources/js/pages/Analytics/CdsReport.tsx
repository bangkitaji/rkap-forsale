import { Fragment, useState } from 'react';
import { router } from '@inertiajs/react';
import {
  Calendar,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  GitFork,
  PieChart,
  TrendingUp,
  Wallet,
} from 'lucide-react';
import type { PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select } from '@/components/ui/select';

interface CdsDetailMapping {
  type: string;
  code: string;
  name: string;
  budget: number;
}

interface CdsReportRow {
  group: { id: number; code: string; name: string };
  budget: number;
  realization: number;
  projection: number;
  absorption_rate: number;
  outlook_rate: number;
  details: CdsDetailMapping[];
}

interface CdsReportProps {
  periods: PeriodItem[];
  selectedPeriodId: number | null;
  selectedMonth: number | null;
  reportData: CdsReportRow[];
  grandTotalBudget: number;
  grandTotalRealization: number;
  grandTotalProjection: number;
  grandAbsorption: number;
}

const MONTH_NAMES = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

export default function CdsReport({
  periods,
  selectedPeriodId,
  selectedMonth,
  reportData,
  grandTotalBudget,
  grandTotalRealization,
  grandTotalProjection,
  grandAbsorption,
}: CdsReportProps) {
  const { t } = useTrans();
  const [expanded, setExpanded] = useState<Record<number, boolean>>({});

  const applyFilter = (nextPeriodId: number | null, nextMonth: number | null) => {
    const query: Record<string, string | number> = {};
    if (nextPeriodId) query.period_id = nextPeriodId;
    if (nextMonth) query.month = nextMonth;
    router.get('/analytics/cds-report', query, { preserveScroll: true });
  };

  const toggleRow = (id: number) => {
    setExpanded((prev) => ({ ...prev, [id]: !prev[id] }));
  };

  return (
    <AppLayout
      title={t('Laporan CDS')}
      breadcrumb={[{ label: t('Analytics') }, { label: t('Laporan CDS') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Laporan CDS')}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Akumulasi Nilai Anggaran (Cash Flow), Realisasi, dan Proyeksi berdasarkan CDS Group')}
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-card px-3 py-1.5 shadow-xs">
            <div className="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
              <Calendar className="size-4 text-brand-primary" />
              <span>{t('Periode RKAP:')}</span>
            </div>
            <Select
              value={selectedPeriodId ? String(selectedPeriodId) : ''}
              onChange={(e) => applyFilter(Number(e.target.value) || null, selectedMonth)}
              className="border-0 bg-transparent shadow-none font-semibold text-brand-primary h-8 pl-1 pr-7"
            >
              {periods.map((p) => (
                <option key={p.id} value={String(p.id)}>
                  {p.title} ({p.year})
                </option>
              ))}
            </Select>

            <span className="text-xs font-semibold text-muted-foreground pl-2">
              {t('Bulan:')}
            </span>
            <Select
              value={selectedMonth ? String(selectedMonth) : ''}
              onChange={(e) =>
                applyFilter(selectedPeriodId, e.target.value ? Number(e.target.value) : null)
              }
              className="border-0 bg-transparent shadow-none font-semibold text-brand-primary h-8 pl-1 pr-7"
            >
              <option value="">{t('Semua Bulan (YTD)')}</option>
              {MONTH_NAMES.map((name, idx) => (
                <option key={name} value={String(idx + 1)}>
                  {name}
                </option>
              ))}
            </Select>
          </div>
        </div>

        {/* Summary Cards */}
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card className="border-l-4 border-l-brand-primary">
            <CardContent className="p-5">
              <div className="flex items-center justify-between mb-2">
                <span className="text-xs font-medium text-muted-foreground">
                  {t('Total RKAP (Cash Flow)')}
                </span>
                <Wallet className="size-4 text-brand-primary" />
              </div>
              <div className="text-xl font-bold tabular-nums text-brand-primary">
                {formatIdr(grandTotalBudget)}
              </div>
            </CardContent>
          </Card>

          <Card className="border-l-4 border-l-emerald-500">
            <CardContent className="p-5">
              <div className="flex items-center justify-between mb-2">
                <span className="text-xs font-medium text-muted-foreground">
                  {t('Total Realisasi')}
                </span>
                <CheckCircle2 className="size-4 text-emerald-500" />
              </div>
              <div className="text-xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                {formatIdr(grandTotalRealization)}
              </div>
            </CardContent>
          </Card>

          <Card className="border-l-4 border-l-sky-500">
            <CardContent className="p-5">
              <div className="flex items-center justify-between mb-2">
                <span className="text-xs font-medium text-muted-foreground">
                  {t('Total Proyeksi')}
                </span>
                <TrendingUp className="size-4 text-sky-500" />
              </div>
              <div className="text-xl font-bold tabular-nums text-sky-600 dark:text-sky-400">
                {formatIdr(grandTotalProjection)}
              </div>
            </CardContent>
          </Card>

          <Card className="border-l-4 border-l-amber-500">
            <CardContent className="p-5">
              <div className="flex items-center justify-between mb-2">
                <span className="text-xs font-medium text-muted-foreground">
                  {t('Tingkat Penyerapan')}
                </span>
                <PieChart className="size-4 text-amber-500" />
              </div>
              <div className="text-xl font-bold tabular-nums text-amber-600 dark:text-amber-400">
                {grandAbsorption}%
              </div>
            </CardContent>
          </Card>
        </div>

        {/* Main CDS Table */}
        <Card>
          <CardHeader className="border-b border-border">
            <CardTitle>{t('Rincian Akumulasi per CDS Group')}</CardTitle>
          </CardHeader>
          <div className="overflow-x-auto">
            <table className="w-full text-sm border-collapse">
              <thead>
                <tr className="border-b border-border bg-muted/60 text-xs uppercase text-muted-foreground">
                  <th className="px-4 py-3 text-left font-semibold">{t('CDS Group')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('RKAP (Cash Flow)')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('Realisasi')}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t('Proyeksi')}</th>
                  <th className="px-4 py-3 text-center font-semibold">{t('% Penyerapan')}</th>
                  <th className="px-4 py-3 text-center font-semibold">{t('% Outlook')}</th>
                  <th className="px-4 py-3 text-center font-semibold">{t('Detail Mappings')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {reportData.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="px-4 py-8 text-center text-muted-foreground">
                      {t('Belum ada data CDS Group.')}
                    </td>
                  </tr>
                ) : (
                  reportData.map((row) => {
                    const isOpen = Boolean(expanded[row.group.id]);
                    const absVariant =
                      row.absorption_rate >= 80
                        ? 'success'
                        : row.absorption_rate >= 50
                          ? 'warning'
                          : 'destructive';

                    return (
                      <Fragment key={row.group.id}>
                        <tr className="hover:bg-muted/35">
                          <td className="px-4 py-3">
                            <div className="flex items-center gap-2">
                              <Badge variant="default" className="font-mono">
                                {row.group.code}
                              </Badge>
                              <span className="font-semibold">{row.group.name}</span>
                            </div>
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums font-semibold whitespace-nowrap">
                            {formatIdr(row.budget)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums font-semibold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                            {formatIdr(row.realization)}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums font-semibold text-sky-600 dark:text-sky-400 whitespace-nowrap">
                            {formatIdr(row.projection)}
                          </td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant={absVariant}>{row.absorption_rate}%</Badge>
                          </td>
                          <td className="px-4 py-3 text-center">
                            <Badge variant="secondary">{row.outlook_rate}%</Badge>
                          </td>
                          <td className="px-4 py-3 text-center">
                            <Button
                              size="icon"
                              variant="outline"
                              className="h-7 w-7 rounded-full"
                              onClick={() => toggleRow(row.group.id)}
                              aria-label="Toggle detail mappings"
                            >
                              {isOpen ? (
                                <ChevronDown className="size-4" />
                              ) : (
                                <ChevronRight className="size-4" />
                              )}
                            </Button>
                          </td>
                        </tr>

                        {isOpen && (
                          <tr className="bg-muted/30">
                            <td colSpan={7} className="px-6 py-4">
                              <div className="space-y-2">
                                <div className="flex items-center gap-1.5 text-xs font-bold text-foreground">
                                  <GitFork className="size-3.5 text-brand-primary" />
                                  <span>{t('Termasuk Mappings ke CDS Group ini:')}</span>
                                </div>
                                {row.details.length === 0 ? (
                                  <p className="text-xs text-muted-foreground">
                                    {t('Belum ada COA Group atau Cash Flow Group yang di-mapping.')}
                                  </p>
                                ) : (
                                  <div className="rounded-lg border border-border bg-card overflow-hidden">
                                    <table className="w-full text-xs">
                                      <thead className="bg-muted/60 text-muted-foreground">
                                        <tr>
                                          <th className="px-3 py-2 text-left">{t('Tipe Group')}</th>
                                          <th className="px-3 py-2 text-left">{t('Kode')}</th>
                                          <th className="px-3 py-2 text-left">{t('Nama Group')}</th>
                                          <th className="px-3 py-2 text-right">{t('RKAP (Cash Flow)')}</th>
                                        </tr>
                                      </thead>
                                      <tbody className="divide-y divide-border">
                                        {row.details.map((d, idx) => (
                                          <tr key={`${d.type}-${d.code}-${idx}`}>
                                            <td className="px-3 py-2">{d.type}</td>
                                            <td className="px-3 py-2 font-mono">{d.code}</td>
                                            <td className="px-3 py-2">{d.name}</td>
                                            <td className="px-3 py-2 text-right font-mono tabular-nums font-medium">
                                              {formatIdr(d.budget)}
                                            </td>
                                          </tr>
                                        ))}
                                      </tbody>
                                    </table>
                                  </div>
                                )}
                              </div>
                            </td>
                          </tr>
                        )}
                      </Fragment>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </Card>
      </div>
    </AppLayout>
  );
}
