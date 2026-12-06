<script setup lang="ts">
import { computed, ref, useAttrs } from 'vue';
import { CalendarDays } from '@lucide/vue';
import { calendarDate, dateFormatter } from '@/lib/datePresentation';
import { usePreferences } from '@/composables/usePreferences';
defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<{ type?: 'date' | 'datetime-local' | 'month' }>(), {
  type: 'date',
});
const value = defineModel<string>({ default: '' });
const attrs = useAttrs();
const input = ref<HTMLInputElement>();
function openPicker() {
  if (input.value?.disabled || input.value?.readOnly) return;
  try {
    input.value?.showPicker?.();
  } catch {
    input.value?.focus();
  }
}
const { locale, t } = usePreferences();
const text = computed(() => {
  if (!value.value) return t('dtChoose');
  const day = props.type === 'month' ? value.value + '-01' : value.value.slice(0, 10);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) return value.value;
  const date =
    props.type === 'month'
      ? dateFormatter(locale.value, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
          new Date(day + 'T12:00:00Z'),
        )
      : calendarDate(day, locale.value);
  if (props.type !== 'datetime-local' || !value.value.includes('T')) return date;
  const time = value.value.split('T')[1]!.slice(0, 5);
  return (
    date +
    ' · ' +
    dateFormatter(locale.value, { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' }).format(
      new Date('2000-01-01T' + time + ':00Z'),
    )
  );
});
</script>
<template>
  <span class="date-field field-input" :class="attrs.class">
    <CalendarDays class="size-4 shrink-0 text-primary-ink" aria-hidden="true" />
    <span class="min-w-0 flex-1 truncate text-start" aria-hidden="true">{{ text }}</span>
    <input
      ref="input"
      v-bind="attrs"
      v-model="value"
      :type="type"
      :lang="locale === 'ar' ? 'ar-EG' : 'en-GB'"
      @click="openPicker"
    />
  </span>
</template>
