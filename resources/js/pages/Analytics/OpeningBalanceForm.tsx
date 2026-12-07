import { Fragment, useEffect, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Loader2, Save } from 'lucide-react';
import type { PeriodItem } from '@/types/analytics';
import { AppLayout } from '@/layouts/AppLayout';
import { PeriodSelector } from '@/components/rkap/PeriodSelector';
import { useTrans } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

interface OpeningCoa {
  id: number;
  code: string;
  title: string;
}

interface OpeningCoaGroup {
  id: number;
  code: string;
  name: string;
  coas: OpeningCoa[];
}

interface OpeningReportGroup {
  id: number;
  code: string;
  name: string;
  coa_groups: OpeningCoaGroup[];
}

interface OpeningBalanceFormProps {
  periodId: number | null;
  availablePeriods: PeriodItem[];
  bsReportGroups: OpeningReportGroup[];
  openingBalances: Record<number, number>;
}

export default function OpeningBalanceForm({
  periodId,
  availablePeriods,
  bsReportGroups,
  openingBalances,
}: OpeningBalanceFormProps) {
  const { t } = useTrans();

  const { data, setData, put, processing, errors } = useForm<{
    periodId: number | string;
    openingBalances: Record<number, string | number>;
  }>({
    periodId: periodId ?? '',
    openingBalances: { ...openingBalances },
  });

  useEffect(() => {
    setData({
      periodId: periodId ?? '',
      openingBalances: { ...openingBalances },
    });
  }, [periodId, openingBalances, setData]);

  const activePeriod = availablePeriods.find((p) => p.id === periodId) ?? null;

  const handlePeriodChange = (nextId: number) => {
    router.get(
      '/analytics/opening-balance-form',
      { period_id: nextId },
      { preserveScroll: true },
    );
  };

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    put('/analytics/opening-balance-form', {
      preserveScroll: true,
    });
  };

  return (
    <AppLayout
      title={t('Form Input Saldo Awal Neraca')}
      breadcrumb={[{ label: t('Analytics') }, { label: t('Input Saldo Awal') }]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-foreground">
              {t('Form Input Saldo Awal Neraca')}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {t('Tetapkan saldo awal per akun COA Neraca untuk periode RKAP terpilih.')}
            </p>
          </div>
        </div>

        <Card>
          <CardContent className="p-6 space-y-5">
            <form onSubmit={handleSubmit} className="space-y-5">
              <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="space-y-1">
                  <PeriodSelector
                    periods={availablePeriods}
                    activePeriod={activePeriod}
                    label={t('Tahun / Periode RKAP')}
                    onChange={handlePeriodChange}
                  />
                  {errors.periodId && (
                    <p className="text-xs font-medium text-destructive">{errors.periodId}</p>
                  )}
                </div>

                <Button type="submit" disabled={processing || !data.periodId}>
                  {processing ? (
                    <>
                      <Loader2 className="size-4 animate-spin" />
                      <span>{t('Menyimpan...')}</span>
                    </>
                  ) : (
                    <>
                      <Save className="size-4" />
                      <span>{t('Simpan Saldo Awal')}</span>
                    </>
                  )}
                </Button>
              </div>

              <div className="overflow-x-auto rounded-lg border border-border">
                <table className="w-full text-sm border-collapse">
                  <thead>
                    <tr className="border-b border-border bg-muted/60 text-xs uppercase text-muted-foreground">
                      <th className="px-4 py-2.5 text-left font-semibold">{t('Report Group')}</th>
                      <th className="px-4 py-2.5 text-left font-semibold">{t('COA Group')}</th>
                      <th className="px-4 py-2.5 text-left font-semibold">{t('Kode COA')}</th>
                      <th className="px-4 py-2.5 text-left font-semibold">{t('Nama Akun')}</th>
                      <th className="px-4 py-2.5 text-right font-semibold w-64">
                        {t('Saldo Awal (Rp)')}
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {bsReportGroups.map((rg) => (
                      <Fragment key={rg.id}>
                        <tr className="bg-muted/60 font-bold">
                          <td colSpan={5} className="px-4 py-2">
                            {t(rg.name)} ({rg.code})
                          </td>
                        </tr>
                        {rg.coa_groups.map((cg) => (
                          <Fragment key={cg.id}>
                            <tr className="bg-muted/30 font-semibold">
                              <td />
                              <td colSpan={4} className="px-4 py-2">
                                {t(cg.name)} ({cg.code})
                              </td>
                            </tr>
                            {cg.coas.map((coa) => (
                              <tr key={coa.id} className="hover:bg-muted/20">
                                <td />
                                <td />
                                <td className="px-4 py-2 font-mono text-xs">{coa.code}</td>
                                <td className="px-4 py-2">{coa.title}</td>
                                <td className="px-4 py-1.5">
                                  <Input
                                    type="number"
                                    step="0.01"
                                    value={data.openingBalances[coa.id] ?? ''}
                                    onChange={(e) =>
                                      setData('openingBalances', {
                                        ...data.openingBalances,
                                        [coa.id]: e.target.value,
                                      })
                                    }
                                    className="h-8 text-right font-mono tabular-nums"
                                    placeholder="0"
                                  />
                                </td>
                              </tr>
                            ))}
                          </Fragment>
                        ))}
                      </Fragment>
                    ))}
                  </tbody>
                </table>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
