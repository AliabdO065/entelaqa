import { computed, readonly, ref } from 'vue';
import { ar, en, type TranslationKey } from '@/i18n/dictionary';
import type { Appearance, Locale } from '@/types';

const locale = ref<Locale>('ar');
const appearance = ref<Appearance>('light');
const direction = computed(() => (locale.value === 'ar' ? 'rtl' : 'ltr'));
const readCookie = (key: string) =>
  document.cookie
    .split('; ')
    .find((p) => p.startsWith(`${key}=`))
    ?.split('=')[1];
function writeCookie(key: string, value: string) {
  document.cookie = `${key}=${value}; Path=/; Max-Age=31536000; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
}
function applyTheme() {
  const dark = appearance.value === 'dark';
  document.documentElement.classList.toggle('dark', !!dark);
  document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
}
export function initializePreferences(initialLocale: Locale) {
  locale.value = initialLocale;
  document.documentElement.lang = initialLocale;
  document.documentElement.dir = direction.value;
  const stored = readCookie('athar_appearance');
  appearance.value =
    stored === 'dark'
      ? 'dark'
      : stored === 'light'
        ? 'light'
        : document.documentElement.dataset.publicAppearance === 'dark'
          ? 'dark'
          : 'light';
  if (stored && stored !== appearance.value) writeCookie('athar_appearance', appearance.value);
  applyTheme();
}
export function usePreferences() {
  function publicDefault(value: 'light' | 'dark') {
    const saved = readCookie('athar_appearance');
    if (saved !== 'light' && saved !== 'dark') {
      appearance.value = value;
      applyTheme();
    }
  }
  function setLocale(value: Locale) {
    locale.value = value;
    document.documentElement.lang = value;
    document.documentElement.dir = direction.value;
    writeCookie('athar_locale', value);
  }
  function setAppearance(value: Appearance) {
    appearance.value = value;
    writeCookie('athar_appearance', value);
    applyTheme();
  }
  const t = (key: TranslationKey): string => (locale.value === 'ar' ? ar : en)[key];
  const number = (value: number, options?: Intl.NumberFormatOptions) =>
    new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG' : 'en-GB', options).format(value);
  return {
    locale: readonly(locale),
    appearance: readonly(appearance),
    direction,
    publicDefault,
    setLocale,
    setAppearance,
    t,
    number,
  };
}
