<script setup lang="ts">
import DateField from '@/components/DateField.vue';
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { AttendanceSessionData } from '@/types/attendance';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  sessions: ServerPage<AttendanceSessionData>;
  date: string;
  base: string;
  timezone: string;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const day = ref(props.date);
function filter() {
  router.get(
    `${props.base}/attendance`,
    { date: day.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function dateTime(value: string) {
  return dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    timeZone: props.timezone,
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value));
}
</script>
<template>
  <Head :title="t('atTitle')" /><DashboardLayout
    active="attendance"
    :admin="management.admin"
    :title="t('atTitle')"
    ><div class="space-y-6">
      <PageHeader
        :title="t('atTitle')"
        :description="t('atCopy')"
        :eyebrow="management.name[locale]"
      />
      <FilterBar @apply="filter">
        <label class="space-y-2 text-sm"
          ><span class="block">{{ t('atDate') }}</span
          ><DateField v-model="day" type="date" class="field-input"
        /></label>
      </FilterBar>
      <section class="panel overflow-hidden">
        <EmptyState
          v-if="!sessions.data.length"
          :title="t('atEmptySessions')"
          :description="t('atWindow')"
        />
        <div v-else class="data-list">
          <article
            v-for="session in sessions.data"
            :key="session.id"
            class="data-row flex flex-wrap items-center justify-between gap-3"
          >
            <div>
              <Link :href="session.url" class="font-semibold text-primary-ink">{{
                session.title[locale]
              }}</Link>
              <p class="mt-2 text-sm text-muted-foreground">
                {{ session.group[locale] }} · {{ dateTime(session.starts_at) }}
              </p>
              <p class="mt-1 text-xs text-muted-foreground">
                {{ t(session.open ? 'atOpened' : 'atClosed') }}
              </p>
            </div>
            <Button as-child variant="outline"
              ><Link :href="`${session.url}/report`">{{ t('atReport') }}</Link></Button
            >
          </article>
        </div>
        <ServerPagination :page="sessions" />
      </section></div
  ></DashboardLayout>
</template>
