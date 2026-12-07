import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';

interface PaginationBarProps {
  currentPage: number;
  lastPage: number;
  total: number;
  from: number | null;
  to: number | null;
  onPageChange: (page: number) => void;
}

export function PaginationBar({
  currentPage,
  lastPage,
  total,
  from,
  to,
  onPageChange,
}: PaginationBarProps) {
  const { t } = useTrans();

  if (lastPage <= 1 && total === 0) {
    return null;
  }

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-3 text-xs text-muted-foreground">
      <div>
        {from && to
          ? `${t('Menampilkan')} ${from}–${to} ${t('dari')} ${total} ${t('data')}`
          : `${total} ${t('data')}`}
      </div>
      {lastPage > 1 && (
        <div className="flex items-center gap-1.5">
          <Button
            size="sm"
            variant="outline"
            disabled={currentPage <= 1}
            onClick={() => onPageChange(currentPage - 1)}
          >
            <ChevronLeft className="size-3.5" />
          </Button>
          <span className="px-2 font-medium text-foreground tabular-nums">
            {currentPage} / {lastPage}
          </span>
          <Button
            size="sm"
            variant="outline"
            disabled={currentPage >= lastPage}
            onClick={() => onPageChange(currentPage + 1)}
          >
            <ChevronRight className="size-3.5" />
          </Button>
        </div>
      )}
    </div>
  );
}
