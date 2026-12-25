<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import {
  UserRoundPlus,
  Pencil,
  Pause,
  Play,
  Archive,
  KeyRound,
  ShieldCheck,
  Copy,
  Eye,
  EyeOff,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import FormField from '@/components/FormField.vue';
import ActionButton from '@/components/ActionButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { NewCredentials } from '@/types/management';
const props = defineProps<{ tenantId: number }>();
const { locale, t } = usePreferences();
const copy = computed(() =>
  locale.value === 'ar'
    ? {
        title: 'مدير إضافي للمساحة',
        hint: 'حساب مستقل بنفس صلاحيات المدرس الأساسي، بما فيها الماليات والبورتوفوليو وفريق التدريس. أنت فقط تدير هذا الحساب من إدارة المنصة.',
        add: 'إضافة مدير',
        full: 'صلاحيات كاملة',
        confirmation: 'أوافق على منح هذا الحساب كامل صلاحيات إدارة المساحة.',
        confirmChange:
          'سيتم تنفيذ هذا التغيير على حساب المدير الإضافي فقط. الإيقاف والأرشفة وتغيير البيانات تلغي جلساته الحالية.',
        temporary: 'بيانات الدخول المؤقتة تظهر مرة واحدة فقط. يجب تغيير كلمة السر عند أول دخول.',
        failed: 'تعذر الحفظ. راجع البيانات أو أعد فتح النافذة لتحديث حالة الحساب.',
        reset: 'إعادة تعيين كلمة السر',
        resetHint: 'أدخل كلمة سر حسابك كأدمن المنصة لتأكيد إعادة التعيين.',
        dismiss: 'إخفاء بيانات الدخول',
        loading: 'جار تحميل حساب الإدارة…',
        active: 'نشط',
        suspended: 'موقوف',
      }
    : {
        title: 'Additional workspace manager',
        hint: 'Independent credentials with the primary teacher’s full permissions, including finances, portfolio and teaching team. Only platform administration manages this account.',
        add: 'Add manager',
        full: 'Full permissions',
        confirmation: 'I confirm granting full workspace management permissions to this account.',
        confirmChange:
          'This changes only the additional manager account. Suspension, archiving and account edits revoke their current sessions.',
        temporary:
          'These temporary credentials are shown once. Password change is required at first login.',
        failed:
          'Unable to save. Check the fields or reopen this dialog to refresh account details.',
        reset: 'Reset password',
        resetHint: 'Enter your platform administrator password to confirm the reset.',
        dismiss: 'Hide credentials',
        loading: 'Loading manager account…',
        active: 'Active',
        suspended: 'Suspended',
      },
);
type Member = {
  id: number;
  name_ar: string;
  name_en: string;
  mobile: string | null;
  username: string;
  status: string;
  version: number;
};
type Operation = 'store' | 'update' | 'suspend' | 'reactivate' | 'archive' | 'reset';
const members = ref<Member[]>([]),
  loading = ref(true),
  busy = ref(false),
  editing = ref(false),
  errors = ref<Record<string, string[]>>({}),
  failed = ref(false);
const credentials = ref<NewCredentials | null>(null),
  revealed = ref(false),
  copied = ref(false),
  confirmOpen = ref(false);
const form = reactive({
  name_ar: '',
  name_en: '',
  username: '',
  mobile: '',
  confirmed: false,
  current_password: '',
});
const selected = ref<Member | null>(null),
  operation = ref<Operation>('store');
const base = computed(() => '/admin/tenants/' + props.tenantId + '/delegates');
const controller = new AbortController();
let disposed = false;
async function load() {
  loading.value = true;
  try {
    const response = await fetch(base.value, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal: controller.signal,
    });
    if (!response.ok) throw new Error('load');
    const data = await response.json();
    if (!disposed) members.value = data.members;
  } catch {
    if (!disposed) failed.value = true;
  } finally {
    if (!disposed) loading.value = false;
  }
}
onMounted(load);
onBeforeUnmount(() => {
  disposed = true;
  controller.abort();
  credentials.value = null;
  form.current_password = '';
});
function start(member: Member | null) {
  selected.value = member;
  operation.value = member ? 'update' : 'store';
  Object.assign(form, {
    name_ar: member?.name_ar ?? '',
    name_en: member?.name_en ?? '',
    username: member?.username ?? '',
    mobile: member?.mobile ?? '',
    confirmed: false,
    current_password: '',
  });
  credentials.value = null;
  errors.value = {};
  failed.value = false;
  editing.value = true;
}
function ask(member: Member, action: Operation) {
  selected.value = member;
  operation.value = action;
  credentials.value = null;
  errors.value = {};
  failed.value = false;
  if (action === 'reset') {
    editing.value = true;
    form.current_password = '';
    form.confirmed = false;
  } else {
    editing.value = false;
    confirmOpen.value = true;
  }
}
async function save() {
  if (busy.value) return;
  busy.value = true;
  failed.value = false;
  errors.value = {};
  credentials.value = null;
  const data = new FormData();
  data.set('confirmed', '1');
  if (selected.value) data.set('expected_version', String(selected.value.version));
  if (operation.value === 'reset') data.set('current_password', form.current_password);
  if (operation.value === 'store' || operation.value === 'update')
    for (const key of ['name_ar', 'name_en', 'mobile', 'username'] as const)
      data.set(key, form[key]);
  try {
    const url = selected.value
      ? base.value + '/' + selected.value.id + '/' + operation.value
      : base.value;
    const result = await submitManagement(url, data);
    if (disposed) return;
    if (!result.ok) {
      errors.value = result.errors ?? {};
      failed.value = true;
      return;
    }
    credentials.value = result.payload.credentials ?? null;
    revealed.value = false;
    copied.value = false;
    editing.value = false;
    await load();
  } catch {
    if (!disposed) failed.value = true;
  } finally {
    if (!disposed) {
      busy.value = false;
      form.current_password = '';
    }
  }
}
async function copyPassword() {
  try {
    if (credentials.value) {
      await navigator.clipboard.writeText(credentials.value.password);
      copied.value = true;
    }
  } catch {
    copied.value = false;
  }
}
</script>
<template>
  <section
    class="mt-8 space-y-4 rounded-2xl border bg-muted/20 p-4 sm:p-5"
    :aria-label="copy.title"
  >
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="space-y-2">
        <h3 class="flex items-center gap-2 font-semibold">
          <ShieldCheck class="size-5 text-primary" />{{ copy.title }}
        </h3>
        <p class="max-w-2xl text-sm leading-relaxed text-muted-foreground">{{ copy.hint }}</p>
      </div>
      <Button
        v-if="!loading && !members.length && !editing"
        type="button"
        variant="outline"
        :disabled="busy || failed"
        @click="start(null)"
        ><UserRoundPlus class="size-4" />{{ copy.add }}</Button
      >
    </div>
    <p v-if="loading" role="status" class="text-sm text-muted-foreground">{{ copy.loading }}</p>
    <p v-if="failed" role="alert" class="text-sm text-destructive">{{ copy.failed }}</p>
    <ul v-if="Object.keys(errors).length" class="text-sm text-destructive">
      <li v-for="(messages, field) in errors" :key="field">{{ messages[0] }}</li>
    </ul>
    <div
      v-for="member in members"
      :key="member.id"
      class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
    >
      <div>
        <p class="font-semibold">{{ locale === 'ar' ? member.name_ar : member.name_en }}</p>
        <p dir="ltr" class="mt-1 text-sm text-muted-foreground">
          {{ member.username }}<template v-if="member.mobile"> · {{ member.mobile }}</template>
        </p>
        <span class="mt-2 inline-flex rounded-full bg-primary/10 px-2 py-1 text-xs text-primary"
          >{{ copy.full }} · {{ member.status === 'active' ? copy.active : copy.suspended }}</span
        >
      </div>
      <div class="flex flex-wrap gap-1">
        <ActionButton
          :icon="Pencil"
          :label="t('mgEdit')"
          :disabled="busy"
          @click="start(member)"
        /><ActionButton
          :icon="member.status === 'active' ? Pause : Play"
          :label="member.status === 'active' ? copy.suspended : copy.active"
          :disabled="busy"
          @click="ask(member, member.status === 'active' ? 'suspend' : 'reactivate')"
        /><ActionButton
          :icon="KeyRound"
          :label="copy.reset"
          :disabled="busy"
          @click="ask(member, 'reset')"
        /><ActionButton
          :icon="Archive"
          :label="t('mgArchive')"
          destructive
          :disabled="busy"
          @click="ask(member, 'archive')"
        />
      </div>
    </div>
    <form v-if="editing" class="space-y-4 rounded-xl border bg-card p-4" @submit.prevent="save">
      <template v-if="operation !== 'reset'"
        ><div class="grid gap-4 sm:grid-cols-2">
          <FormField
            v-model="form.name_ar"
            :label="t('wsArabicName')"
            required
            :maxlength="120"
          /><FormField
            v-model="form.name_en"
            :label="t('wsEnglishName')"
            :maxlength="120"
          /><FormField
            v-model="form.username"
            :label="t('authUsername')"
            required
            input-dir="ltr"
            :maxlength="32"
            autocomplete="off"
          /><FormField v-model="form.mobile" :label="t('wsPhone')" type="tel" /></div
      ></template>
      <template v-else
        ><p class="text-sm text-muted-foreground">{{ copy.resetHint }}</p>
        <FormField
          v-model="form.current_password"
          :label="t('mgPassword')"
          type="password"
          autocomplete="current-password"
          required
      /></template>
      <label class="flex items-start gap-2 text-sm leading-relaxed"
        ><input v-model="form.confirmed" type="checkbox" required class="mt-1" />{{
          copy.confirmation
        }}</label
      >
      <div class="flex flex-wrap gap-2">
        <Button type="submit" :disabled="busy || !form.confirmed">{{ t('mgSave') }}</Button
        ><Button
          type="button"
          variant="outline"
          :disabled="busy"
          @click="
            editing = false;
            form.current_password = '';
          "
          >{{ t('cancel') }}</Button
        >
      </div>
    </form>
    <div
      v-if="credentials"
      class="space-y-3 rounded-xl border border-primary/30 bg-card p-4"
      role="status"
    >
      <p class="text-sm leading-relaxed">{{ copy.temporary }}</p>
      <p dir="ltr" class="break-all font-mono text-sm">
        {{ credentials.username }}<br /><template v-if="credentials.mobile"
          >{{ credentials.mobile }}<br /></template
        >{{ credentials.login_url }}
      </p>
      <div class="flex items-center gap-2">
        <code dir="ltr" class="min-w-0 break-all">{{
          revealed ? credentials.password : '••••••••••••'
        }}</code
        ><ActionButton
          :icon="revealed ? EyeOff : Eye"
          :label="t('mgPassword')"
          @click="revealed = !revealed"
        /><ActionButton
          :icon="Copy"
          :label="t(copied ? 'mgCopied' : 'mgCopyPassword')"
          @click="copyPassword"
        />
      </div>
      <Button type="button" variant="outline" @click="credentials = null">{{
        copy.dismiss
      }}</Button>
    </div>
    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="copy.title"
      :description="copy.confirmChange"
      :destructive="operation === 'archive'"
      @confirm="save"
    />
  </section>
</template>
