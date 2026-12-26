<script setup lang="ts">
import SortHeading from '@/components/SortHeading.vue';
import { useTableSort } from '@/composables/useTableSort';
import FilterBar from '@/components/FilterBar.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
  Users,
  Layers,
  GraduationCap,
  Plus,
  Pencil,
  Archive,
  ArchiveRestore,
  Pause,
  Play,
  Settings2,
  WalletCards,
  Trash2,
  ShieldCheck,
} from '@lucide/vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import { useForm } from '@inertiajs/vue3';
import ActionButton from '@/components/ActionButton.vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import EmptyState from '@/components/EmptyState.vue';
import TeacherDialog from '@/components/workspace/TeacherDialog.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagedWorkspace, ManagementContext, ServerPage } from '@/types/management';
import StaffOverview from '@/components/management/StaffOverview.vue';
import type { StaffDashboard } from '@/types/audit';
const { ordering } = useTableSort();
const props = defineProps<{
  workspaces: ServerPage<ManagedWorkspace>;
  filters: { search: string; status: string; search_by?: string };
  metrics: { total: number; active: number; suspended: number; students: number };
  management: ManagementContext;
  section: string;
  summary: StaffDashboard | null;
}>();
const { t, locale, number } = usePreferences();
const page = usePage<{ errors: Record<string, string> }>();
const search = ref(props.filters.search),
  searchBy = ref('all'),
  status = ref(props.filters.status),
  open = ref(false),
  selected = ref<ManagedWorkspace | null>(null);
const confirmation = ref(false),
  pending = ref<{ id: number; action: string } | null>(null);
