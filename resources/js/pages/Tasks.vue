<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import TaskShell from '@/components/management/TaskShell.vue';
import TaskBadge from '@/components/management/TaskBadge.vue';
import ProgressBar from '@/components/management/ProgressBar.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { TaskData } from '@/types/tasks';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  tasks: ServerPage<TaskData>;
  staff: boolean;
  canManage: boolean;
  filters: { search?: string; status?: string };
  base: string;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const search = ref(props.filters.search ?? ''),
  status = ref(props.filters.status ?? '');
function filter() {
  router.get(
    `${props.base}/tasks`,
    { search: search.value, status: status.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function date(v: string | null) {
  return v
    ? dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
      }).format(new Date(v))
    : t('tkNoDue');
}
</script>
<template>
  <Head :title="t('tkTitle')" /><TaskShell
    :staff="staff"
    :management="management"
    :title="t('tkTitle')"
    ><PageHeader :title="t('tkTitle')" :description="t(staff ? 'tkAssignmentCopy' : 'tkEmptyCopy')"
      ><Button v-if="canManage" as-child
        ><Link :href="`${base}/tasks/create`">{{ t('tkCreate') }}</Link></Button
      ></PageHeader
    >
    <FilterBar @apply="filter">
      <label class="min-w-0 flex-1 space-y-2 text-sm"
        ><span>{{ t('tkSearch') }}</span
        ><input v-model="search" type="search" maxlength="100" class="field-input" /></label
      ><label class="space-y-2 text-sm"
        ><span>{{ t('filterStatus') }}</span
        ><select v-model="status" class="field-input">
          <option value="">{{ t('tkAll') }}</option>
          <template v-if="staff"
            ><option value="draft">{{ t('tkDraft') }}</option>
            <option value="published">{{ t('tkPublished') }}</option>
            <option value="archived">{{ t('tkArchived') }}</option></template
          ><template v-else
            ><option value="todo">{{ t('tkTodo') }}</option>
            <option value="in_progress">{{ t('tkInProgress') }}</option>
            <option value="done">{{ t('tkDone') }}</option></template
          >
        </select></label
      >
    </FilterBar>
    <EmptyState v-if="!tasks.data.length" :title="t('tkEmpty')" :description="t('tkEmptyCopy')" />
    <div v-else class="grid gap-4 md:grid-cols-2">
      <article v-for="task in tasks.data" :key="task.id" class="panel space-y-4 p-5 sm:p-6">
        <div class="flex flex-wrap gap-2">
          <TaskBadge :value="staff ? task.status : (task.assignment?.status ?? 'todo')" /><TaskBadge
            :value="task.priority"
          />
        </div>
        <h2 class="text-xl font-semibold">
          <Link :href="task.url" class="hover:text-primary-ink">{{ task.title[locale] }}</Link>
        </h2>
        <p class="line-clamp-2 whitespace-pre-wrap text-sm leading-relaxed text-muted-foreground">
          {{ task.description[locale] || task.instructions[locale] }}
        </p>
        <p class="text-xs text-muted-foreground">{{ t('tkDue') }} · {{ date(task.due_at) }}</p>
        <div v-if="staff" class="space-y-2">
          <div class="flex justify-between text-xs">
            <span>{{ t('tkCompletion') }}</span
            ><span>{{ task.done }} / {{ task.total }}</span>
          </div>
          <ProgressBar :value="task.done ?? 0" :max="task.total ?? 0" :label="t('tkCompletion')" />
        </div>
        <Button as-child variant="outline"
          ><Link :href="task.url">{{ t('tkView') }}</Link></Button
        >
      </article>
    </div>
    <ServerPagination :page="tasks"
  /></TaskShell>
</template>
