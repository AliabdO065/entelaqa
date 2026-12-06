/** Display only. Never use this formatter to parse scheduling form payloads. */
export function dateFormatter(locale: string, options: Intl.DateTimeFormatOptions = {}) {
  const display = { ...options };
  if (
    !Object.keys(display).some((key) =>
      ['day', 'month', 'year', 'weekday', 'hour', 'minute', 'dateStyle', 'timeStyle'].includes(key),
    )
  ) {
    display.day = 'numeric';
    display.month = 'short';
    display.year = 'numeric';
  }
  if (display.dateStyle === 'medium' || display.dateStyle === 'short') {
    delete display.dateStyle;
    display.day = 'numeric';
    display.month = 'short';
    display.year = 'numeric';
    if (display.timeStyle) {
      delete display.timeStyle;
      display.hour = 'numeric';
      display.minute = '2-digit';
    }
  }
  if (display.month === 'numeric' || display.month === '2-digit') display.month = 'short';
  return new Intl.DateTimeFormat(
    locale.startsWith('ar') ? 'ar-EG-u-ca-gregory-nu-latn' : 'en-GB-u-ca-gregory-nu-latn',
    {
      ...display,
      ...(display.hour || display.timeStyle ? { hour12: true } : {}),
    },
  );
}

export function calendarDate(value: string, locale: string) {
  return dateFormatter(locale, {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(value + 'T12:00:00Z'));
}