function edit(workspace: ManagedWorkspace | null) {
  selected.value = workspace;
  open.value = true;
}
function filter() {
  router.get(
    '/admin/teachers',
    { search: search.value, status: status.value, search_by: searchBy.value, ...ordering() },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function ask(workspace: ManagedWorkspace, action: string) {
  pending.value = { id: workspace.id, action };
  confirmation.value = true;
}
const purgeOpen = ref(false),
  purgeTarget = ref<ManagedWorkspace | null>(null);
const purgeForm = useForm({ current_password: '', confirm_slug: '', confirmed: false });
const purgeActionError = computed(() => (purgeForm.errors as Record<string, string>).action);
function askPurge(workspace: ManagedWorkspace) {
  purgeTarget.value = workspace;
  purgeForm.reset();
  purgeForm.clearErrors();
  purgeOpen.value = true;
}
function purge() {
  if (!purgeTarget.value) return;
  purgeForm.post(`/admin/tenants/${purgeTarget.value.id}/purge`, {
    preserveScroll: true,
    onSuccess: () => (purgeOpen.value = false),
    onFinish: () => purgeForm.reset('current_password'),
  });
}
function change() {
  if (pending.value)
    router.post(
      `/admin/tenants/${pending.value.id}/lifecycle`,
      { action: pending.value.action },
      { preserveScroll: true },
    );
  pending.value = null;
}
</script>
<template>
  <Head :title="t(section === 'overview' ? 'auditPlatformTitle' : 'mgTeachers')" /><DashboardLayout
    admin
    :active="section"
    :title="t(section === 'overview' ? 'auditPlatformTitle' : 'mgTeachers')"
    ><div class="space-y-7">
      <PageHeader
        :eyebrow="t('wsPlatform')"
        :title="t(section === 'overview' ? 'auditPlatformTitle' : 'mgTeachers')"
        :description="t(section === 'overview' ? 'auditPlatformCopy' : 'mgCopy')"
        ><div class="flex flex-wrap gap-2">
          <Button v-if="section !== 'overview'" as-child variant="outline"
            ><Link href="/admin/managers"
              ><ShieldCheck class="size-4" />{{ t('dgAll') }}</Link
            ></Button
          ><Button @click="edit(null)"><Plus class="size-4" />{{ t('mgCreate') }}</Button>
        </div></PageHeader
      >
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard
          :label="t('mgWorkspaceCount')"
          :value="number(metrics.total)"
          :hint="t('auditAllWorkspaces')"
          :icon="Layers"
        /><StatCard
          :label="t('mgActive')"
          :value="number(metrics.active)"
          :hint="t('mgWorkspaceCount')"
          :icon="Users"
          tone="success"
        /><StatCard
          :label="t('mgSuspended')"
          :value="number(metrics.suspended)"
          :hint="t('mgWorkspaceCount')"
          :icon="Users"
          tone="warning"
        /><StatCard
          :label="t('mgStudentCount')"
          :value="number(metrics.students)"
          :hint="t('auditAllWorkspaces')"
          :icon="GraduationCap"
          tone="neutral"
        />
      </div>
      <nav v-if="section === 'overview'" class="flex flex-wrap gap-3" :aria-label="t('auditQuick')">
        <Button as-child variant="outline"
          ><Link view-transition preserve-scroll href="/admin/teachers">{{
            t('mgTeachers')
          }}</Link></Button
        >
        <Button as-child variant="outline"
          ><Link view-transition preserve-scroll href="/admin/students">{{
            t('students')
          }}</Link></Button
        >
        <Button as-child variant="outline"
          ><Link view-transition preserve-scroll href="/admin/contact">{{
            t('ctTitle')
          }}</Link></Button
        >
      </nav>
      <StaffOverview v-if="summary" :summary="summary" />
      <p
        v-if="Object.keys(page.props.errors).length"
        role="alert"
        class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
      >
        {{ Object.values(page.props.errors).join(' ') }}
      </p>
      <section class="panel overflow-hidden">
        <FilterBar @apply="filter">
          <label class="min-w-0 grow sm:basis-56"
            ><span class="sr-only">{{ t('mgSearch') }}</span
            ><input
              v-model="search"
              :dir="searchBy === 'all' ? undefined : 'ltr'"
              type="search"
              class="field-input"
              :placeholder="t('mgSearch')"
              maxlength="100" /></label
          ><label
            ><span class="sr-only">{{ t('mgStatus') }}</span
            ><select v-model="status" class="field-input">
              <option value="">{{ t('mgAll') }}</option>
              <option value="active">{{ t('mgActive') }}</option>
              <option value="suspended">{{ t('mgSuspended') }}</option>
              <option value="archived">{{ t('mgArchived') }}</option>
            </select></label
          >
        </FilterBar>
        <div v-if="workspaces.data.length" class="overflow-x-auto">
          <table class="data-table">
            <caption class="sr-only">
              {{
                t('mgTeachers')
              }}
            </caption>
            <thead class="bg-background text-xs text-muted-foreground">
              <tr>
                <th class="p-4 text-start"><SortHeading column="owner" :label="t('wsOwner')" /></th>
                <th class="p-4 text-start">
                  <SortHeading column="name" :label="t('wsWorkspace')" />
                </th>
                <th class="p-4 text-start">
                  <SortHeading column="status" :label="t('mgStatus')" />
                </th>
                <th class="p-4 text-start">
                  <SortHeading column="students" :label="t('students')" />
                </th>
                <th class="p-4 text-start">{{ t('stActions') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="workspace in workspaces.data"
                :key="workspace.id"
                class="border-t hover:bg-muted/40"
              >
                <td class="min-w-40 p-4">
                  <p class="font-semibold">
                    {{ workspace.owner?.[locale === 'ar' ? 'name_ar' : 'name_en'] }}
                  </p>
                  <p class="mt-1 text-xs text-muted-foreground" dir="ltr">
                    {{ workspace.owner?.mobile }}
                  </p>
                  <p class="mt-1 break-all text-xs text-muted-foreground" dir="ltr">
                    {{ workspace.owner?.username }}
                  </p>
                </td>
                <td class="min-w-40 p-4">
                  <Link :href="`/admin/tenants/${workspace.id}`" class="text-primary-ink">{{
                    workspace[locale === 'ar' ? 'name_ar' : 'name_en']
                  }}</Link>
                  <p class="mt-1 text-xs text-muted-foreground" dir="ltr">/{{ workspace.slug }}</p>
                </td>
                <td class="p-4">
                  <span class="rounded-lg bg-background px-3 py-1 text-xs">{{
                    t(
                      workspace.status === 'active'
                        ? 'mgActive'
                        : workspace.status === 'suspended'
                          ? 'mgSuspended'
                          : 'mgArchived',
                    )
                  }}</span>
                </td>
                <td class="p-4">
                  <p>{{ number(workspace.students_count) }}</p>
                  <p class="mt-1 text-xs text-muted-foreground">
                    {{ number(workspace.groups_count) }} {{ t('groups') }}
                  </p>
                </td>
                <td class="p-4">
                  <div class="flex flex-wrap gap-2">
                    <Button as-child size="icon" variant="ghost"
                      ><Link
                        :href="`/admin/tenants/${workspace.id}`"
                        :aria-label="t('mgManage')"
                        :title="t('mgManage')"
                        ><Settings2 class="size-4" /></Link></Button
                    ><Button as-child size="icon" variant="ghost"
                      ><Link
                        :href="`/admin/tenants/${workspace.id}/finance`"
                        :aria-label="t('fnTitle')"
                        :title="t('fnTitle')"
                        ><WalletCards class="size-4" /></Link></Button
                    ><Button as-child size="icon" variant="ghost"
                      ><Link
                        :href="`/admin/managers?workspace=${workspace.id}`"
                        :aria-label="t('dgTitle')"
                        :title="t('dgTitle')"
                        ><ShieldCheck class="size-4" /></Link></Button
                    ><ActionButton
                      v-if="!workspace.archived"
                      :icon="Pencil"
                      :label="t('mgEdit')"
                      @click="edit(workspace)"
                    /><ActionButton
                      v-if="!workspace.archived"
                      :icon="workspace.status === 'active' ? Pause : Play"
                      :label="t(workspace.status === 'active' ? 'mgSuspend' : 'mgReactivate')"
                      @click="
                        ask(workspace, workspace.status === 'active' ? 'suspend' : 'reactivate')
                      "
                    /><ActionButton
                      :icon="workspace.archived ? ArchiveRestore : Archive"
                      :label="t(workspace.archived ? 'mgRestore' : 'mgArchive')"
                      :destructive="!workspace.archived"
                      @click="ask(workspace, workspace.archived ? 'restore' : 'archive')"
                    /><ActionButton
                      v-if="workspace.archived"
                      :icon="Trash2"
                      :label="t('mgPurge')"
                      destructive
                      @click="askPurge(workspace)"
                    />
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <EmptyState v-else :title="t('mgEmpty')" :description="t('mgEmptyCopy')" />
        <ServerPagination :page="workspaces" />
      </section>
      <TeacherDialog v-model:open="open" live :workspace="selected" />
      <ConfirmDialog
        v-model:open="confirmation"
        :title="t('mgConfirm')"
        :description="t('mgConfirmCopy')"
        destructive
        @confirm="change"
      />
      <PreviewOverlay
        v-model:open="purgeOpen"
        :title="t('mgPurge')"
        :description="t('mgPurgeCopy')"
      >
        <form class="space-y-4" @submit.prevent="purge">
          <p class="rounded-xl bg-danger-soft p-3 text-sm text-destructive">
            {{ purgeTarget?.[locale === 'ar' ? 'name_ar' : 'name_en'] }} ·
            <bdi dir="ltr">/{{ purgeTarget?.slug }}</bdi>
          </p>
          <FormField
            v-model="purgeForm.confirm_slug"
            :label="t('mgPurgeSlug')"
            input-dir="ltr"
            autocomplete="off"
            required
            :error="purgeForm.errors.confirm_slug"
          />
          <FormField
            v-model="purgeForm.current_password"
            :label="t('mgPurgePassword')"
            type="password"
            autocomplete="current-password"
            required
            :error="purgeForm.errors.current_password"
          />
          <p v-if="purgeActionError" role="alert" class="text-sm text-destructive">
            {{ purgeActionError }}
          </p>
          <label class="flex items-start gap-2 text-sm leading-relaxed"
            ><input v-model="purgeForm.confirmed" type="checkbox" required class="mt-1" />{{
              t('stDeleteConfirm')
            }}</label
          >
          <Button
            type="submit"
            variant="destructive"
            :disabled="
              purgeForm.processing ||
              !purgeForm.confirmed ||
              purgeForm.confirm_slug !== purgeTarget?.slug
            "
            >{{ t('mgPurge') }}</Button
          >
        </form>
      </PreviewOverlay>
    </div></DashboardLayout
  >
</template>
