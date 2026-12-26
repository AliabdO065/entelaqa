<script setup lang="ts">
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
  ArrowRight,
  Archive,
  Copy,
  Eye,
  EyeOff,
  KeyRound,
  Pause,
  Pencil,
  Play,
  Plus,
  ShieldCheck,
} from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import FilterBar from '@/components/FilterBar.vue';
import EmptyState from '@/components/EmptyState.vue';
import ActionButton from '@/components/ActionButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FormField from '@/components/FormField.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext, NewCredentials, ServerPage } from '@/types/management';

type Choice = { id: number; name: { ar: string; en: string } };
type Member = {
  id: number;
  name_ar: string;
  name_en: string;
  mobile: string | null;
  username: string;
  status: string;
  version: number;
  workspace: { id: number; name: { ar: string | null; en: string | null }; archived: boolean };
};
type Operation = 'store' | 'update' | 'suspend' | 'reactivate' | 'archive' | 'reset';

const props = defineProps<{
  members: ServerPage<Member>;
  workspaces: Choice[];
  workspacePagination: ServerPage<Choice>;
  filters: { search: string; status: string; workspace: number | null; workspace_search: string };
  limit: number;
  management: ManagementContext;
}>();
const { t, locale, number } = usePreferences();

const search = ref(props.filters.search),
  status = ref(props.filters.status),
  workspaceFilter = ref<number | ''>(props.filters.workspace ?? ''),
  workspaceSearch = ref(props.filters.workspace_search);
