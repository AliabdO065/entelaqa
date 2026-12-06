<script setup lang="ts">
import DateField from '@/components/DateField.vue';
import { computed, ref, useId } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AssessmentShell from '@/components/management/AssessmentShell.vue';
import ExamQuestion from '@/components/management/ExamQuestion.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import RouteFormModal from '@/components/management/RouteFormModal.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { ExamData, ExamQuestion as Question, ExamPerson } from '@/types/assessments';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  exam: (ExamData & { questions: Question[]; group_ids: number[]; students: ExamPerson[] }) | null;
  groups: ExamPerson[];
  base: string;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const formId = useId();
function localDate(value: string | null) {
  if (!value) return '';
  const d = new Date(value);
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}
const form = ref({
  title_ar: props.exam?.title.ar ?? '',
  title_en: props.exam?.title.en ?? '',
  instructions_ar: props.exam?.instructions.ar ?? '',
  instructions_en: props.exam?.instructions.en ?? '',
  mode: props.exam?.mode ?? 'online',
  group_id: props.exam?.group_id ?? props.groups[0]?.id ?? 0,
  maximum_mark: props.exam?.maximum_mark ?? '10.00',
  duration_minutes: props.exam?.duration_minutes ?? 30,
  allowed_attempts: props.exam?.allowed_attempts ?? 1,
  opens_at: localDate(props.exam?.opens_at ?? null),
  closes_at: localDate(props.exam?.closes_at ?? null),
  group_ids: [...(props.exam?.group_ids ?? [])],
  questions: JSON.parse(JSON.stringify(props.exam?.questions ?? [])) as Question[],
});
const selected = ref<ExamPerson[]>([...(props.exam?.students ?? [])]),
  search = ref(''),
  candidates = ref<ServerPage<ExamPerson> | null>(null),
  loading = ref(false),
  busy = ref(false),
  error = ref(''),
  preview = ref(false);
