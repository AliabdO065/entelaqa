// Only non-sensitive appearance/locale preferences are persisted. Runs before first paint.
(() => {
  const read = (key) =>
    document.cookie
      .split('; ')
      .find((part) => part.startsWith(`${key}=`))
      ?.split('=')[1];
  const appearance = read('athar_appearance');
  const dark = appearance === 'dark' || (appearance !== 'light' && document.documentElement.dataset.publicAppearance === 'dark');
  document.documentElement.classList.toggle('dark', dark);
  document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
  const locale = read('athar_locale');
  if (locale === 'ar' || locale === 'en') {
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';
  }
})();
