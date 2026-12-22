<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';
import { ArrowUpRight, Eye, EyeOff, LoaderCircle, LockKeyhole } from '@lucide/vue';
import PublicAuthLayout from '@/layouts/PublicAuthLayout.vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacherIdentity } from '@/types/marketing';
const props = defineProps<{
  teacher: PublicTeacherIdentity;
  action: string;
  switchLogoutUrl: string | null;
}>();
const { t } = usePreferences();
const id = useId();
const tenantLogin = computed(() => props.action !== '/admin/login');
const method = ref<'mobile' | 'username'>('mobile');
// No remember key: credentials must never be written into Inertia history.
const form = useForm({ mobile: '', username: '', password: '' });
const showPassword = ref(false);
const passwordInput = ref<HTMLInputElement | null>(null);
function clearPassword() {
  form.defaults('password', '');
  form.password = '';
  // Autofill can change the DOM without updating Vue, so clear both copies.
  if (passwordInput.value) passwordInput.value.value = '';
}
function setMethod(value: 'mobile' | 'username') {
  if (form.processing || method.value === value) return;
  method.value = value;
  form.reset();
  clearPassword();
  form.clearErrors();
  showPassword.value = false;
}
function syncVisibleCredentials() {
  // Password managers can fill inputs without dispatching Vue's input event.
  form.password = passwordInput.value?.value ?? '';
  if (method.value === 'username') {
    const input = document.getElementById(id + '-username');
    if (input instanceof HTMLInputElement) form.username = input.value;
  }
}
function togglePassword() {
  syncVisibleCredentials();
  showPassword.value = !showPassword.value;
}
function submit() {
  if (form.processing) return;
  syncVisibleCredentials();
  form
    .transform((data) => ({
      login_method: method.value,
      [method.value]: data[method.value],
      password: data.password,
    }))
    .post(props.action, {
      onSuccess: clearPassword,
      onFinish: async () => {
        clearPassword();
        showPassword.value = false;
        if (form.hasErrors) {
          await nextTick();
          document
            .getElementById(id + '-' + (form.errors[method.value] ? method.value : 'password'))
            ?.focus();
        }
      },
    });
}
onBeforeUnmount(clearPassword);
</script>
<template>
  <Head :title="t('publicLogin')" /><PublicAuthLayout :teacher="teacher"
    ><h1 class="text-2xl leading-snug font-semibold tracking-tight sm:text-3xl">
      {{ t('publicLoginTitle') }}
    </h1>
    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">
      {{ t(tenantLogin ? 'authTenantLoginCopy' : 'authLoginCopy') }}
    </p>

    <div
      v-if="switchLogoutUrl"
      class="mt-4 rounded-xl border border-primary/20 bg-primary-soft p-4"
    >
      <p class="text-sm">{{ t('authSwitch') }}</p>
      <Button as-child class="mt-3"
        ><Link :href="switchLogoutUrl" method="post" as="button">{{
          t('authLogout')
        }}</Link></Button
      >
    </div>
    <form
      v-else
      class="mt-5 space-y-3"
      novalidate
      :aria-busy="form.processing"
      data-testid="login-form"
      @submit.prevent="submit"
    >
      <div
        v-if="tenantLogin"
        role="group"
        :aria-label="t('authLoginMethod')"
        class="flex rounded-xl bg-muted p-1"
      >
        <button
          v-for="option in ['mobile', 'username'] as const"
          :key="option"
          type="button"
          :aria-pressed="method === option"
          :disabled="form.processing"
          class="min-h-11 flex-1 rounded-lg px-2 text-sm font-medium transition-colors"
          :class="
            method === option
              ? 'bg-card text-foreground shadow-sm'
              : 'text-muted-foreground hover:text-foreground'
          "
          @click="setMethod(option)"
        >
          {{ t(option === 'mobile' ? 'phoneMethod' : 'usernameMethod') }}
        </button>
      </div>
      <fieldset :disabled="form.processing" class="min-w-0 space-y-4 disabled:opacity-65">
        <FormField
          v-if="method === 'mobile'"
          :id="`${id}-mobile`"
          v-model="form.mobile"
          type="tel"
          :label="t('publicMobile')"
          :placeholder="t('publicMobilePlaceholder')"
          :error="form.errors.mobile"
          :maxlength="48"
          autocomplete="username"
          required
        />
        <FormField
          v-else
          :id="`${id}-username`"
          v-model="form.username"
          :label="t('authUsername')"
          :placeholder="t('authUsernamePlaceholder')"
          :error="form.errors.username"
          :maxlength="32"
          autocomplete="username"
          input-dir="ltr"
          required
        />
        <div class="space-y-2">
          <label :for="`${id}-password`" class="block text-sm font-medium"
            >{{ t('publicPassword')
            }}<span class="ms-1 text-destructive" aria-hidden="true">*</span></label
          >
          <div class="relative">
            <input
              :id="`${id}-password`"
              ref="passwordInput"
              v-model="form.password"
              name="password"
              :type="showPassword ? 'text' : 'password'"
              class="field-input pe-12"
              :placeholder="t('publicPasswordPlaceholder')"
              :aria-invalid="!!form.errors.password"
              :aria-describedby="form.errors.password ? `${id}-password-error` : undefined"
              autocomplete="current-password"
              maxlength="128"
              required
              @input="form.clearErrors('password')"
            /><button
              type="button"
              class="icon-button absolute end-0 top-0"
              :aria-label="t(showPassword ? 'publicHidePassword' : 'publicShowPassword')"
              :aria-pressed="showPassword"
              @click="togglePassword"
            >
              <EyeOff v-if="showPassword" class="size-4" aria-hidden="true" /><Eye
                v-else
                class="size-4"
                aria-hidden="true"
              />
            </button>
          </div>
          <p
            v-if="form.errors.password"
            :id="`${id}-password-error`"
            class="text-xs text-destructive"
            :role="form.errors.password ? 'alert' : undefined"
          >
            {{ form.errors.password }}
          </p>
        </div>
        <Button type="submit" size="lg" class="w-full" :disabled="form.processing"
          ><LoaderCircle
            v-if="form.processing"
            class="size-4 animate-spin motion-reduce:animate-none"
            aria-hidden="true"
          /><ArrowUpRight v-else class="size-4 rtl:-rotate-90" aria-hidden="true" />{{
            t('authSignIn')
          }}</Button
        >
      </fieldset>
      <p class="flex items-start gap-2 text-xs leading-relaxed text-muted-foreground">
        <LockKeyhole class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />{{
          t('publicLoginScope')
        }}
      </p>
    </form>
    <div class="mt-4 border-t pt-3 text-center">
      <p class="text-xs text-muted-foreground">{{ t('publicNeedHelp') }}</p>
      <Link
        :href="teacher.hasPublicPage ? `/${teacher.slug}#contact` : '/#contact'"
        class="text-link mt-1 text-sm"
        >{{ t(teacher.hasPublicPage ? 'publicAskTeacher' : 'publicContact')
        }}<ArrowUpRight class="size-4 rtl:-rotate-90" aria-hidden="true"
      /></Link></div
  ></PublicAuthLayout>
</template>
