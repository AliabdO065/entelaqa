<script setup lang="ts">
import { Languages } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const { t, locale, setLocale } = usePreferences();
</script>
<template>
  <button
    type="button"
    class="icon-button gap-1.5 sm:w-auto sm:px-2.5"
    :aria-label="t('language')"
    data-testid="language-switch"
    @click="setLocale(locale === 'ar' ? 'en' : 'ar')"
  >
    <Languages class="size-[18px]" aria-hidden="true" /><span
      class="hidden text-xs font-semibold sm:inline"
      lang="en"
      dir="ltr"
      >{{ locale === 'ar' ? 'EN' : 'عربي' }}</span
    >
  </button>
</template>
