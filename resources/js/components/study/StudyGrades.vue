<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import ActionButton from '@/components/ActionButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import DateField from '@/components/DateField.vue';
import EmptyState from '@/components/EmptyState.vue';
import { usePreferences } from '@/composables/usePreferences';
import { calendarDate } from '@/lib/datePresentation';
import type { StudyGrade } from '@/types/study';
const props = defineProps<{
  base: string;
  grades: StudyGrade[];
  averages: { subject: string; entries: number; percent: string }[];
  overall: string | null;
}>();
const { t, number, locale } = usePreferences();
const form = useForm<{
  id: number | null;
  subject: string;
  title: string;
  score: string;
  max_score: string;
  taken_on: string;
}>({ id: null, subject: '', title: '', score: '', max_score: '', taken_on: '' });
const subjects = computed(() => props.averages.map((row) => row.subject));
const percent = (value: string) => `${number(Number(value), { maximumFractionDigits: 1 })}%`;
// Display only: decimals arrive as exact strings from the server.
const plain = (value: string) => value.replace(/\.00$/, '').replace(/(\.\d)0$/, '$1');
// Accept Arabic-Indic digits and decimal separators typed on Arabic keyboards.
const digits = (value: string) =>
  value
    .trim()
    .replace(/[٠-٩]/g, (digit) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit)))
    .replace(/[٫,]/g, '.');
function save() {
  form
    .transform((data) => ({
      ...data,
      id: data.id ?? undefined,
      score: digits(data.score),
      max_score: digits(data.max_score),
      taken_on: data.taken_on || null,
    }))
    .post(`${props.base}/grade-save`, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => form.reset('id', 'title', 'score', 'taken_on'),
    });
}
function edit(grade: StudyGrade) {
  form.clearErrors();
  Object.assign(form, {
    id: grade.id,
    subject: grade.subject,
    title: grade.title,
    score: plain(grade.score),
    max_score: plain(grade.max_score),
    taken_on: grade.taken_on ?? '',
  });
}
const removing = ref<StudyGrade | null>(null);
const confirmOpen = computed({
  get: () => removing.value !== null,
  set: (value) => {
    if (!value) removing.value = null;
  },
});
function remove() {
  if (!removing.value) return;
  router.post(
    `${props.base}/grade-delete`,
    { id: removing.value.id },
    { preserveScroll: true, preserveState: true, onFinish: () => (removing.value = null) },
  );
}
</script>
<template>
  <div class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_1fr]">
    <form class="panel h-fit space-y-4 p-5" @submit.prevent="save">
      <h2 class="font-semibold">{{ form.id ? t('sdEdit') : t('sdAddGrade') }}</h2>
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdSubjectRequired') }}</span
        ><input
          v-model="form.subject"
          class="field-input"
          maxlength="80"
          list="study-subjects"
          dir="auto"
          required
        /><datalist id="study-subjects">
          <option v-for="subject in subjects" :key="subject" :value="subject" /></datalist
        ><span v-if="form.errors.subject" class="block text-xs text-destructive">{{
          form.errors.subject
        }}</span></label
      >
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdGradeTitle') }}</span
        ><input v-model="form.title" class="field-input" maxlength="190" dir="auto" required /><span
          v-if="form.errors.title"
          class="block text-xs text-destructive"
          >{{ form.errors.title }}</span
        ></label
      >
      <div class="grid grid-cols-2 gap-3">
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdScore') }}</span
          ><input
            v-model="form.score"
            class="field-input"
            inputmode="decimal"
            dir="ltr"
            required
          /><span v-if="form.errors.score" class="block text-xs text-destructive">{{
            form.errors.score
          }}</span></label
        >
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdMaxScore') }}</span
          ><input
            v-model="form.max_score"
            class="field-input"
            inputmode="decimal"
            dir="ltr"
            required
          /><span v-if="form.errors.max_score" class="block text-xs text-destructive">{{
            form.errors.max_score
          }}</span></label
        >
      </div>
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdTakenOn') }}</span
        ><DateField v-model="form.taken_on"
      /></label>
      <div class="flex gap-2">
        <Button type="submit" class="flex-1" :disabled="form.processing"
          ><Plus v-if="!form.id" class="size-4" />{{
            form.id ? t('sdSave') : t('sdAddGrade')
          }}</Button
        ><Button
          v-if="form.id"
          type="button"
          variant="outline"
          @click="form.reset('id', 'title', 'score', 'taken_on')"
          >{{ t('sdCancel') }}</Button
        >
      </div>
    </form>
    <div class="space-y-6">
      <EmptyState v-if="!grades.length" :title="t('sdGrades')" :description="t('sdNoGrades')" />
      <template v-else>
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          <article v-if="overall !== null" class="panel bg-primary-soft p-5 text-primary-ink">
            <p class="text-sm">{{ t('sdOverall') }}</p>
            <p class="text-3xl font-semibold">
              <bdi>{{ percent(overall) }}</bdi>
            </p>
          </article>
          <article v-for="row in averages" :key="row.subject" class="panel p-5">
            <p class="truncate text-sm text-muted-foreground" dir="auto">{{ row.subject }}</p>
            <p class="text-2xl font-semibold">
              <bdi>{{ percent(row.percent) }}</bdi>
            </p>
            <div
              class="mt-2 h-2 overflow-hidden rounded-full bg-muted"
              role="progressbar"
              :aria-valuenow="Number(row.percent)"
              aria-valuemin="0"
              aria-valuemax="100"
              :aria-label="row.subject"
            >
              <div
                class="h-full rounded-full bg-primary"
                :style="{ width: `${Math.min(100, Number(row.percent))}%` }"
              />
            </div>
            <p class="mt-2 text-xs text-muted-foreground">
              {{ t('sdEntries').replace(':count', number(row.entries)) }}
            </p>
          </article>
        </section>
        <section class="panel p-5">
          <ul class="space-y-2">
            <li
              v-for="grade in grades"
              :key="grade.id"
              class="flex min-h-11 items-center gap-3 rounded-xl border px-3 py-2"
            >
              <div class="min-w-0 flex-1">
                <p class="truncate font-medium" dir="auto">{{ grade.title }}</p>
                <p class="text-xs text-muted-foreground">
                  <span dir="auto">{{ grade.subject }}</span>
                  <template v-if="grade.taken_on">
                    · {{ calendarDate(grade.taken_on, locale) }}</template
                  >
                </p>
              </div>
              <span class="font-semibold" dir="ltr"
                >{{ plain(grade.score) }} / {{ plain(grade.max_score) }}</span
              >
              <ActionButton :icon="Pencil" :label="t('sdEdit')" @click="edit(grade)" />
              <ActionButton
                :icon="Trash2"
                :label="t('sdDelete')"
                destructive
                @click="removing = grade"
              />
            </li>
          </ul>
        </section>
      </template>
    </div>
    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="t('sdDelete')"
      :description="t('sdDeleteCopy')"
      :confirm-label="t('sdDelete')"
      destructive
      @confirm="remove"
    />
  </div>
</template>
