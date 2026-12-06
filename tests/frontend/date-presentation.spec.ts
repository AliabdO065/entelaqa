import { test, expect } from '@playwright/test';
import { calendarDate, dateFormatter } from '../../resources/js/lib/datePresentation';

test('calendar dates stay Gregorian and readable in both languages', () => {
  expect(calendarDate('2026-01-01', 'en')).toBe('1 January 2026');
  expect(calendarDate('2026-12-06', 'ar')).toContain('ديسمبر');
  expect(calendarDate('2026-12-06', 'ar')).toContain('2026');
  expect(calendarDate('2026-12-06', 'ar')).not.toMatch(/[٠-٩]/);
});

test('presentation preserves explicit timezones across a date boundary', () => {
  const instant = new Date('2026-12-31T23:30:00Z');
  const options = { timeZone: 'Africa/Cairo', dateStyle: 'medium', timeStyle: 'short' } as const;
  expect(dateFormatter('en', options).format(instant)).toContain('1 Jan 2027');
  expect(dateFormatter('ar', options).format(instant)).toContain('يناير');
  expect(dateFormatter('en', { ...options, timeZone: 'UTC' }).format(instant)).toContain(
    '31 Dec 2026',
  );
  expect(
    dateFormatter('en', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(instant),
  ).toBe('December 2026');
});
