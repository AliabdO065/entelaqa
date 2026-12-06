<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, useId } from 'vue';
import PublicAuthLayout from '@/layouts/PublicAuthLayout.vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacherIdentity } from '@/types/marketing';
const props = defineProps<{ teacher: PublicTeacherIdentity; action: string; logoutUrl: string }>();
const { t } = usePreferences();
const id = useId();
const form = useForm({ current_password: '', password: '', password_confirmation: '' });
const fields = [
  { key: 'current_password', label: 'authCurrentPassword', autocomplete: 'current-password' },
  { key: 'password', label: 'authNewPassword', autocomplete: 'new-password' },
  { key: 'password_confirmation', label: 'authConfirmPassword', autocomplete: 'new-password' },
] as const;
function submit() {
  if (form.processing) return;
  form.put(props.action, {
    onFinish: async () => {
      form.reset();
      if (form.hasErrors) {
        await nextTick();
        document.getElementById(`${id}-${Object.keys(form.errors)[0]}`)?.focus();
      }
    },
  });
}
onBeforeUnmount(() => form.reset());
</script>
<template>
  <Head :title="t('authPasswordTitle')" />
  <PublicAuthLayout :teacher="teacher">
    <h1 class="text-2xl font-semibold tracking-tight">{{ t('authPasswordTitle') }}</h1>
    <p class="mt-3 text-sm leading-relaxed text-muted-foreground">{{ t('authPasswordCopy') }}</p>
    <form class="mt-5 space-y-4" novalidate :aria-busy="form.processing" @submit.prevent="submit">
      <fieldset :disabled="form.processing" class="space-y-4">
        <FormField
          v-for="field in fields"
          :id="`${id}-${field.key}`"
          :key="field.key"
          v-model="form[field.key]"
          :label="t(field.label)"
          type="password"
          :autocomplete="field.autocomplete"
          :maxlength="128"
          :error="form.errors[field.key]"
          required
        />
        <Button type="submit" class="w-full" :disabled="form.processing">{{
          t('authSavePassword')
        }}</Button>
      </fieldset>
    </form>
    <Link :href="logoutUrl" method="post" as="button" class="text-link mt-5">{{
      t('authLogout')
    }}</Link>
  </PublicAuthLayout>
</template>
