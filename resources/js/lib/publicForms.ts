export function normalizePreviewPhone(value: string): string {
  return value
    .replace(/[٠-٩۰-۹]/g, (digit) => String(digit.charCodeAt(0) - (digit <= '٩' ? 0x0660 : 0x06f0)))
    .replace(/[\s()-]/g, '');
}
export function isPreviewPhone(value: string): boolean {
  return /^\+[1-9]\d{7,14}$/.test(normalizePreviewPhone(value));
}
export const inquiryTypes = ['student', 'teacher', 'parent', 'other'] as const;