const immutable = computed(() => !!props.exam?.published);
let version = 0;
async function find(url?: string) {
  loading.value = true;
  const current = ++version;
  try {
    const response = await fetch(
      url ?? `${props.base}/exams/candidates?search=${encodeURIComponent(search.value)}`,
      { headers: { Accept: 'application/json' }, credentials: 'same-origin' },
    );
    if (!response.ok) throw new Error();
    const result = await response.json();
    if (current === version) candidates.value = result.students;
  } catch {
    error.value = t('axError');
  } finally {
    loading.value = false;
  }
}
function add() {
  form.value.questions.push({
    type: 'mcq',
    prompt_ar: '',
    prompt_en: '',
    maximum_mark: '1.00',
    options: [
      { label_ar: '', label_en: '', is_correct: true },
      { label_ar: '', label_en: '', is_correct: false },
    ],
  });
}
function type(q: Question) {
  q.options =
    q.type === 'short_answer'
      ? []
      : q.type === 'true_false'
        ? [
            { label_ar: 'صح', label_en: 'True', is_correct: true },
            { label_ar: 'خطأ', label_en: 'False', is_correct: false },
          ]
        : [
            { label_ar: '', label_en: '', is_correct: true },
            { label_ar: '', label_en: '', is_correct: false },
          ];
}
function move(index: number, delta: number) {
  const target = index + delta;
  if (target < 0 || target >= form.value.questions.length) return;
  const q = form.value.questions.splice(index, 1)[0]!;
  form.value.questions.splice(target, 0, q);
}
async function save() {
  busy.value = true;
  error.value = '';
  try {
    const data = await examPost(props.exam ? `${props.exam.url}/update` : `${props.base}/exams`, {
      ...form.value,
      edit_revision: props.exam?.edit_revision,
      opens_at: form.value.opens_at ? new Date(form.value.opens_at).toISOString() : null,
      closes_at: form.value.closes_at ? new Date(form.value.closes_at).toISOString() : null,
      student_ids: selected.value.map((s) => s.id),
    });
    router.visit(data.url);
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('axError');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <Head :title="t('axCreate')" /><AssessmentShell
    staff
    :management="management"
    :title="t('axTitle')"
    ><PageHeader :title="t('axTitle')" :description="t('axBest')" />
    <RouteFormModal
      :title="t(exam ? 'axEdit' : 'axCreate')"
      :description="t('axBest')"
      :return-to="exam?.url ?? `${base}/exams`"
      :busy="busy"
    >
      <p
        v-if="error"
        role="alert"
        tabindex="-1"
        class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <p v-if="immutable" class="panel p-5">
        {{ t('axImmutable') }}
        <Link :href="exam!.url" class="text-primary-ink">{{ t('axContinue') }}</Link>
      </p>
      <form v-else :id="formId" class="space-y-6" @submit.prevent="save">
        <section class="panel grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
          <FormField
            v-model="form.title_ar"
            :label="t('axTitleAr')"
            input-dir="rtl"
            required
            :maxlength="160"
          /><FormField
            v-model="form.title_en"
            :label="t('axTitleEn')"
            input-dir="ltr"
            required
            :maxlength="160"
          /><label class="space-y-2 text-sm"
            ><span>{{ t('axInstructionsAr') }}</span
            ><textarea
              v-model="form.instructions_ar"
              class="field-input min-h-28"
              dir="rtl"
              maxlength="10000"
            /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('axInstructionsEn') }}</span
            ><textarea
              v-model="form.instructions_en"
              class="field-input min-h-28"
              dir="ltr"
              maxlength="10000"
            /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('axMode') }}</span
            ><select v-model="form.mode" class="field-input">
              <option value="online">{{ t('axOnline') }}</option>
              <option value="manual">{{ t('axManual') }}</option>
            </select></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('axGroup') }}</span
            ><select v-model.number="form.group_id" required class="field-input">
              <option v-for="group in groups" :key="group.id" :value="group.id">
                {{ group.name[locale] }}
              </option>
            </select></label
          ><FormField
            v-model="form.maximum_mark"
            :label="t('axMaximum')"
            input-dir="ltr"
            required
          /><template v-if="form.mode === 'online'"
            ><label class="space-y-2 text-sm"
              ><span>{{ t('axDuration') }}</span
              ><input
                v-model.number="form.duration_minutes"
                type="number"
                min="1"
                max="300"
                required
                class="field-input" /></label
            ><label class="space-y-2 text-sm"
              ><span>{{ t('axAllowed') }}</span
              ><input
                v-model.number="form.allowed_attempts"
                type="number"
                min="1"
                max="10"
                required
                class="field-input" /></label
            ><label class="space-y-2 text-sm"
              ><span>{{ t('axOpen') }}</span
              ><DateField
                v-model="form.opens_at"
                type="datetime-local"
                required
                class="field-input" /></label
            ><label class="space-y-2 text-sm"
              ><span>{{ t('axClose') }}</span
              ><DateField
                v-model="form.closes_at"
                type="datetime-local"
                required
                class="field-input"
            /></label>
            <p class="text-xs text-muted-foreground sm:col-span-2">
              {{ t('axTimezone') }}
            </p></template
          >
        </section>
        <section class="panel space-y-5 p-5 sm:p-7">
          <h2 class="text-lg font-semibold">{{ t('axAssignment') }}</h2>
          <p class="text-sm text-muted-foreground">{{ t('axAssignmentCopy') }}</p>
          <fieldset class="grid gap-3 sm:grid-cols-2">
            <legend class="mb-3 text-sm font-medium">{{ t('axGroups') }}</legend>
            <label v-for="group in groups" :key="group.id" class="flex items-start gap-3 text-sm"
              ><input
                v-model="form.group_ids"
                type="checkbox"
                :value="group.id"
                class="mt-1 size-4 shrink-0"
              />{{ group.name[locale] }}</label
            >
          </fieldset>
          <div class="flex flex-wrap gap-3">
            <label class="min-w-0 flex-1 space-y-2 text-sm"
              ><span>{{ t('axFind') }}</span
              ><input
                v-model="search"
                maxlength="100"
                class="field-input"
                @keydown.enter.prevent="find()" /></label
            ><Button variant="outline" :disabled="loading" class="self-end" @click="find()">{{
              t(loading ? 'loading' : 'stSearchAction')
            }}</Button>
          </div>
          <div v-if="candidates" class="max-h-60 space-y-3 overflow-y-auto rounded-xl border p-4">
            <label
              v-for="student in candidates.data"
              :key="student.id"
              class="flex items-start gap-3 text-sm"
              ><input
                type="checkbox"
                :checked="selected.some((s) => s.id === student.id)"
                class="mt-1 size-4"
                @change="
                  selected.some((s) => s.id === student.id)
                    ? (selected = selected.filter((s) => s.id !== student.id))
                    : selected.push(student)
                "
              />{{ student.name[locale] }}</label
            ><Button
              v-if="candidates.next_page_url"
              variant="outline"
              :disabled="loading"
              @click="find(candidates.next_page_url)"
              >{{ t('next') }}</Button
            >
          </div>
          <p class="text-xs text-muted-foreground">{{ t('axSelected') }}: {{ selected.length }}</p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="student in selected"
              :key="student.id"
              type="button"
              class="rounded-lg bg-primary-soft px-3 py-2 text-xs text-primary-ink"
              @click="selected = selected.filter((s) => s.id !== student.id)"
            >
              {{ student.name[locale] }} · {{ t('axRemove') }}
            </button>
          </div>
        </section>
        <section v-if="form.mode === 'online'" class="space-y-5">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-xl font-semibold">{{ t('axQuestions') }}</h2>
            <Button :disabled="form.questions.length >= 100" variant="outline" @click="add">{{
              t('axAdd')
            }}</Button>
          </div>
          <article
            v-for="(q, index) in form.questions"
            :key="index"
            class="panel space-y-5 p-5 sm:p-7"
          >
            <div class="flex flex-wrap justify-between gap-3">
              <p class="font-semibold">{{ t('axQuestions') }} {{ index + 1 }}</p>
              <div class="flex flex-wrap gap-2">
                <Button
                  variant="ghost"
                  size="sm"
                  :disabled="index === 0"
                  @click="move(index, -1)"
                  >{{ t('axUp') }}</Button
                ><Button
                  variant="ghost"
                  size="sm"
                  :disabled="index === form.questions.length - 1"
                  @click="move(index, 1)"
                  >{{ t('axDown') }}</Button
                ><Button variant="ghost" size="sm" @click="form.questions.splice(index, 1)">{{
                  t('axRemove')
                }}</Button>
              </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <label class="space-y-2 text-sm"
                ><span>{{ t('axType') }}</span
                ><select v-model="q.type" class="field-input" @change="type(q)">
                  <option value="mcq">{{ t('axMcq') }}</option>
                  <option value="true_false">{{ t('axBoolean') }}</option>
                  <option value="short_answer">{{ t('axWritten') }}</option>
                </select></label
              ><FormField
                v-model="q.maximum_mark"
                :label="t('axPoints')"
                input-dir="ltr"
                required
              /><label class="space-y-2 text-sm"
                ><span>{{ t('axPromptAr') }}</span
                ><textarea
                  v-model="q.prompt_ar"
                  dir="rtl"
                  required
                  maxlength="5000"
                  class="field-input min-h-24"
                /></label
              ><label class="space-y-2 text-sm"
                ><span>{{ t('axPromptEn') }}</span
                ><textarea
                  v-model="q.prompt_en"
                  dir="ltr"
                  required
                  maxlength="5000"
                  class="field-input min-h-24"
                />
              </label>
            </div>
            <div
              v-for="(option, oi) in q.options"
              :key="oi"
              class="grid items-end gap-3 rounded-xl border p-4 sm:grid-cols-2"
            >
              <FormField
                v-model="option.label_ar"
                :label="`${t('axOptionAr')} ${oi + 1}`"
                input-dir="rtl"
                required
              /><FormField
                v-model="option.label_en"
                :label="`${t('axOptionEn')} ${oi + 1}`"
                input-dir="ltr"
                required
              /><label class="flex items-center gap-3 text-sm"
                ><input
                  type="radio"
                  :name="`correct-${index}`"
                  :checked="option.is_correct"
                  class="size-4"
                  @change="q.options.forEach((o, i) => (o.is_correct = i === oi))"
                />{{ t('axCorrect') }}</label
              ><Button
                v-if="q.type === 'mcq' && q.options.length > 2"
                variant="ghost"
                @click="q.options.splice(oi, 1)"
                >{{ t('axRemove') }}</Button
              >
            </div>
            <Button
              v-if="q.type === 'mcq' && q.options.length < 6"
              variant="outline"
              @click="q.options.push({ label_ar: '', label_en: '', is_correct: false })"
              >{{ t('axAddOption') }}</Button
            >
          </article>
        </section>
      </form>
      <template #actions
        ><Button v-if="!immutable" type="submit" :form="formId" :disabled="busy">{{
          t(busy ? 'loading' : 'axSave')
        }}</Button
        ><Button variant="outline" :disabled="busy" @click="preview = true">{{
          t('axPreview')
        }}</Button></template
      >
      <PreviewOverlay
        v-model:open="preview"
        :title="t('axPreview')"
        :description="form[locale === 'ar' ? 'title_ar' : 'title_en']"
        wide
        ><div class="space-y-5">
          <p class="whitespace-pre-wrap text-sm">
            {{ form[locale === 'ar' ? 'instructions_ar' : 'instructions_en'] }}
          </p>
          <ExamQuestion
            v-for="(question, index) in form.questions"
            :key="index"
            :question="question"
            :index="index"
            readonly
          /></div></PreviewOverlay></RouteFormModal
  ></AssessmentShell>
</template>
