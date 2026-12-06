<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ArrowUpRight, BookOpen, Check } from '@lucide/vue';
import PreviewOverlay from './PreviewOverlay.vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import { Button } from '@/components/ui/button';
import { demoTasks } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import type { TaskRecord } from '@/types/workspace';
const props = withDefaults(defineProps<{ student?: boolean; groupId?: string }>(), {
  student: false,
  groupId: undefined,
});
const { t, locale, number } = usePreferences();
const { date, groupName } = useWorkspaceData();
const tasks = computed(() =>
  demoTasks.filter((task) => !props.student || task.groupId === props.groupId),
);
const selected = ref<TaskRecord | null>(null),
  open = ref(false),
  reviewed = ref(false),
  draft = ref(''),
  checked = ref<string[]>([]);
watch(open, () => {
  draft.value = '';
  reviewed.value = false;
});
</script>
<template>
  <section id="tasks" class="panel overflow-hidden">
    <div class="p-5 sm:p-6">
      <h2 class="font-semibold">{{ t(student ? 'yourTasks' : 'tasks') }}</h2>
      <p class="mt-1 text-xs text-muted-foreground">
        {{ t(student ? 'wsChecklistCopy' : 'wsPreviewOnly') }}
      </p>
    </div>
    <ul class="divide-y">
      <li
        v-for="task in tasks"
        :key="task.id"
        class="flex items-center gap-3 px-5 py-5 sm:gap-4 sm:px-6"
      >
        <label
          v-if="student"
          class="flex min-h-11 min-w-11 cursor-pointer items-center justify-center"
          ><input
            v-model="checked"
            :value="task.id"
            type="checkbox"
            class="size-5 accent-primary"
            :aria-label="`${t('wsLocalCheck')}: ${task.title[locale]}`" /></label
        ><span
          v-else
          class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary-ink"
          ><BookOpen class="size-5" aria-hidden="true"
        /></span>
        <div class="min-w-0 flex-1">
          <h3
            :class="[
              'text-sm font-medium',
              checked.includes(task.id) && 'text-muted-foreground line-through',
            ]"
          >
            {{ task.title[locale] }}
          </h3>
          <p class="mt-1 text-xs text-muted-foreground">
            {{ t('wsDue') }}: {{ date(task.dueAt) }} · {{ groupName(task.groupId) }}
          </p>
          <p v-if="!student" class="mt-2 text-xs text-primary-ink">
            {{ t('wsResponses') }}:
            <bdi class="numeric-value"
              >{{ number(task.submitted) }} / {{ number(task.assigned) }}</bdi
            >
          </p>
          <p
            v-if="checked.includes(task.id)"
            class="mt-2 flex items-center gap-1 text-xs text-success"
          >
            <Check class="size-3" />{{ t('wsLocalCheck') }}
          </p>
        </div>
        <WorkspaceStatus
          class="hidden sm:inline-flex"
          :status="task.completed ? 'completed' : 'upcoming'"
        /><button
          class="icon-button"
          :aria-label="`${t('wsTaskPreview')}: ${task.title[locale]}`"
          @click="
            selected = task;
            open = true;
          "
        >
          <ArrowUpRight class="size-4 rtl:-rotate-90" />
        </button>
      </li>
    </ul>
  </section>
  <PreviewOverlay v-model:open="open" :title="t('wsTaskPreview')" :description="t('wsNoTaskSent')"
    ><div v-if="selected" class="space-y-5">
      <h3 class="text-xl font-semibold">{{ selected.title[locale] }}</h3>
      <div class="rounded-xl bg-muted p-4">
        <p class="text-xs font-semibold text-primary-ink">{{ t('wsInstructions') }}</p>
        <p class="mt-2 text-sm leading-relaxed">{{ selected.instructions[locale] }}</p>
      </div>
      <FormStatePanel
        v-if="reviewed"
        kind="success"
        :title="t('wsPreviewChanges')"
        :description="t('wsNoTaskSent')"
      />
      <form v-else class="space-y-4" @submit.prevent="reviewed = true">
        <label class="block text-sm font-medium"
          >{{ t('wsDraftResponse')
          }}<textarea
            v-model="draft"
            class="field-input mt-2 min-h-32"
            maxlength="3000"
            required
          /></label
        ><Button type="submit">{{ t('wsTaskReview') }}</Button>
      </form>
    </div></PreviewOverlay
  >
</template>
