<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, useId } from 'vue';
import { ArrowUpRight, LoaderCircle, LockKeyhole } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import FormStatePanel from './FormStatePanel.vue';
import { usePreferences } from '@/composables/usePreferences';
import { inquiryTypes, isPreviewPhone, normalizePreviewPhone } from '@/lib/publicForms';
import type { SubmissionState } from '@/types/marketing';
import type { TranslationKey } from '@/i18n/dictionary';
const props = defineProps<{ contextLabel: string; action: string; token: string }>();
const { t, number } = usePreferences();
const prefix = useId();
const form = reactive({ name: '', mobile: '', email: '', type: '', message: '' });
const submitted = ref(false);
const state = ref<SubmissionState>('idle');
const serverErrors = ref<Record<string, string[]>>({}),
  failure = ref(''),
  website = ref('');
const summary = ref<HTMLElement | null>(null);
const abort = new AbortController();
const labels: Record<keyof typeof form, TranslationKey> = {
  name: 'publicFullName',
  mobile: 'publicMobile',
  email: 'publicEmail',
  type: 'publicInquiryType',
  message: 'publicMessage',
};
const errors = computed(() => {
  const result: Partial<Record<keyof typeof form, TranslationKey>> = {};
  if (form.name.trim().length < 2 || form.name.trim().length > 120) result.name = 'publicNameError';
  if (
    !isPreviewPhone(form.mobile) &&
    !/^01[0125]\d{8}$/.test(normalizePreviewPhone(form.mobile)) &&
    !/^00[1-9]\d{7,14}$/.test(normalizePreviewPhone(form.mobile))
  )
    result.mobile = 'publicMobileError';
  if (
    form.email.trim() &&
    (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim()) || form.email.length > 254)
  )
    result.email = 'publicEmailError';
  if (!inquiryTypes.some((type) => type === form.type)) result.type = 'publicTypeError';
  if (form.message.trim().length < 10 || form.message.length > 2000)
    result.message = 'publicMessageError';
  return result;
});
const error = (field: keyof typeof form) =>
  serverErrors.value[field]?.[0] ??
  (submitted.value && errors.value[field] ? t(errors.value[field]!) : '');