function filter() {
  router.get(
    '/admin/managers',
    {
      search: search.value || undefined,
      status: status.value || undefined,
      workspace: workspaceFilter.value || undefined,
      workspace_search: workspaceSearch.value || undefined,
    },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}

const dialogOpen = ref(false),
  confirmOpen = ref(false),
  busy = ref(false),
  failed = ref(false),
  errors = ref<Record<string, string[]>>({});
const selected = ref<Member | null>(null),
  operation = ref<Operation>('store');
const credentials = ref<NewCredentials | null>(null),
  revealed = ref(false),
  copied = ref(false);
const form = reactive({
  workspace: '' as number | '',
  name_ar: '',
  name_en: '',
  username: '',
  mobile: '',
  confirmed: false,
  current_password: '',
});

function clearSecrets() {
  credentials.value = null;
  revealed.value = false;
  copied.value = false;
  form.current_password = '';
}
function open(member: Member | null, action: Operation = member ? 'update' : 'store') {
  clearSecrets();
  selected.value = member;
  operation.value = action;
  errors.value = {};
  failed.value = false;
  Object.assign(form, {
    workspace: member?.workspace.id ?? (workspaceFilter.value || ''),
    name_ar: member?.name_ar ?? '',
    name_en: member?.name_en ?? '',
    username: member?.username ?? '',
    mobile: member?.mobile ?? '',
    confirmed: false,
    current_password: '',
  });
  if (action === 'suspend' || action === 'reactivate' || action === 'archive')
    confirmOpen.value = true;
  else dialogOpen.value = true;
}
watch(dialogOpen, (value) => {
  if (!value) clearSecrets();
});
const removeListener = router.on('start', (event) => {
  if (event.detail.visit.only.length === 0) {
    clearSecrets();
    dialogOpen.value = false;
  }
});
onBeforeUnmount(() => {
  clearSecrets();
  removeListener();
});

async function save() {
  if (busy.value) return;
  const tenantId = selected.value?.workspace.id ?? form.workspace;
  if (!tenantId) return;
  busy.value = true;
  failed.value = false;
  errors.value = {};
  clearSecrets();
  const data = new FormData();
  data.set('confirmed', '1');
  if (selected.value) data.set('expected_version', String(selected.value.version));
  if (operation.value === 'reset') data.set('current_password', form.current_password);
  if (operation.value === 'store' || operation.value === 'update')
    for (const key of ['name_ar', 'name_en', 'mobile', 'username'] as const)
      data.set(key, form[key]);
  form.current_password = '';
  const base = `/admin/tenants/${tenantId}/delegates`;
  const url = selected.value ? `${base}/${selected.value.id}/${operation.value}` : base;
  try {
    const result = await submitManagement(url, data);
    if (!result.ok) {
      errors.value = result.errors ?? {};
      failed.value = true;
      return;
    }
    const secret = (result.payload.credentials as NewCredentials | null) ?? null;
    if (secret && dialogOpen.value) credentials.value = secret;
    else dialogOpen.value = false;
    router.reload({ only: ['members'] });
  } catch {
    failed.value = true;
  } finally {
    busy.value = false;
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
function name(member: Member) {
  return locale.value === 'ar' ? member.name_ar : member.name_en;
}
function dialogTitle() {
  if (operation.value === 'reset') return t('dgReset');
  return t(operation.value === 'store' ? 'dgAdd' : 'mgEdit');
}
</script>
<template>
  <Head :title="t('dgTitle')" />
  <DashboardLayout admin active="teachers" :title="t('dgTitle')">
    <div class="space-y-7">
      <PageHeader :eyebrow="t('wsPlatform')" :title="t('dgTitle')" :description="t('dgCopy')"
        ><div class="flex flex-wrap gap-2">
          <Button as-child variant="outline"
            ><Link href="/admin/teachers"
              ><ArrowRight class="size-4 ltr:rotate-180" />{{ t('mgTeachers') }}</Link
            ></Button
          ><Button @click="open(null)"><Plus class="size-4" />{{ t('dgAdd') }}</Button>
        </div></PageHeader
      >
      <section class="panel min-w-0 overflow-hidden">
        <FilterBar @apply="filter">
          <label class="min-w-0 grow sm:basis-56"
            ><span class="sr-only">{{ t('dgSearch') }}</span
            ><input
              v-model="search"
              type="search"
              class="field-input"
              maxlength="100"
              :placeholder="t('dgSearch')"
          /></label>
          <label
            ><span class="sr-only">{{ t('mgStatus') }}</span
            ><select v-model="status" class="field-input">
              <option value="">{{ t('mgAll') }}</option>
              <option value="active">{{ t('dgActive') }}</option>
              <option value="suspended">{{ t('dgSuspended') }}</option>
            </select></label
          >
          <label
            ><span class="sr-only">{{ t('dgWorkspace') }}</span
            ><select v-model="workspaceFilter" class="field-input">
              <option value="">{{ t('auditAllWorkspaces') }}</option>
              <option v-for="w in workspaces" :key="w.id" :value="w.id">
                {{ w.name[locale] }}
              </option>
            </select></label
          >
          <label
            ><span class="sr-only">{{ t('directoryWorkspaceSearch') }}</span
            ><input
              v-model="workspaceSearch"
              type="search"
              maxlength="100"
              class="field-input"
              :placeholder="t('directoryWorkspaceSearch')"
          /></label>
        </FilterBar>
        <div
          v-if="failed && !dialogOpen"
          role="alert"
          class="border-b p-4 text-sm text-destructive"
        >
          {{ Object.values(errors)[0]?.[0] ?? t('dgFailed') }}
        </div>
        <div v-if="workspacePagination.total > 20" class="border-b">
          <p class="px-4 pt-3 text-xs text-muted-foreground">{{ t('directoryWorkspacePages') }}</p>
          <ServerPagination :page="workspacePagination" />
        </div>
        <div v-if="members.data.length" class="overflow-x-auto">
          <table class="data-table">
            <caption class="sr-only">
              {{
                t('dgTitle')
              }}
            </caption>
            <thead class="bg-background text-xs text-muted-foreground">
              <tr>
                <th class="p-4 text-start">{{ t('wsArabicName') }}</th>
                <th class="p-4 text-start">{{ t('dgWorkspace') }}</th>
                <th class="p-4 text-start">{{ t('dgAccount') }}</th>
                <th class="p-4 text-start">{{ t('mgStatus') }}</th>
                <th class="p-4 text-start">{{ t('stActions') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="member in members.data"
                :key="member.id"
                class="border-t hover:bg-muted/40"
              >
                <td class="min-w-40 p-4">
                  <p class="flex items-center gap-2 font-semibold">
                    <ShieldCheck class="size-4 shrink-0 text-primary" />{{ name(member) }}
                  </p>
                  <span
                    class="mt-2 inline-flex rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary"
                    >{{ t('dgFull') }}</span
                  >
                </td>
                <td class="min-w-40 p-4">
                  <Link :href="`/admin/tenants/${member.workspace.id}`" class="text-primary-ink">{{
                    member.workspace.name[locale]
                  }}</Link>
                  <p v-if="member.workspace.archived" class="mt-1 text-xs text-muted-foreground">
                    {{ t('dgArchivedWorkspace') }}
                  </p>
                </td>
                <td class="p-4 text-sm text-muted-foreground" dir="ltr">
                  <p class="break-all">{{ member.username }}</p>
                  <p v-if="member.mobile" class="mt-1">{{ member.mobile }}</p>
                </td>
                <td class="p-4">
                  <span
                    class="inline-flex rounded-full px-2 py-1 text-xs"
                    :class="
                      member.status === 'active'
                        ? 'bg-success-soft text-success'
                        : 'bg-warning-soft text-warning'
                    "
                    >{{ member.status === 'active' ? t('dgActive') : t('dgSuspended') }}</span
                  >
                </td>
                <td class="p-4">
                  <div v-if="!member.workspace.archived" class="flex flex-wrap gap-1">
                    <ActionButton
                      :icon="Pencil"
                      :label="t('mgEdit')"
                      :disabled="busy"
                      @click="open(member)"
                    /><ActionButton
                      :icon="member.status === 'active' ? Pause : Play"
                      :label="member.status === 'active' ? t('dgSuspend') : t('dgReactivate')"
                      :disabled="busy"
                      @click="open(member, member.status === 'active' ? 'suspend' : 'reactivate')"
                    /><ActionButton
                      :icon="KeyRound"
                      :label="t('dgReset')"
                      :disabled="busy"
                      @click="open(member, 'reset')"
                    /><ActionButton
                      :icon="Archive"
                      :label="t('mgArchive')"
                      destructive
                      :disabled="busy"
                      @click="open(member, 'archive')"
                    />
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <EmptyState v-else :title="t('dgTitle')" :description="t('dgEmpty')" />
        <ServerPagination v-if="members.last_page > 1" :page="members" />
      </section>
      <p class="text-xs text-muted-foreground">
        {{ t('dgLimit').replace('{max}', number(limit)) }}
      </p>
    </div>

    <PreviewOverlay
      v-model:open="dialogOpen"
      :title="credentials ? t('dgCreated') : dialogTitle()"
      :description="t('dgCopy')"
    >
      <div
        v-if="credentials"
        class="space-y-3 rounded-xl border border-primary/30 bg-card p-4"
        role="status"
      >
        <p class="text-sm leading-relaxed">{{ t('dgTemporary') }}</p>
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
        <Button type="button" variant="outline" @click="dialogOpen = false">{{
          t('dgDismiss')
        }}</Button>
      </div>
      <form v-else class="space-y-4" @submit.prevent="save">
        <p v-if="failed" role="alert" class="text-sm text-destructive">{{ t('dgFailed') }}</p>
        <ul v-if="Object.keys(errors).length" class="text-sm text-destructive">
          <li v-for="(messages, field) in errors" :key="field">{{ messages[0] }}</li>
        </ul>
        <template v-if="operation !== 'reset'">
          <label v-if="operation === 'store'" class="block space-y-2 text-sm"
            ><span class="font-medium">{{ t('dgWorkspace') }}</span
            ><select v-model="form.workspace" class="field-input" required>
              <option value="" disabled>{{ t('dgChooseWorkspace') }}</option>
              <option v-for="w in workspaces" :key="w.id" :value="w.id">
                {{ w.name[locale] }}
              </option>
            </select></label
          >
          <p v-else class="text-sm text-muted-foreground">
            {{ t('dgWorkspace') }}: {{ selected?.workspace.name[locale] }}
          </p>
          <div class="grid gap-4 sm:grid-cols-2">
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
            /><FormField v-model="form.mobile" :label="t('wsPhone')" type="tel" />
          </div>
        </template>
        <template v-else>
          <p class="text-sm text-muted-foreground">
            {{ selected ? name(selected) : '' }} — {{ t('dgResetHint') }}
          </p>
          <FormField
            v-model="form.current_password"
            :label="t('mgPassword')"
            type="password"
            autocomplete="current-password"
            required
          />
        </template>
        <label class="flex items-start gap-2 text-sm leading-relaxed"
          ><input v-model="form.confirmed" type="checkbox" required class="mt-1" />{{
            t('dgConfirmation')
          }}</label
        >
        <div class="flex flex-wrap gap-2">
          <Button type="submit" :disabled="busy || !form.confirmed">{{ t('mgSave') }}</Button
          ><Button type="button" variant="outline" :disabled="busy" @click="dialogOpen = false">{{
            t('cancel')
          }}</Button>
        </div>
      </form>
    </PreviewOverlay>
    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="selected ? name(selected) : t('dgTitle')"
      :description="t('dgConfirmChange')"
      :destructive="operation === 'archive'"
      @confirm="save"
    />
  </DashboardLayout>
</template>
