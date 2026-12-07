import { Link } from '@inertiajs/react';
import { ArrowLeft, History } from 'lucide-react';
import { AppLayout } from '@/layouts/AppLayout';
import { formatIdr } from '@/lib/currency';
import { useTrans } from '@/lib/i18n';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

interface ProjectionHistoryProps {
  historyItemName: string;
  bureauName: string;
  historyLogs: Array<{
    id: number;
    created_at: string | null;
    user_name: string;
    source: string;
    input_mode: string;
    old_total: number;
    new_total: number;
    notes: string | null;
  }>;
}

export default function ProjectionHistory({
  historyItemName,
  bureauName,
  historyLogs,
}: ProjectionHistoryProps) {
  const { t } = useTrans();

  return (
    <AppLayout
      title={t('Riwayat Perubahan Proyeksi')}
      breadcrumb={[
        { label: t('Proyeksi'), href: '/rkap/projections' },
        { label: t('Riwayat') },
      ]}
    >
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight flex items-center gap-2">
              <History className="size-5 text-brand-primary" />
              {t('Riwayat Audit Proyeksi')}
            </h1>
            <p className="text-sm text-muted-foreground mt-0.5">
              {historyItemName} • {bureauName}
            </p>
          </div>
          <Button asChild variant="outline" size="sm">
            <Link href="/rkap/projections">
              <ArrowLeft className="size-4" />
              {t('Kembali')}
            </Link>
          </Button>
        </div>

        <Card>
          <CardContent className="p-0">
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                    <th className="px-4 py-3 text-left font-semibold">{t('Waktu')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t('Pengguna')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t('Sumber / Mode')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Sebelum')}</th>
                    <th className="px-4 py-3 text-right font-semibold">{t('Sesudah')}</th>
                    <th className="px-4 py-3 text-left font-semibold">{t('Catatan')}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {historyLogs.map((log) => (
                    <tr key={log.id} className="hover:bg-muted/30">
                      <td className="px-4 py-3 text-xs text-muted-foreground">{log.created_at}</td>
                      <td className="px-4 py-3 font-medium">{log.user_name}</td>
                      <td className="px-4 py-3">
                        <Badge variant="outline">{log.source}</Badge>
                        <span className="ml-2 text-xs text-muted-foreground">{log.input_mode}</span>
                      </td>
                      <td className="px-4 py-3 text-right font-mono">{formatIdr(log.old_total)}</td>
                      <td className="px-4 py-3 text-right font-mono font-semibold text-brand-primary">
                        {formatIdr(log.new_total)}
                      </td>
                      <td className="px-4 py-3 text-xs text-muted-foreground">{log.notes || '-'}</td>
                    </tr>
                  ))}
                  {historyLogs.length === 0 && (
                    <tr>
                      <td colSpan={6} className="px-4 py-12 text-center text-muted-foreground">
                        {t('Belum ada riwayat perubahan proyeksi.')}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
