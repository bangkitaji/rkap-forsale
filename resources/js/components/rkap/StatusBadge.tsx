import { Badge, type BadgeProps } from '@/components/ui/badge';

const COLOR_MAP: Record<string, BadgeProps['variant']> = {
  primary: 'default',
  success: 'success',
  warning: 'warning',
  danger: 'destructive',
  info: 'secondary',
  secondary: 'secondary',
  dark: 'outline',
};

interface StatusBadgeProps {
  label: string;
  color?: string;
}

export function StatusBadge({ label, color = 'secondary' }: StatusBadgeProps) {
  const variant = COLOR_MAP[color] ?? 'secondary';
  return <Badge variant={variant}>{label}</Badge>;
}
