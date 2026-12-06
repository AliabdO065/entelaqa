<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { Pencil } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AssessmentShell from '@/components/management/AssessmentShell.vue';
import ExamQuestion from '@/components/management/ExamQuestion.vue';
import ExamStatus from '@/components/management/ExamStatus.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type {
  ExamData,
  ExamQuestion as Question,
  ExamAttempt,
  ExamResult,
  ExamPerson,
} from '@/types/assessments';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  exam: ExamData;
  staff: boolean;
  questions: Question[];
  attempts: ServerPage<ExamAttempt>;
  results: ServerPage<ExamResult> | null;
  recipients: ServerPage<ExamPerson> | null;
  base: string;
  management: ManagementContext;
  serverNow: string;
}>();
const { t, locale } = usePreferences();
const operation = ref(''),
  confirm = ref(false),
  busy = ref(false),
  error = ref(''),
  manual = ref(false),
  student = ref<ExamPerson | null>(null),
  mark = ref(''),
  feedback = ref('');
const names: Record<string, TranslationKey> = {
  publish: 'axPublish',
  revise: 'axRevise',
  close: 'axCloseExam',
  archive: 'axArchive',
  release: 'axPublishResults',
  hide: 'axHideResults',
  start: 'axStart',
};
const labels = computed(() => t(names[operation.value] ?? 'axConfirm'));
function ask(op: string) {
  operation.value = op;
  confirm.value = true;
}
async function act() {
  busy.value = true;
  error.value = '';
  try {
    const result = await examPost(`${props.exam.url}/${operation.value}`, { confirmed: true });
    if (result.url) router.visit(result.url);
    else router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('axError');
  } finally {
    busy.value = false;
  }
}
function grade(person: ExamPerson) {
  student.value = person;
  mark.value = '';
  feedback.value = '';
  manual.value = true;
}
async function saveGrade() {
  busy.value = true;
  error.value = '';
  try {
    await examPost(`${props.exam.url}/manual`, {
      student_id: student.value?.id,
      mark: mark.value,
      feedback: feedback.value,
      expected_revision: props.exam.edit_revision,
      confirmed: true,
    });
    manual.value = false;
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('axError');
  } finally {
    busy.value = false;
  }
}
function date(value: string | null) {
  return value
    ? dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
      }).format(new Date(value))
    : '—';
}
</script>
<template>
  <Head :title="exam.title[locale]" /><AssessmentShell
    :staff="staff"
    :management="management"
    :title="t('axTitle')"
    ><PageHeader
      :title="exam.title[locale]"
      :description="`${t(exam.mode === 'online' ? 'axOnline' : 'axManual')} · ${t('axVersion')} ${exam.version}`"
      ><div class="flex flex-wrap gap-2">
        <Button v-if="staff && !exam.published" as-child variant="ghost" size="icon"
          ><Link :href="`${exam.url}/edit`" :aria-label="t('axEdit')" :title="t('axEdit')"
            ><Pencil class="size-4" /></Link></Button
        ><Button v-if="staff && !exam.published" :disabled="busy" @click="ask('publish')">{{
          t('axPublish')
        }}</Button
        ><template v-if="staff && exam.published"
          ><Button variant="outline" :disabled="busy" @click="ask('revise')">{{
            t('axRevise')
          }}</Button
          ><Button
            v-if="exam.status !== 'archived'"
            variant="outline"
            :disabled="busy"
            @click="ask(exam.results_published ? 'hide' : 'release')"
            >{{ t(exam.results_published ? 'axHideResults' : 'axPublishResults') }}</Button
          ><Button
            v-if="exam.mode === 'online' && !['closed', 'archived'].includes(exam.status)"
            variant="outline"
            :disabled="busy"
            @click="ask('close')"
            >{{ t('axCloseExam') }}</Button
          ><Button as-child variant="outline"
            ><a :href="`${exam.url}/export`">{{ t('axExport') }}</a></Button
          ><Button
            v-if="exam.status !== 'archived'"
            variant="outline"
            :disabled="busy"
            @click="ask('archive')"
            >{{ t('axArchive') }}</Button
          ></template
        ><Button v-if="!staff && exam.available" :disabled="busy" @click="ask('start')">{{
          t('axStart')
        }}</Button>
      </div></PageHeader
    >
    <p v-if="error" role="alert" class="rounded-xl bg-danger-soft p-4 text-sm text-destructive">
      {{ error }}
    </p>
    <section class="panel space-y-5 p-5 sm:p-7">
      <div class="flex flex-wrap items-center gap-3">
        <ExamStatus :status="exam.status" /><span class="text-sm"
          >{{ t('axMaximum') }}: {{ exam.maximum_mark }}</span
        ><span v-if="exam.mode === 'online'" class="text-sm"
          >{{ t('axDuration') }}: {{ exam.duration_minutes }} · {{ t('axAllowed') }}:
          {{ exam.allowed_attempts }}</span
        >
      </div>
      <p class="whitespace-pre-wrap text-sm leading-relaxed">{{ exam.instructions[locale] }}</p>
      <dl v-if="exam.mode === 'online'" class="grid gap-4 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-xs text-muted-foreground">{{ t('axOpen') }}</dt>
          <dd class="mt-1">{{ date(exam.opens_at) }}</dd>
        </div>
        <div>
          <dt class="text-xs text-muted-foreground">{{ t('axClose') }}</dt>
          <dd class="mt-1">{{ date(exam.closes_at) }}</dd>
        </div>
      </dl>
      <p class="rounded-xl bg-primary-soft p-4 text-sm text-primary-ink">{{ t('axBest') }}</p>
      <p v-if="staff && exam.published" class="text-xs leading-relaxed text-muted-foreground">
        {{ t('axImmutable') }}
      </p>
    </section>
    <section v-if="staff && questions.length" class="space-y-4">
      <h2 class="text-xl font-semibold">{{ t('axPreview') }}</h2>
      <ExamQuestion
        v-for="(question, index) in questions"
        :key="question.id"
        :question="question"
        :index="index"
        readonly
      />
    </section>
    <section v-if="exam.mode === 'online'" class="panel overflow-hidden">
      <h2 class="border-b p-5 text-lg font-semibold">{{ t('axAttempts') }}</h2>
      <EmptyState
        v-if="!attempts.data.length"
        :title="t('axNoAttempts')"
        :description="t('axEmptyCopy')"
      />
      <div class="divide-y">
        <article
          v-for="attempt in attempts.data"
          :key="attempt.id"
          class="flex flex-wrap items-center justify-between gap-3 p-5"
        >
          <div>
            <p class="font-medium">{{ attempt.name[locale] }} · {{ attempt.number }}</p>
            <p class="mt-2 text-xs text-muted-foreground">
              {{ date(attempt.submitted_at ?? attempt.deadline_at) }}
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <ExamStatus :status="attempt.status" /><Button as-child variant="outline"
              ><Link :href="attempt.url">{{ t(staff ? 'axReview' : 'axContinue') }}</Link></Button
            >
          </div>
        </article>
      </div>
      <ServerPagination :page="attempts" />
    </section>
    <section class="panel overflow-hidden">
      <div class="border-b p-5">
        <h2 class="text-lg font-semibold">{{ t('axResults') }}</h2>
        <p v-if="staff" class="mt-2 text-xs leading-relaxed text-muted-foreground">
          {{ t('axReleaseCopy') }}
        </p>
      </div>
      <p v-if="!staff && !exam.results_published" class="p-5 text-sm text-muted-foreground">
        {{ t('axHidden') }}
      </p>
      <EmptyState
        v-else-if="!results?.data.length"
        :title="t('axNoResults')"
        :description="t('axEmptyCopy')"
      />
      <div v-else class="divide-y">
        <article
          v-for="result in results.data"
          :key="result.id"
          class="flex flex-wrap justify-between gap-3 p-5"
        >
          <div>
            <p class="font-medium">{{ result.name[locale] }}</p>
            <p
              v-if="result.feedback"
              class="mt-2 whitespace-pre-wrap text-sm text-muted-foreground"
            >
              {{ result.feedback }}
            </p>
          </div>
          <p class="font-semibold text-primary-ink" dir="ltr">
            {{ result.mark }} / {{ exam.maximum_mark }}
          </p>
        </article>
      </div>
      <ServerPagination v-if="results" :page="results" />
    </section>
    <section v-if="staff && recipients" class="panel overflow-hidden">
      <h2 class="border-b p-5 text-lg font-semibold">{{ t('axGrade') }}</h2>
      <p v-if="!recipients.data.length" class="p-5 text-sm text-muted-foreground">
        {{ t('axNoRecipients') }}
      </p>
      <div class="divide-y">
        <article
          v-for="person in recipients.data"
          :key="person.id"
          class="flex flex-wrap items-center justify-between gap-3 p-5"
        >
          <p class="font-medium">{{ person.name[locale] }}</p>
          <Button
            v-if="exam.published && exam.status !== 'archived'"
            variant="outline"
            @click="grade(person)"
            >{{ t('axGradeSave') }}</Button
          >
        </article>
      </div>
      <ServerPagination :page="recipients" />
    </section>
    <ConfirmDialog
      v-model:open="confirm"
      :title="labels"
      :description="operation === 'release' ? t('axReleaseCopy') : t('axConfirm')"
      @confirm="act"
    /><PreviewOverlay
      v-model:open="manual"
      :title="t('axGrade')"
      :description="student?.name[locale]"
      ><form class="space-y-4" @submit.prevent="saveGrade">
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        <label class="block space-y-2 text-sm"
          ><span>{{ t('axMark') }} / {{ exam.maximum_mark }}</span
          ><input
            v-model="mark"
            required
            inputmode="decimal"
            class="field-input"
            dir="ltr" /></label
        ><label class="block space-y-2 text-sm"
          ><span>{{ t('axFeedback') }}</span
          ><textarea v-model="feedback" maxlength="2000" class="field-input min-h-24" /></label
        ><Button type="submit" :disabled="busy">{{ t(busy ? 'loading' : 'axGradeSave') }}</Button>
      </form></PreviewOverlay
    ></AssessmentShell
  >
</template>
