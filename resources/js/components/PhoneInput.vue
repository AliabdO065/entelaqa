<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ChevronDown } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import { countries, countryFlag, joinPhone, phoneDigits, splitPhone } from '@/lib/phone';

defineProps<{
  id: string;
  required?: boolean;
  disabled?: boolean;
  autocomplete?: string;
  maxlength?: number;
  invalid?: boolean;
  describedBy?: string;
}>();
const value = defineModel<string>({ default: '' });
const { t, locale, direction } = usePreferences();
const country = ref('EG'),
  national = ref(''),
  custom = ref('');
let lastPublished: string | undefined;
watch(
  value,
  (input) => {
    if (input === lastPublished) return;
    if (!input) {
      country.value = 'EG';
      national.value = '';
      custom.value = '';
      return;
    }
    const parts = splitPhone(input, country.value);
    country.value = parts.country;
    national.value = parts.national;
    custom.value = parts.custom;
  },
  { immediate: true },
);
const options = computed(() => {
  const names = new Intl.DisplayNames([locale.value], { type: 'region' });
  return countries
    .map((entry) => ({ ...entry, name: names.of(entry.iso) ?? entry.iso }))
    .sort((a, b) =>
      a.iso === 'EG' ? -1 : b.iso === 'EG' ? 1 : a.name.localeCompare(b.name, locale.value),
    );
});
const selected = computed(() => countries.find((entry) => entry.iso === country.value));
function publish() {
  lastPublished = joinPhone(national.value, country.value, custom.value);
  value.value = lastPublished;
}
function input(event: Event) {
  const raw = (event.target as HTMLInputElement).value;
  const normalized = phoneDigits(raw).trim();
  if (normalized.startsWith('+') || (country.value !== 'OTHER' && normalized.startsWith('00'))) {
    const parts = splitPhone(raw, country.value);
    country.value = parts.country;
    national.value = parts.national;
    custom.value = parts.custom;
  } else national.value = raw;
  publish();
}
</script>
<template>
  <div
    dir="ltr"
    class="flex min-h-11 w-full min-w-0 rounded-xl border bg-card focus-within:ring-[3px] focus-within:ring-ring/40"
    :class="invalid ? 'border-destructive' : 'border-input'"
    data-testid="phone-input"
  >
    <div class="relative flex w-[88px] shrink-0 items-center justify-center gap-1 border-e px-1">
      <span class="text-sm" aria-hidden="true">{{ countryFlag(country) }}</span>
      <span class="text-xs" aria-hidden="true">{{ selected ? `+${selected.code}` : '+' }}</span>
      <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
      <select
        :value="country"
        :disabled="disabled"
        :dir="direction"
        :aria-label="t('phoneCountry')"
        class="absolute inset-0 h-full w-full rounded-s-xl opacity-0"
        data-testid="phone-country"
        @change="
          country = ($event.target as HTMLSelectElement).value;
          publish();
        "
      >
        <option v-for="option in options" :key="option.iso" :value="option.iso">
          {{ countryFlag(option.iso) }} {{ option.name }} (+{{ option.code }})
        </option>
        <option value="OTHER">{{ t('phoneOther') }}</option>
      </select>
    </div>
    <input
      v-if="country === 'OTHER'"
      v-model="custom"
      type="text"
      inputmode="numeric"
      :aria-label="t('phoneCustom')"
      :disabled="disabled"
      maxlength="3"
      class="w-12 min-w-0 shrink-0 border-e bg-transparent px-1 text-center text-base outline-none focus-visible:outline-none"
      @input="publish"
    />
    <input
      :id="id"
      :value="national"
      type="tel"
      :autocomplete="autocomplete ?? 'tel-national'"
      :maxlength="maxlength ?? 32"
      :required="required"
      :disabled="disabled"
      :aria-invalid="!!invalid"
      :aria-describedby="describedBy"
      :placeholder="country === 'EG' ? '10 1234 5678' : t('phoneNumberPlaceholder')"
      class="min-h-11 min-w-0 flex-1 rounded-e-xl bg-transparent px-3 py-2 text-base outline-none focus-visible:outline-none sm:text-sm"
      @input="input"
    />
  </div>
</template>
