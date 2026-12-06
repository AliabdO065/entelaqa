<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Check, ArrowRight, RotateCcw } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { TaskAssignmentData, TaskProgress } from '@/types/tasks';
const props = defineProps<{ assignment: TaskAssignmentData; url: string }>();
const emit = defineEmits<{ saved: [] }>();
const { t } = usePreferences();
const current = ref(props.assignment);
const busy = ref(false),
  error = ref('');
const steps = ['todo', 'in_progress', 'done'] as const;
const index = computed(() => steps.indexOf(current.value.status));
watch(
  () => props.assignment,
  (value) => {
    if (value.id !== current.value.id || value.revision >= current.value.revision)
      current.value = value;
  },
);
async function save(status: TaskProgress) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    const payload = await examPost(`${props.url}/assignments/${current.value.id}/progress`, {
      status,
      expected_revision: current.value.revision,
    });
    if (!payload?.saved || !payload.assignment) throw new Error(t('tkSaveError'));
    current.value = payload.assignment;
    emit('saved');
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('tkSaveError');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="space-y-4" :aria-busy="busy">
    <ol class="grid grid-cols-3 gap-2" :aria-label="t('tkStatus')">
      <li
        v-for="(step, i) in steps"
        :key="step"
        :aria-current="i === index ? 'step' : undefined"
        class="flex min-w-0 items-center gap-2 rounded-xl border px-3 py-3 text-xs sm:text-sm"
        :class="
          i <= index
            ? 'border-primary/20 bg-primary/5 text-primary-ink'
            : 'border-border text-muted-foreground'
        "
      >
        <span
          class="grid size-6 shrink-0 place-items-center rounded-full"
          :class="
            i < index || current.status === 'done'
              ? 'bg-emerald-500 text-white'
              : 'border border-current'
          "
          ><Check v-if="i < index || current.status === 'done'" class="size-3.5" /><span
            v-else
            class="size-1.5 rounded-full bg-current"
        /></span>
        <span>{{
          t(step === 'todo' ? 'tkTodo' : step === 'in_progress' ? 'tkInProgress' : 'tkDone')
        }}</span>
      </li>
    </ol>
    <div class="flex flex-wrap items-center gap-3">
      <Button
        v-if="current.status !== 'done'"
        :disabled="busy"
        @click="save(current.status === 'todo' ? 'in_progress' : 'done')"
        ><ArrowRight class="size-4 rtl:rotate-180" />{{
          t(busy ? 'loading' : current.status === 'todo' ? 'xpStart' : 'xpFinish')
        }}</Button
      >
      <p
        v-else
        role="status"
        class="flex items-center gap-2 text-sm font-semibold text-emerald-700 dark:text-emerald-400"
      >
        <Check class="size-5" />{{ t('tkDone') }}
      </p>
      <Button
        v-if="current.status !== 'todo'"
        variant="ghost"
        :disabled="busy"
        @click="save('todo')"
        ><RotateCcw class="size-4" />{{ t('xpReopen') }}</Button
      >
    </div>
    <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
  </div>
</template>
