<script setup lang="ts">
import FilterBar from '@/components/FilterBar.vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AssessmentShell from '@/components/management/AssessmentShell.vue';
import ExamStatus from '@/components/management/ExamStatus.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { ExamData } from '@/types/assessments';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  exams: ServerPage<ExamData>;
  staff: boolean;
  base: string;
  management: ManagementContext;
  filters: { search?: string; mode?: string };
  grades: boolean;
}>();
const { t, locale } = usePreferences();
const search = ref(props.filters.search ?? ''),
  mode = ref(props.filters.mode ?? '');
function filter() {
  router.get(
    props.grades ? `${props.base}/grades` : `${props.base}/exams`,
    { search: search.value, mode: mode.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
</script>
<template>
  <Head :title="t(grades ? 'grades' : 'axTitle')" /><AssessmentShell
    :staff="staff"
    :management="management"
    :title="t('axTitle')"
    ><PageHeader :title="t(grades ? 'grades' : 'axTitle')" :description="t('axBest')"
      ><Button v-if="staff" as-child
        ><Link :href="`${base}/exams/create`">{{ t('axCreate') }}</Link></Button
      ></PageHeader
    >
    <FilterBar @apply="filter">
      <label class="min-w-0 flex-1 space-y-2 text-sm"
        ><span>{{ t('axSearch') }}</span
        ><input v-model="search" type="search" maxlength="100" class="field-input" /></label
      ><label class="space-y-2 text-sm"
        ><span>{{ t('axMode') }}</span
        ><select v-model="mode" class="field-input">
          <option value="">{{ t('axAll') }}</option>
          <option value="online">{{ t('axOnline') }}</option>
          <option value="manual">{{ t('axManual') }}</option>
        </select></label
      >
    </FilterBar>
    <EmptyState v-if="!exams.data.length" :title="t('axEmpty')" :description="t('axEmptyCopy')" />
    <div v-else class="grid gap-4 md:grid-cols-2">
      <article v-for="exam in exams.data" :key="exam.id" class="panel flex flex-col gap-4 p-5">
        <div class="flex flex-wrap justify-between gap-2">
          <span class="text-xs text-muted-foreground"
            >{{ t(exam.mode === 'online' ? 'axOnline' : 'axManual') }} · {{ t('axVersion') }}
            {{ exam.version }}</span
          ><ExamStatus :status="exam.status" />
        </div>
        <h2 class="text-xl font-semibold">
          <Link :href="exam.url" class="hover:text-primary-ink">{{ exam.title[locale] }}</Link>
        </h2>
        <p class="text-sm text-muted-foreground">
          {{ t('axMaximum') }}: {{ exam.maximum_mark
          }}<template v-if="exam.mode === 'online'">
            · {{ t('axDuration') }}: {{ exam.duration_minutes }}</template
          >
        </p>
        <p class="text-xs text-muted-foreground">
          {{ t(exam.results_published ? 'axPublished' : 'axHiddenLabel') }} · {{ t('axResults') }}
        </p>
        <Button as-child variant="outline" class="self-start"
          ><Link :href="exam.url">{{ t(staff ? 'axPreview' : 'axContinue') }}</Link></Button
        >
      </article>
    </div>
    <ServerPagination :page="exams"
  /></AssessmentShell>
</template>
