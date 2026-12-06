export function financeRequestKey(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6]! & 15) | 64;
  bytes[8] = (bytes[8]! & 63) | 128;
  const hex = [...bytes].map((value) => value.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
/** Exact decimal display; do not convert monetary totals into floating point. */
export function financeMoney(value: string, locale: 'ar' | 'en'): string {
  const negative = value.startsWith('-');
  const [whole = '0', fraction = '00'] = value.replace(/^-/, '').split('.');
  const formatter = new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-GB');
  const separator =
    new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-GB')
      .formatToParts(1.1)
      .find((part) => part.type === 'decimal')?.value ?? '.';
  return `${negative ? '−' : ''}${formatter.format(BigInt(whole))}${separator}${new Intl.NumberFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', { minimumIntegerDigits: 2, useGrouping: false }).format(Number(fraction.padEnd(2, '0')))}`;
}
