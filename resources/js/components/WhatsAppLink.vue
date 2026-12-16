<script setup lang="ts">
import { computed } from 'vue';
import { usePreferences } from '@/composables/usePreferences';
const props = withDefaults(defineProps<{ phone?: string | null; showNumber?: boolean }>(), {
  phone: null,
  showNumber: false,
});
const { t } = usePreferences();
const href = computed(() =>
  props.phone && /^\+[1-9][0-9]{7,14}$/.test(props.phone)
    ? 'https://wa.me/' + props.phone.slice(1)
    : null,
);
</script>
<template>
  <a
    v-if="href"
    :href="href"
    target="_blank"
    rel="noopener noreferrer"
    :aria-label="t('stWhatsapp') + ': ' + phone"
    :title="t('stWhatsapp') + ': ' + phone"
    class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-full bg-[#15803d] p-3 text-white shadow-sm transition-colors hover:bg-[#166534] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 motion-reduce:transition-none"
    data-testid="teacher-whatsapp"
  >
    <svg viewBox="0 0 24 24" fill="currentColor" class="size-5" aria-hidden="true">
      <path
        d="M20.52 3.48A11.9 11.9 0 0 0 12.05 0C5.5 0 .17 5.33.17 11.88c0 2.1.55 4.14 1.59 5.94L.07 24l6.33-1.66a11.9 11.9 0 0 0 5.65 1.44h.01c6.55 0 11.88-5.33 11.88-11.88 0-3.17-1.24-6.16-3.42-8.42ZM12.06 21.8a9.86 9.86 0 0 1-5.02-1.37l-.36-.21-3.76.99 1-3.66-.23-.38a9.83 9.83 0 0 1-1.51-5.29c0-5.44 4.43-9.86 9.88-9.86a9.8 9.8 0 0 1 6.98 2.89 9.8 9.8 0 0 1 2.89 6.99c0 5.44-4.43 9.87-9.87 9.87Zm5.41-7.39c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.87 1.21 3.07c.15.2 2.1 3.21 5.08 4.5.71.3 1.26.49 1.69.63.71.22 1.35.19 1.86.11.57-.08 1.76-.72 2.01-1.41.25-.69.25-1.28.17-1.41-.07-.12-.27-.2-.57-.35Z"
      />
    </svg>
    <span v-if="showNumber" dir="ltr" class="text-sm font-medium">{{ phone }}</span>
  </a>
</template>
