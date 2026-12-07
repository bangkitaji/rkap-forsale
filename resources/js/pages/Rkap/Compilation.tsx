import { Link, router } from '@inertiajs/react';
import { Building2, Download, Eye, Layers } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { StatusBadge } from '@/components/rkap/StatusBadge';
import { formatCompactIdr, formatIdr } from '@/lib/currency';
import { useOrgLabels } from '@/hooks/use-org-labels';
import { useTrans } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface CompilationProps {
  filterPeriod: number | null;
  periods: Array<{ id: number; year: number; title: string; status: string }>;
  grouped: Array<{
    directorate_name: string;
    total_budget: number;
    departments: Array<{
      department_name: string;
      total_budget: number;
      submissions: Array<{
        id: number;
        bureau_code: string;
        bureau_name: string;
        status: string;
        status_label: string;
        status_color: string;
        total_budget: number;
      }>;
    }>;
  }>;
  grandTotal: number;
  bureauCount: number;
  deptCount: number;
  dirCount: number;
  prevDataMap: {
    submissions: Record<number, { period_title: string; budget: number; realization: number; projection: number }>;
    departments: Record<string, { period_title: string; budget: number; realization: number; projection: number }>;
    directorates: Record<string, { period_title: string; budget: number; realization: number; projection: number }>;
    grand_total: { period_title: string | null; budget: number; realization: number; projection: number };
  };
}

export default function Compilation({
  filterPeriod,
  periods,
  grouped,
  grandTotal,
  bureauCount,
  deptCount,
  dirCount,
  prevDataMap,
}: CompilationProps) {
  const { t } = useTrans();
  const { lvl1, lvl2, lvl3 } = useOrgLabels();

  return (
    <AppLayout
      title={t('Kompilasi RKAP')}
      breadcrumb={[{ label: t('RKAP') }, { label: t('Kompilasi') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">{t('Kompilasi Pengajuan RKAP')}</h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Rekapitulasi pengajuan anggaran per :lvl1, :lvl2, dan :lvl3', { lvl1, lvl2, lvl3 })}
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <select
              value={filterPeriod ?? ''}
              onChange={(e) =>
                router.get('/rkap/compilation', { filterPeriod: e.target.value }, { preserveState: true })
              }
              className="h-9 rounded-lg border border-border bg-card px-3 text-xs font-medium"
            >
              {periods.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.title} ({p.year})
                </option>
              ))}
            </select>
            <Button asChild size="sm" variant="outline">
              <a href={`/rkap/compilation/export?filterPeriod=${filterPeriod ?? ''}`}>
                <Download className="size-4" />
                {t('Ekspor Excel')}
              </a>
            </Button>
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Total Anggaran Kompilasi')}</div>
              <div className="mt-1 text-xl font-bold font-mono text-brand-primary">
                {formatIdr(grandTotal)}
              </div>
              {prevDataMap.grand_total.period_title && (
                <div className="text-[11px] text-muted-foreground mt-1">
                  {prevDataMap.grand_total.period_title}: {formatCompactIdr(prevDataMap.grand_total.budget)}
                </div>
              )}
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{lvl1}</div>
              <div className="mt-1 text-2xl font-bold">{dirCount}</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{lvl2}</div>
              <div className="mt-1 text-2xl font-bold">{deptCount}</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4">
              <div className="text-xs text-muted-foreground">{t('Total :unit Mengajukan', { unit: lvl3 })}</div>
              <div className="mt-1 text-2xl font-bold">{bureauCount}</div>
            </CardContent>
          </Card>
        </div>

        {grouped.length === 0 ? (
          <Card>
            <CardContent className="py-12 text-center text-muted-foreground text-sm">
              {t('Tidak ada data kompilasi untuk periode yang dipilih.')}
            </CardContent>
          </Card>
        ) : (
          grouped.map((dir) => (
            <Card key={dir.directorate_name}>
              <CardHeader className="bg-muted/40 border-b border-border py-3.5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <CardTitle className="text-base flex items-center gap-2">
                    <Building2 className="size-4 text-brand-primary" />
                    {dir.directorate_name}
                  </CardTitle>
                  <div className="text-sm font-mono font-bold text-brand-primary">
                    {formatIdr(dir.total_budget)}
                  </div>
                </div>
              </CardHeader>
              <CardContent className="p-0 divide-y divide-border">
                {dir.departments.map((dept) => (
                  <div key={dept.department_name}>
                    <div className="flex items-center justify-between bg-muted/20 px-5 py-2.5 text-xs font-semibold">
                      <span className="flex items-center gap-2">
                        <Layers className="size-3.5 text-muted-foreground" />
                        {dept.department_name}
                      </span>
                      <span className="font-mono">{formatIdr(dept.total_budget)}</span>
                    </div>
                    <table className="w-full text-sm">
                      <tbody className="divide-y divide-border">
                        {dept.submissions.map((sub) => {
                          const prev = prevDataMap.submissions[sub.id];
                          return (
                            <tr key={sub.id} className="hover:bg-muted/30">
                              <td className="px-6 py-2.5">
                                <span className="font-mono text-xs text-muted-foreground mr-2">
                                  {sub.bureau_code}
                                </span>
                                <span className="font-medium">{sub.bureau_name}</span>
                              </td>
                              <td className="px-4 py-2.5 text-center">
                                <StatusBadge label={sub.status_label} color={sub.status_color} />
                              </td>
                              <td className="px-4 py-2.5 text-right font-mono tabular-nums">
                                <div>{formatIdr(sub.total_budget)}</div>
                                {prev && (
                                  <div className="text-[11px] text-muted-foreground">
                                    {prev.period_title}: {formatCompactIdr(prev.budget)}
                                  </div>
                                )}
                              </td>
                              <td className="px-4 py-2.5 text-right w-20">
                                <Button asChild size="sm" variant="ghost">
                                  <Link href={`/rkap/submissions/${sub.id}/approval-review`}>
                                    <Eye className="size-3.5" />
                                  </Link>
                                </Button>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                ))}
              </CardContent>
            </Card>
          ))
        )}
      </div>
    </AppLayout>
  );
}
