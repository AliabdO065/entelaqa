<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Users, BookOpen } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import EmptyState from '@/components/EmptyState.vue';
import TeacherDialog from '@/components/workspace/TeacherDialog.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import StaffOverview from '@/components/management/StaffOverview.vue';
import TeacherOverview from '@/components/management/TeacherOverview.vue';
import type { StaffDashboard } from '@/types/audit';
import { usePreferences } from '@/composables/usePreferences';
import type {
  ManagedWorkspace,
  ManagedRecord,
  ManagementContext,
  ServerPage,
} from '@/types/management';
const props = defineProps<{
  workspace: ManagedWorkspace;
  management: ManagementContext;
  section: string;
  records: ServerPage<ManagedRecord> | null;
  counts: Record<string, number>;
  summary: StaffDashboard | null;
  timezone: string;
  publicProfileUrl?: string;
}>();
const { t, locale, number } = usePreferences();
const edit = ref(false);
const sections = [
  { key: 'students', label: 'students' },
  { key: 'groups', label: 'groups' },
  { key: 'sessions', label: 'mgSessions' },
  { key: 'assessments', label: 'mgAssessments' },
  { key: 'grades', label: 'grades' },
  { key: 'tasks', label: 'tasks' },
] as const;
function href(section: string) {
  return props.management.admin
    ? `/admin/tenants/${props.workspace.id}/manage/${section}`
    : `${props.management.base}/${section === 'assessments' ? 'exams' : section}`;
}
</script>
<template>
  <Head :title="workspace[locale === 'ar' ? 'name_ar' : 'name_en']" /><DashboardLayout
    :admin="management.admin"
    :active="management.admin ? 'teachers' : section"
    :title="t('mgOverview')"
    ><div class="space-y-7">
      <p
        v-if="management.admin"
        class="rounded-xl border border-primary/20 bg-primary-soft p-4 text-sm text-primary-ink"
      >
        {{ t('mgAdminContext') }} · {{ t('mgNoImpersonation') }}
      </p>
      <TeacherOverview
        v-if="!management.admin && section === 'overview'"
        :workspace="workspace"
        :counts="counts"
        :summary="summary"
        :base="management.base"
        :public-profile-url="publicProfileUrl"
        :timezone="timezone"
      />
      <template v-else
        ><PageHeader
          :title="workspace[locale === 'ar' ? 'name_ar' : 'name_en']"
          :description="`/${workspace.slug}`"
          ><Button v-if="management.admin" as-child variant="outline"
            ><Link :href="`/admin/tenants/${workspace.id}/finance`">{{
              t('fnTitle')
            }}</Link></Button
          ><Button v-if="management.admin" as-child variant="outline"
            ><Link :href="`/admin/tenants/${workspace.id}/resources`">{{
              t('lrTitle')
            }}</Link></Button
          ><Button v-if="management.admin" as-child variant="outline"
            ><Link :href="`/admin/tenants/${workspace.id}/teachers`">{{
              t('tmTitle')
            }}</Link></Button
          ><Button v-if="management.admin && !workspace.archived" @click="edit = true">{{
            t('mgEdit')
          }}</Button
          ><Button v-else-if="!management.admin" as-child
            ><Link :href="`${management.base}/portfolio/settings`">{{ t('pfTitle') }}</Link></Button
          ><Button
            v-if="workspace.published && workspace.status === 'active'"
            as-child
            variant="outline"
            ><Link :href="`/${workspace.slug}`">{{ t('mgViewPublic') }}</Link></Button
          ></PageHeader
        >
        <p v-if="workspace.archived" class="rounded-xl border p-4 text-sm">
          {{ t('mgArchivedCopy') }}
        </p>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-3">
          <StatCard
            v-for="entry in sections"
            :key="entry.key"
            compact
            :label="t(entry.label)"
            :value="number(counts[entry.key] ?? 0)"
            :hint="workspace[locale === 'ar' ? 'name_ar' : 'name_en']"
            :icon="entry.key === 'students' ? Users : BookOpen"
          />
        </div>
        <nav class="flex flex-wrap gap-2" :aria-label="t('navigation')">
          <Button as-child variant="outline"
            ><Link
              view-transition
              preserve-scroll
              :href="
                management.admin
                  ? `/admin/tenants/${workspace.id}/community`
                  : `${management.base}/community`
              "
              >{{ t('community') }}</Link
            ></Button
          >
          <Button as-child variant="outline">
            <Link
              view-transition
              preserve-scroll
              :href="
                management.admin
                  ? `/admin/tenants/${workspace.id}/contact`
                  : `${management.base}/contact`
              "
              >{{ t('ctTitle') }}</Link
            >
          </Button>
          <Button as-child variant="outline"
            ><Link
              view-transition
              preserve-scroll
              :href="
                management.admin
                  ? `/admin/tenants/${workspace.id}/academics`
                  : `${management.base}/academics`
              "
              >{{ t('acCatalog') }}</Link
            ></Button
          >
          <Button
            v-for="entry in sections"
            :key="entry.key"
            as-child
            :variant="section === entry.key ? 'default' : 'outline'"
            ><Link view-transition preserve-scroll :href="href(entry.key)">{{
              t(entry.label)
            }}</Link></Button
          >
        </nav>
        <StaffOverview v-if="summary" :summary="summary" :timezone="timezone" />
      </template>
      <section v-if="records" class="panel overflow-hidden">
        <ul v-if="records.data.length" class="divide-y">
          <li
            v-for="record in records.data"
            :key="record.id"
            class="flex items-center justify-between gap-4 p-5"
          >
            <Link v-if="record.url" :href="record.url" class="font-medium text-primary-ink">{{
              record.name[locale]
            }}</Link
            ><span v-else>{{ record.name[locale] }}</span
            ><span v-if="record.value" class="font-semibold" dir="ltr">{{ record.value }}</span>
          </li>
        </ul>
        <EmptyState v-else :title="t('mgEmpty')" :description="t('mgEmptyCopy')" /><ServerPagination
          :page="records"
        />
      </section>
      <TeacherDialog v-if="management.admin" v-model:open="edit" live :workspace="workspace" /></div
  ></DashboardLayout>
</template>