const errorFields = computed(
  () =>
    [
      ...new Set([
        ...Object.keys(errors.value),
        ...Object.keys(serverErrors.value).filter((k) => k in labels),
      ]),
    ] as (keyof typeof form)[],
);
function focusField(field: string) {
  document.getElementById(`${prefix}-${field}`)?.focus();
}
async function submit() {
  if (state.value === 'loading') return;
  serverErrors.value = {};
  failure.value = '';
  submitted.value = true;
  if (errorFields.value.length) {
    await nextTick();
    summary.value?.focus();
    return;
  }
  state.value = 'loading';
  try {
    const cookie =
      document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN='))
        ?.slice(11) ?? '';
    const response = await fetch(props.action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(cookie),
      },
      body: JSON.stringify({ ...form, website: website.value, form_token: props.token }),
      signal: abort.signal,
    });
    if (response.ok) {
      state.value = 'success';
      Object.assign(form, { name: '', mobile: '', email: '', type: '', message: '' });
    } else {
      const data = response.headers.get('content-type')?.includes('json')
        ? await response.json()
        : {};
      serverErrors.value = data.errors ?? {};
      failure.value =
        response.status === 429
          ? t('ctRate')
          : (serverErrors.value.form_token?.[0] ?? t('ctError'));
      state.value = 'error';
    }
  } catch {
    if (!abort.signal.aborted) {
      state.value = 'error';
      failure.value = t('ctError');
    }
  }
  await nextTick();
  document.getElementById(`${prefix}-result`)?.focus();
}
async function reset() {
  Object.assign(form, { name: '', mobile: '', email: '', type: '', message: '' });
  submitted.value = false;
  state.value = 'idle';
  serverErrors.value = {};
  failure.value = '';
  await nextTick();
  focusField('name');
}
onBeforeUnmount(() => {
  abort.abort();
  Object.assign(form, { name: '', mobile: '', email: '', type: '', message: '' });
});
</script>
<template>
  <div
    id="contact"
    tabindex="-1"
    class="panel min-w-0 p-4 outline-none sm:p-6"
    data-testid="inquiry-form"
  >
    <h2 id="contact-title" class="text-xl font-semibold">{{ t('publicFormTitle') }}</h2>
    <p class="mt-1 text-xs text-muted-foreground">
      {{ t('publicInquiryFor') }}
      <span class="font-semibold text-foreground">{{ contextLabel }}</span>
    </p>
    <p
      class="mt-3 flex items-start gap-2 rounded-xl bg-muted/65 p-2.5 text-xs leading-relaxed text-muted-foreground"
    >
      <LockKeyhole class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{ t('ctPrivacy') }}
    </p>
    <FormStatePanel
      v-if="state === 'success'"
      :id="`${prefix}-result`"
      class="mt-6"
      kind="success"
      :title="t('publicSuccessTitle')"
      :description="t('ctSuccess')"
      ><Button type="button" variant="outline" @click="reset">{{
        t('publicAnother')
      }}</Button></FormStatePanel
    >
    <form
      v-else
      class="mt-3 space-y-3"
      novalidate
      :aria-busy="state === 'loading'"
      @submit.prevent="submit"
    >
      <div
        v-if="submitted && errorFields.length"
        ref="summary"
        role="alert"
        tabindex="-1"
        class="rounded-xl border border-destructive/35 bg-danger-soft/50 p-4 outline-none"
        data-testid="inquiry-errors"
      >
        <h4 class="text-sm font-semibold">{{ t('publicValidationTitle') }}</h4>
        <p class="mt-1 text-xs text-muted-foreground">{{ t('publicValidationCopy') }}</p>
        <ul class="mt-2 space-y-1">
          <li v-for="field in errorFields" :key="field">
            <button
              type="button"
              class="min-h-8 text-start text-xs text-destructive underline underline-offset-4"
              @click="focusField(field)"
            >
              {{ t(labels[field]) }}: {{ error(field) }}
            </button>
          </li>
        </ul>
      </div>
      <FormStatePanel
        v-if="state === 'error'"
        :id="`${prefix}-result`"
        kind="error"
        :title="t('publicErrorTitle')"
        :description="failure || t('ctError')"
      />
      <fieldset :disabled="state === 'loading'" class="min-w-0 space-y-3 disabled:opacity-65">
        <div class="hidden" aria-hidden="true">
          <label :for="`${prefix}-website`">{{ t('ctWebsite') }}</label
          ><input :id="`${prefix}-website`" v-model="website" tabindex="-1" autocomplete="off" />
        </div>
        <div class="grid grid-cols-1 items-start gap-3 sm:grid-cols-2">
          <FormField
            :id="`${prefix}-name`"
            v-model="form.name"
            :label="t('publicFullName')"
            :placeholder="t('publicNamePlaceholder')"
            :error="error('name')"
            :maxlength="120"
            autocomplete="name"
            required
          />
          <FormField
            :id="`${prefix}-mobile`"
            v-model="form.mobile"
            type="tel"
            :label="t('publicMobile')"
            :placeholder="t('publicMobilePlaceholder')"
            :error="error('mobile')"
            :maxlength="32"
            autocomplete="tel"
            required
            :description-id="`${prefix}-phone-hint`"
          />
        </div>
        <p :id="`${prefix}-phone-hint`" class="text-xs leading-relaxed text-muted-foreground">
          {{ t('publicPhoneHint') }}
        </p>
        <div class="grid grid-cols-2 items-start gap-3">
          <FormField
            :id="`${prefix}-email`"
            v-model="form.email"
            class="[&>label]:min-h-10 sm:[&>label]:min-h-0"
            type="email"
            :label="`${t('publicEmail')} (${t('publicOptional')})`"
            :placeholder="t('publicEmailPlaceholder')"
            :error="error('email')"
            :maxlength="254"
            autocomplete="email"
          />
          <div class="space-y-2">
            <label :for="`${prefix}-type`" class="block min-h-10 text-sm font-medium sm:min-h-0"
              >{{ t('publicInquiryType')
              }}<span class="ms-1 text-destructive" aria-hidden="true">*</span></label
            ><select
              :id="`${prefix}-type`"
              v-model="form.type"
              class="field-input"
              required
              :aria-invalid="!!error('type')"
              :aria-describedby="`${prefix}-type-error`"
            >
              <option value="" disabled>{{ t('publicSelectType') }}</option>
              <option value="student">{{ t('publicStudent') }}</option>
              <option value="teacher">{{ t('publicTeacher') }}</option>
              <option value="parent">{{ t('publicParent') }}</option>
              <option value="other">{{ t('publicOther') }}</option>
            </select>
            <p
              :id="`${prefix}-type-error`"
              class="text-xs text-destructive"
              :role="error('type') ? 'alert' : undefined"
            >
              {{ error('type') }}
            </p>
          </div>
        </div>
        <div class="space-y-2">
          <label :for="`${prefix}-message`" class="block text-sm font-medium"
            >{{ t('publicMessage')
            }}<span class="ms-1 text-destructive" aria-hidden="true">*</span></label
          ><textarea
            :id="`${prefix}-message`"
            v-model="form.message"
            class="field-input min-h-20 resize-y"
            rows="3"
            :placeholder="t('publicMessagePlaceholder')"
            :aria-invalid="!!error('message')"
            :aria-describedby="`${prefix}-message-help`"
            maxlength="2000"
            required
          />
          <div :id="`${prefix}-message-help`" class="flex justify-between gap-3 text-xs">
            <p class="text-destructive" :role="error('message') ? 'alert' : undefined">
              {{ error('message') }}
            </p>
            <bdi dir="ltr" class="numeric-value ms-auto shrink-0 text-muted-foreground"
              >{{ number(form.message.length) }} / {{ number(2000) }}</bdi
            >
          </div>
        </div>
        <Button type="submit" size="lg" class="w-full" :disabled="state === 'loading'"
          ><LoaderCircle
            v-if="state === 'loading'"
            class="size-4 animate-spin motion-reduce:animate-none"
            aria-hidden="true"
          /><ArrowUpRight v-else class="size-4 rtl:-rotate-90" aria-hidden="true" />{{
            t(
              state === 'loading'
                ? 'publicSending'
                : state === 'error'
                  ? 'publicRetry'
                  : 'publicSend',
            )
          }}</Button
        >
      </fieldset>
    </form>
  </div>
</template>
