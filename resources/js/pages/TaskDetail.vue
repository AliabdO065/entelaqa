<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { Pencil } from '@lucide/vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import TaskShell from '@/components/management/TaskShell.vue';
import TaskBadge from '@/components/management/TaskBadge.vue';
import TaskProgressControl from '@/components/management/TaskProgressControl.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { TaskData, TaskAssignmentData, TaskProgress } from '@/types/tasks';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  task: TaskData;
  assignments: ServerPage<TaskAssignmentData>;
  counts: Partial<Record<TaskProgress, number>> | null;
  staff: boolean;
  canManage: boolean;
  base: string;
  management: ManagementContext;
  filters: { status?: string };
}>();
const { t, locale } = usePreferences();
const confirm = ref(false),
  operation = ref('publish'),
  busy = ref(false),
  error = ref(''),
  filter = ref(props.filters.status ?? ''),
  historyOpen = ref(false),
  historyBusy = ref(false),
  history = ref<
    { revision: number; previous_status: TaskProgress; status: TaskProgress; occurred_at: string }[]
  >([]),
  next = ref<string | null>(null);
function date(value: string | null) {
  return value
    ? dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
      }).format(new Date(value))
    : t('tkNoDue');
}
function ask(op: string) {
  operation.value = op;
  confirm.value = true;
}
async function act() {
  busy.value = true;
  error.value = '';
  try {
    await examPost(`${props.task.url}/${operation.value}`, { confirmed: true });
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('tkSaveError');
  } finally {
    busy.value = false;
  }
}
async function loadHistory(url: string, reset = false) {
  if (reset) {
    history.value = [];
    historyOpen.value = true;
  }
  historyBusy.value = true;
  error.value = '';
  try {
    const r = await fetch(url, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    if (!r.ok) throw new Error();
    const data = await r.json();
    history.value.push(...data.changes.data);
    next.value = data.changes.next_page_url;
  } catch {
    error.value = t('tkSaveError');
  } finally {
    historyBusy.value = false;
  }
}
function apply() {
  router.get(
    props.task.url,
    { status: filter.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
</script>
<template>
  <Head :title="task.title[locale]" /><TaskShell
    :staff="staff"
    :management="management"
    :title="t('tkTitle')"
    ><PageHeader :title="task.title[locale]" :description="t('tkAssignmentCopy')"
      ><div v-if="canManage" class="flex flex-wrap gap-2">
        <Button as-child variant="outline"
          ><Link :href="`${base}/tasks/create`">{{ t('tkAdditional') }}</Link></Button
        ><template v-if="task.status === 'draft'"
          ><Button as-child variant="ghost" size="icon"
            ><Link :href="`${task.url}/edit`" :aria-label="t('tkEdit')" :title="t('tkEdit')"
              ><Pencil class="size-4" /></Link></Button
          ><Button :disabled="busy" @click="ask('publish')">{{ t('tkPublish') }}</Button></template
        ><Button
          v-if="task.status !== 'archived'"
          variant="outline"
          :disabled="busy"
          @click="ask('archive')"
          >{{ t('tkArchive') }}</Button
        >
      </div></PageHeader
    >
    <p v-if="error" role="alert" class="rounded-xl bg-danger-soft p-4 text-sm text-destructive">
      {{ error }}
    </p>
    <section class="panel space-y-5 p-5 sm:p-7">
      <div class="flex flex-wrap gap-2">
        <TaskBadge :value="task.status" /><TaskBadge :value="task.priority" />
      </div>
      <p class="text-sm text-muted-foreground">{{ t('tkDue') }} · {{ date(task.due_at) }}</p>
      <p class="whitespace-pre-wrap text-sm leading-relaxed">{{ task.description[locale] }}</p>
      <p
        v-if="task.instructions[locale]"
        class="whitespace-pre-wrap rounded-xl bg-primary-soft p-4 text-sm leading-relaxed text-primary-ink"
      >
        {{ task.instructions[locale] }}
      </p>
    </section>
    <section class="panel overflow-hidden">
      <div class="border-b p-5">
        <h2 class="text-lg font-semibold">{{ t(staff ? 'tkAssignments' : 'tkCompletion') }}</h2>
        <div v-if="counts" class="mt-4 flex flex-wrap gap-3 text-sm">
          <span>{{ t('tkTodo') }}: {{ counts.todo ?? 0 }}</span
          ><span>{{ t('tkInProgress') }}: {{ counts.in_progress ?? 0 }}</span
          ><span>{{ t('tkDone') }}: {{ counts.done ?? 0 }}</span>
        </div>
        <FilterBar v-if="staff" @apply="apply">
          <label class="space-y-2 text-sm"
            ><span>{{ t('tkStatus') }}</span
            ><select v-model="filter" :aria-label="t('tkStatus')" class="field-input">
              <option value="">{{ t('tkAll') }}</option>
              <option value="todo">{{ t('tkTodo') }}</option>
              <option value="in_progress">{{ t('tkInProgress') }}</option>
              <option value="done">{{ t('tkDone') }}</option>
            </select></label
          >
        </FilterBar>
      </div>
      <EmptyState
        v-if="!assignments.data.length"
        :title="t('tkEmpty')"
        :description="t('tkEmptyCopy')"
      />
      <div v-else class="divide-y">
        <article
          v-for="assignment in assignments.data"
          :key="assignment.id"
          class="space-y-4 p-5 sm:p-6"
        >
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p v-if="assignment.name" class="font-medium">{{ assignment.name[locale] }}</p>
            <TaskBadge :value="assignment.status" /><span
              v-if="assignment.revoked"
              class="text-xs text-muted-foreground"
              >{{ t('tkRevoked') }}</span
            ><Button
              variant="ghost"
              @click="loadHistory(`${task.url}/assignments/${assignment.id}/history`, true)"
              >{{ t('tkHistory') }}</Button
            >
          </div>
          <TaskProgressControl
            v-if="!staff"
            :assignment="assignment"
            :url="task.url"
            @saved="router.reload()"
          />
          <p v-if="assignment.completed_at" class="text-xs text-muted-foreground">
            {{ t('tkDone') }} · {{ date(assignment.completed_at) }}
          </p>
        </article>
      </div>
      <ServerPagination :page="assignments" />
    </section>
    <ConfirmDialog
      v-model:open="confirm"
      :title="t(operation === 'publish' ? 'tkPublish' : 'tkArchive')"
      :description="t('tkConfirm')"
      @confirm="act"
    /><PreviewOverlay
      v-model:open="historyOpen"
      :title="t('tkHistory')"
      :description="task.title[locale]"
      ><LoadingSkeleton v-if="historyBusy" />
      <p v-if="!historyBusy && !history.length" class="text-sm text-muted-foreground">
        {{ t('tkHistoryEmpty') }}
      </p>
      <ol class="space-y-3">
        <li
          v-for="change in history"
          :key="change.revision"
          class="space-y-3 rounded-xl border p-4"
        >
          <div class="flex flex-wrap items-center gap-2">
            <TaskBadge :value="change.previous_status" /><span aria-hidden="true">→</span
            ><TaskBadge :value="change.status" />
          </div>
          <p class="text-xs text-muted-foreground">{{ date(change.occurred_at) }}</p>
        </li>
      </ol>
      <Button
        v-if="next"
        variant="outline"
        :disabled="historyBusy"
        class="mt-4"
        @click="loadHistory(next)"
        >{{ t('next') }}</Button
      ></PreviewOverlay
    ></TaskShell
  >
</template>
