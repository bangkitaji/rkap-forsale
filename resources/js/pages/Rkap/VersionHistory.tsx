import { Link, router } from '@inertiajs/react';
import { ArrowLeft, GitCompare, History } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

interface VersionItem {
  id: number;
  version_number: number;
  change_type: string;
  change_reason: string | null;
  creator_name: string;
  total_budget: number;
  created_at: string | null;
  snapshot_data: Array<{
    program_code?: string;
    program_name?: string;
    budget_items?: Array<{
      account_code?: string;
      description?: string;
      quantity?: number;
      unit?: string;
      unit_price?: number;
    }>;
  }>;
}

interface VersionHistoryProps {
  submission: {
    id: number;
    period_title: string;
    bureau_name: string;
    department_name: string;
    current_version: number;
    status_label: string;
  };
  versions: VersionItem[];
  selectedVersionNumber: number;
  hasPreviousVersion: boolean;
  showDiff: boolean;
  diff: Array<{
    status: 'added' | 'removed' | 'modified' | 'unchanged';
    item: { program_name?: string; budget_items?: Array<Record<string, unknown>> };
    old_total?: number;
    new_total?: number;
    budget_items_diff?: Array<{
      status: 'added' | 'removed' | 'modified' | 'unchanged';
      item: Record<string, unknown>;
      old?: Record<string, unknown>;
    }>;
  }>;
}

export default function VersionHistory({
  submission,
  versions,
  selectedVersionNumber,
  hasPreviousVersion,
  showDiff,
  diff,
}: VersionHistoryProps) {
  const { t } = useTrans();

  const selectedVersion = versions.find((v) => v.version_number === selectedVersionNumber) ?? versions[0];

  const selectVersion = (ver: number, withDiff = false) => {
    router.get(
      `/rkap/submissions/${submission.id}/versions`,
      { version: ver, diff: withDiff ? 1 : 0 },
      { preserveState: true, preserveScroll: true },
    );
  };

  return (
    <AppLayout
      title={t('Riwayat Versi RKAP')}
      breadcrumb={[
        { label: t('Pengajuan'), href: '/rkap/submissions' },
        { label: t('Riwayat Versi') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight">
              {t('Riwayat Versi')} — {submission.bureau_name}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {submission.period_title} • {submission.department_name} • {submission.status_label} (v
              {submission.current_version})
            </p>
          </div>
          <Button asChild variant="outline" size="sm">
            <Link href="/rkap/submissions">
              <ArrowLeft className="size-4" />
              {t('Kembali')}
            </Link>
          </Button>
        </div>

        <div className="grid gap-6 lg:grid-cols-12">
          <Card className="lg:col-span-4">
            <CardHeader>
              <CardTitle className="text-base flex items-center gap-2">
                <History className="size-4 text-brand-primary" />
                {t('Daftar Versi')}
              </CardTitle>
            </CardHeader>
            <CardContent className="p-0 divide-y divide-border">
              {versions.map((v) => (
                <button
                  key={v.id}
                  type="button"
                  onClick={() => selectVersion(v.version_number, false)}
                  className={`w-full text-left px-5 py-3.5 transition-colors cursor-pointer ${
                    v.version_number === selectedVersionNumber
                      ? 'bg-brand-primary/10 border-l-4 border-l-brand-primary'
                      : 'hover:bg-muted/40'
                  }`}
                >
                  <div className="flex items-center justify-between">
                    <span className="font-bold text-sm">Versi {v.version_number}</span>
                    <Badge variant="outline">{v.change_type}</Badge>
                  </div>
                  <div className="text-xs text-muted-foreground mt-1">
                    {v.creator_name} • {v.created_at}
                  </div>
                  <div className="text-xs font-mono font-semibold mt-1">{formatIdr(v.total_budget)}</div>
                  {v.change_reason && (
                    <div className="text-xs text-amber-600 dark:text-amber-400 mt-1">{v.change_reason}</div>
                  )}
                </button>
              ))}
              {versions.length === 0 && (
                <div className="p-6 text-center text-sm text-muted-foreground">
                  {t('Belum ada snapshot versi tersimpan.')}
                </div>
              )}
            </CardContent>
          </Card>

          <Card className="lg:col-span-8">
            <CardHeader className="flex flex-row items-center justify-between">
              <div>
                <CardTitle className="text-base">
                  {showDiff
                    ? `${t('Perbandingan Versi')} v${selectedVersionNumber - 1} → v${selectedVersionNumber}`
                    : `${t('Snapshot Versi')} v${selectedVersionNumber}`}
                </CardTitle>
                <CardDescription>{selectedVersion?.created_at ?? '-'}</CardDescription>
              </div>
              {hasPreviousVersion && (
                <Button
                  size="sm"
                  variant={showDiff ? 'default' : 'outline'}
                  onClick={() => selectVersion(selectedVersionNumber, !showDiff)}
                >
                  <GitCompare className="size-4" />
                  {showDiff ? t('Lihat Snapshot') : t('Bandingkan dgn Sebelumnya')}
                </Button>
              )}
            </CardHeader>
            <CardContent className="space-y-4">
              {showDiff ? (
                diff.map((d, idx) => (
                  <div key={idx} className="rounded-xl border border-border p-4 space-y-2">
                    <div className="flex items-center justify-between">
                      <div className="font-semibold text-sm">{d.item.program_name}</div>
                      <Badge
                        variant={
                          d.status === 'added'
                            ? 'success'
                            : d.status === 'removed'
                              ? 'destructive'
                              : d.status === 'modified'
                                ? 'warning'
                                : 'secondary'
                        }
                      >
                        {d.status}
                      </Badge>
                    </div>
                    {d.status === 'modified' && d.old_total !== undefined && d.new_total !== undefined && (
                      <div className="text-xs font-mono text-muted-foreground">
                        {formatIdr(d.old_total)} → <strong className="text-foreground">{formatIdr(d.new_total)}</strong>
                      </div>
                    )}
                    {d.budget_items_diff && d.budget_items_diff.length > 0 && (
                      <div className="space-y-1 pt-2 border-t border-border text-xs">
                        {d.budget_items_diff.map((bi, j) => (
                          <div key={j} className="flex items-center justify-between">
                            <span>
                              [{String(bi.item.account_code ?? '')}] {String(bi.item.description ?? '')}
                            </span>
                            <Badge variant="outline">{bi.status}</Badge>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                ))
              ) : (
                (selectedVersion?.snapshot_data ?? []).map((wp, idx) => (
                  <div key={idx} className="rounded-xl border border-border overflow-hidden">
                    <div className="bg-muted/40 px-4 py-2.5 text-sm font-semibold">
                      {wp.program_code ? `${wp.program_code} — ` : ''}
                      {wp.program_name}
                    </div>
                    <table className="w-full text-xs">
                      <tbody className="divide-y divide-border">
                        {(wp.budget_items ?? []).map((bi, j) => {
                          const total = Number(bi.quantity ?? 0) * Number(bi.unit_price ?? 0);
                          return (
                            <tr key={j}>
                              <td className="px-4 py-2 font-mono">{bi.account_code}</td>
                              <td className="px-4 py-2">{bi.description}</td>
                              <td className="px-4 py-2 text-right">
                                {bi.quantity} {bi.unit}
                              </td>
                              <td className="px-4 py-2 text-right font-mono font-semibold">
                                {formatIdr(total)}
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                ))
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </AppLayout>
  );
}
