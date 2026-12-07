const idrFormatter = new Intl.NumberFormat('id-ID', {
  maximumFractionDigits: 0,
});

const decimalFormatter = new Intl.NumberFormat('id-ID', {
  minimumFractionDigits: 0,
  maximumFractionDigits: 2,
});

export function formatIdr(value: number | string | null | undefined, withPrefix = true): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) {
    return withPrefix ? 'Rp 0' : '0';
  }
  const formatted = idrFormatter.format(Math.round(num));
  return withPrefix ? `Rp ${formatted}` : formatted;
}

export function formatCompactIdr(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return 'Rp 0';
  const abs = Math.abs(num);
  const sign = num < 0 ? '-' : '';

  if (abs >= 1_000_000_000_000) {
    return `${sign}Rp ${decimalFormatter.format(abs / 1_000_000_000_000)} T`;
  }
  if (abs >= 1_000_000_000) {
    return `${sign}Rp ${decimalFormatter.format(abs / 1_000_000_000)} M`;
  }
  if (abs >= 1_000_000) {
    return `${sign}Rp ${decimalFormatter.format(abs / 1_000_000)} Jt`;
  }
  return formatIdr(num);
}

export function formatPercent(value: number | string | null | undefined, decimals = 1): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return '0%';
  return `${num.toFixed(decimals)}%`;
}

export function parseNumericInput(raw: string | number | null | undefined): number {
  if (typeof raw === 'number') return Number.isFinite(raw) ? raw : 0;
  if (!raw) return 0;
  const cleaned = String(raw).replace(/[^\d.-]/g, '');
  const parsed = Number.parseFloat(cleaned);
  return Number.isFinite(parsed) ? parsed : 0;
}
