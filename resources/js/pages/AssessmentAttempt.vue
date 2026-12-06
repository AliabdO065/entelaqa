<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AssessmentShell from '@/components/management/AssessmentShell.vue';
import ExamQuestion from '@/components/management/ExamQuestion.vue';
import ExamStatus from '@/components/management/ExamStatus.vue';
import PageHeader from '@/components/PageHeader.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type {
  ExamData,
  ExamQuestion as Question,
  ExamAttempt,
  ExamAnswer,
} from '@/types/assessments';
import type { ManagementContext } from '@/types/management';
const props = defineProps<{
  exam: ExamData;
  attempt: ExamAttempt;
  staff: boolean;
  questions: Question[];
  answers: ExamAnswer[];
  serverNow: string;
  base: string;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const answers = ref<ExamAnswer[]>(
  props.questions.map((q) => ({
    ...(props.answers.find((a) => a.question_id === q.id) ?? {
      question_id: q.id!,
      question_option_id: null,
      answer_text: null,
    }),
  })),
);
const grades = ref(
  props.questions
    .filter((q) => q.type === 'short_answer')
    .map((q) => ({
      question_id: q.id!,
      mark: props.answers.find((a) => a.question_id === q.id)?.mark ?? '',
      feedback: props.answers.find((a) => a.question_id === q.id)?.feedback ?? '',
    })),
);
const revision = ref(props.attempt.revision),
  busy = ref(false),
  error = ref(''),
  notice = ref(''),
  confirm = ref(false),
  dirty = ref(false),
  tick = ref(0),
  finished = ref(props.attempt.status !== 'in_progress');
const baseline = performance.now(),
  server = Date.parse(props.serverNow);
const remaining = computed(() =>
  Math.max(0, Math.ceil((Date.parse(props.attempt.deadline_at) - server - tick.value) / 1000)),
);
const clock = computed(
  () =>
    `${Math.floor(remaining.value / 60)
      .toString()
      .padStart(2, '0')}:${(remaining.value % 60).toString().padStart(2, '0')}`,
);
const writable = computed(
  () => !props.staff && !finished.value && remaining.value > 0 && props.exam.available,
);
let debounce: ReturnType<typeof setTimeout> | undefined,
  change = 0,
  alive = true,
  expiring = false;
const timer = setInterval(() => {
  tick.value = performance.now() - baseline;
  if (!props.staff && !finished.value && remaining.value === 0 && !busy.value && !expiring) {
    expiring = true;
    void save(true);
  }
}, 1000);
watch(
  answers,
  () => {
    if (!writable.value) return;
    dirty.value = true;
    change++;
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(() => void save(), 900);
  },
  { deep: true },
);
async function save(submit = false) {
  if (busy.value || finished.value || props.staff) return;
  if (debounce) clearTimeout(debounce);
  busy.value = true;
  error.value = '';
  const current = change;
  try {
    const result = await examPost(`${props.attempt.url}/${submit ? 'submit' : 'save'}`, {
      expected_revision: revision.value,
      answers: answers.value.map(({ question_id, question_option_id, answer_text }) => ({
        question_id,
        question_option_id,
        answer_text,
      })),
      ...(submit ? { confirmed: true } : {}),
    });
    if (!alive) return;
    revision.value = result.revision;
    dirty.value = change !== current;
    finished.value = !!result.finished;
    notice.value = t(result.expired ? 'axTimeout' : 'axSaved');
    if (finished.value) {
      dirty.value = false;
      router.reload();
    } else if (dirty.value) debounce = setTimeout(() => void save(), 900);
  } catch (e) {
    if (alive) error.value = e instanceof Error && e.message ? e.message : t('axError');
    if (submit && remaining.value === 0)
      setTimeout(() => {
        expiring = false;
      }, 5000);
  } finally {
    busy.value = false;
  }
}
async function grade() {
  busy.value = true;
  error.value = '';
  try {
    await examPost(`${props.attempt.url}/grade`, {
      expected_revision: revision.value,
      grades: grades.value,
      confirmed: true,
    });
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('axError');
  } finally {
    busy.value = false;
  }
}
function reload() {
  router.reload();
}
function beforeUnload(e: BeforeUnloadEvent) {
  if (dirty.value || busy.value) {
    e.preventDefault();
    e.returnValue = '';
  }
}
window.addEventListener('beforeunload', beforeUnload);
const remove = router.on('before', () => {
  if ((dirty.value || busy.value) && !finished.value && !props.staff)
    return window.confirm(t('axLeave'));
});
onBeforeUnmount(() => {
  alive = false;
  clearInterval(timer);
  if (debounce) clearTimeout(debounce);
  window.removeEventListener('beforeunload', beforeUnload);
  remove();
  answers.value = [];
});
</script>
<template>
  <Head :title="exam.title[locale]" /><AssessmentShell
    :staff="staff"
    :management="management"
    :title="t('axTitle')"
    ><PageHeader
      :title="exam.title[locale]"
      :description="`${attempt.name[locale]} · ${t('axAttempts')} ${attempt.number}`"
      ><ExamStatus :status="attempt.status"
    /></PageHeader>
    <p v-if="error" role="alert" class="rounded-xl bg-danger-soft p-4 text-sm text-destructive">
      {{ error }}
    </p>
    <p v-if="notice" role="status" class="rounded-xl bg-success-soft p-4 text-sm text-success">
      {{ notice }}
    </p>
    <div
      v-if="!staff"
      class="sticky top-20 z-20 flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-4 shadow-card"
    >
      <p class="text-sm">
        {{ t('axDeadline') }}
        <strong dir="ltr" class="ms-2 font-mono text-lg tabular-nums">{{ clock }}</strong>
      </p>
      <p class="text-xs text-muted-foreground">
        {{ t(busy ? 'axSaving' : dirty ? 'axUnsaved' : 'axSaved') }}
      </p>
      <Button variant="outline" :disabled="busy" @click="reload">{{ t('axReload') }}</Button>
    </div>
    <p class="whitespace-pre-wrap text-sm leading-relaxed">{{ exam.instructions[locale] }}</p>
    <p
      v-if="!staff"
      class="rounded-xl bg-primary-soft p-4 text-sm leading-relaxed text-primary-ink"
    >
      {{ t(writable ? 'axAutosave' : remaining === 0 ? 'axTimeout' : 'axReadOnly') }}
    </p>
    <div class="space-y-5">
      <template v-for="(question, index) in questions" :key="question.id"
        ><ExamQuestion
          v-model:answer="answers[index]"
          :question="question"
          :index="index"
          :readonly="!writable"
          :show-key="staff" />
        <section
          v-if="staff && question.type === 'short_answer' && attempt.submitted_at"
          class="panel grid gap-4 p-5 sm:grid-cols-2"
        >
          <label class="space-y-2 text-sm"
            ><span>{{ t('axMark') }} / {{ question.maximum_mark }}</span
            ><input
              v-model="grades.find((g) => g.question_id === question.id)!.mark"
              inputmode="decimal"
              class="field-input"
              dir="ltr"
              required /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('axFeedback') }}</span
            ><textarea
              v-model="grades.find((g) => g.question_id === question.id)!.feedback"
              maxlength="2000"
              class="field-input"
            />
          </label></section
      ></template>
    </div>
    <div
      v-if="writable"
      class="sticky bottom-3 z-20 flex flex-wrap gap-3 rounded-2xl border bg-card p-4 shadow-card"
    >
      <Button variant="outline" :disabled="busy" @click="save()">{{ t('axSaveAnswers') }}</Button
      ><Button :disabled="busy" @click="confirm = true">{{ t('axSubmit') }}</Button>
    </div>
    <Button
      v-if="staff && attempt.submitted_at && grades.length && exam.status !== 'archived'"
      :disabled="busy"
      @click="grade"
      >{{ t(busy ? 'loading' : 'axFinishReview') }}</Button
    ><ConfirmDialog
      v-model:open="confirm"
      :title="t('axSubmit')"
      :description="t('axSubmitCopy')"
      @confirm="save(true)"
  /></AssessmentShell>
</template>
