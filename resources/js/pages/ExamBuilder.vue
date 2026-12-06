<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Trash2, ClipboardCheck, ArrowUpRight } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import FormField from '@/components/FormField.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import RouteFormModal from '@/components/management/RouteFormModal.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import { Button } from '@/components/ui/button';
import { demoQuestions } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import type { QuestionDraft } from '@/types/workspace';
const { t, locale, number } = usePreferences();
// Answer choices exist in this local builder only. They are never passed to the exam-taking page.
const titleEn = ref('Electric fields · Checkpoint'),
  titleAr = ref('المجال الكهربائي · نقطة مراجعة'),
  duration = ref(30);
const questions = ref<QuestionDraft[]>(
  structuredClone(demoQuestions).map((q) => ({ ...q, answerOptionId: '' })),
);
let serial = 3;
const invalid = ref(false),
  review = ref(false);
const points = computed(() => questions.value.reduce((total, q) => total + q.points, 0));
function add() {
  serial++;
  questions.value.push({
    id: `draft-${serial}`,
    type: 'single_choice',
    prompt: { en: '', ar: '' },
    points: 1,
    options: Array.from({ length: 4 }, (_, i) => ({ id: `o${i}`, label: { en: '', ar: '' } })),
    answerOptionId: '',
  });
}
function changeType(question: QuestionDraft) {
  question.answerOptionId = '';
  question.options =
    question.type === 'true_false'
      ? [
          { id: 'true', label: { en: 'True', ar: 'صحيح' } },
          { id: 'false', label: { en: 'False', ar: 'خطأ' } },
        ]
      : Array.from({ length: 4 }, (_, i) => ({ id: `o${i}`, label: { en: '', ar: '' } }));
}
async function check() {
  invalid.value =
    !titleEn.value.trim() ||
    !titleAr.value.trim() ||
    !Number.isFinite(duration.value) ||
    duration.value <= 0 ||
    !questions.value.length ||
    questions.value.some(
      (q) =>
        !q.prompt.en.trim() ||
        !q.prompt.ar.trim() ||
        !Number.isFinite(q.points) ||
        q.points <= 0 ||
        !q.options.some((o) => o.id === q.answerOptionId) ||
        q.options.some((o) => !o.label.en.trim() || !o.label.ar.trim()),
    );
  if (!invalid.value) review.value = true;
  else {
    await nextTick();
    document.getElementById('builder-error')?.focus();
  }
}
</script>
<template>
  <Head :title="t('wsExamBuilder')" /><DashboardLayout active="exams" :title="t('wsExamBuilder')"
    ><div class="space-y-7">
      <PageHeader :title="t('wsExamBuilder')" :description="t('wsExamBuilderCopy')" />
      <RouteFormModal
        :title="t('wsExamBuilder')"
        :description="t('wsNoExamPublished')"
        return-to="/demo/dashboard/exams"
      >
        <DemoBanner />
        <div class="flex justify-end">
          <Link href="/demo/exams/take" class="text-link text-sm"
            >{{ t('wsOpenExam') }}<ArrowUpRight class="size-4 rtl:-rotate-90"
          /></Link>
        </div>
        <form
          class="grid items-start gap-6 xl:grid-cols-[1fr_280px]"
          novalidate
          @submit.prevent="check"
        >
          <div class="min-w-0 space-y-5">
            <section class="panel grid gap-5 p-5 sm:grid-cols-2 sm:p-6">
              <FormField
                v-model="titleEn"
                input-dir="ltr"
                :label="t('wsExamTitleEnglish')"
                required
                :maxlength="160"
              /><FormField
                v-model="titleAr"
                input-dir="rtl"
                :label="t('wsExamTitleArabic')"
                required
                :maxlength="160"
              /><label class="text-sm font-medium"
                >{{ t('wsDuration')
                }}<input
                  v-model.number="duration"
                  class="field-input mt-2"
                  type="number"
                  min="1"
                  max="180"
                  required
              /></label>
            </section>
            <p
              v-if="invalid"
              id="builder-error"
              role="alert"
              tabindex="-1"
              class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
            >
              {{ t('wsQuestionRequired') }}
            </p>
            <article
              v-for="(question, index) in questions"
              :key="question.id"
              class="panel space-y-5 p-5 sm:p-6"
            >
              <div class="flex items-center justify-between gap-2">
                <h2 class="font-semibold">{{ t('wsQuestion') }} {{ number(index + 1) }}</h2>
                <button
                  type="button"
                  class="icon-button text-destructive"
                  :aria-label="`${t('wsRemoveQuestion')} ${number(index + 1)}`"
                  @click="questions = questions.filter((q) => q.id !== question.id)"
                >
                  <Trash2 class="size-4" />
                </button>
              </div>
              <div class="grid gap-4 sm:grid-cols-2">
                <label class="text-xs font-medium"
                  >{{ t('wsQuestionType')
                  }}<select
                    v-model="question.type"
                    class="field-input mt-2"
                    @change="changeType(question)"
                  >
                    <option value="single_choice">{{ t('wsSingleChoice') }}</option>
                    <option value="true_false">{{ t('wsTrueFalse') }}</option>
                  </select></label
                ><label class="text-xs font-medium"
                  >{{ t('wsPoints')
                  }}<input
                    v-model.number="question.points"
                    type="number"
                    min="1"
                    max="100"
                    class="field-input mt-2"
                /></label>
              </div>
              <div class="grid gap-4 sm:grid-cols-2">
                <label v-for="lang in ['en', 'ar'] as const" :key="lang" class="text-xs font-medium"
                  >{{ t('wsPrompt') }} · {{ lang === 'ar' ? 'العربية' : 'English'
                  }}<textarea
                    v-model="question.prompt[lang]"
                    :dir="lang === 'ar' ? 'rtl' : 'ltr'"
                    class="field-input mt-2 min-h-24"
                    maxlength="1000"
                  />
                </label>
              </div>
              <fieldset class="space-y-3">
                <legend class="mb-3 text-xs font-semibold">{{ t('wsOption') }}</legend>
                <div
                  v-for="(option, optionIndex) in question.options"
                  :key="option.id"
                  class="grid gap-3 rounded-xl bg-muted/60 p-3 sm:grid-cols-2"
                >
                  <label
                    v-for="lang in ['en', 'ar'] as const"
                    :key="lang"
                    class="text-xs text-muted-foreground"
                    >{{ t('wsOption') }} {{ number(optionIndex + 1) }} ·
                    {{ lang === 'ar' ? 'العربية' : 'English'
                    }}<input
                      v-model="option.label[lang]"
                      :dir="lang === 'ar' ? 'rtl' : 'ltr'"
                      class="field-input mt-2"
                      maxlength="300"
                  /></label>
                </div>
              </fieldset>
              <label class="block text-xs font-semibold text-primary-ink"
                >{{ t('wsAnswerKey')
                }}<select v-model="question.answerOptionId" class="field-input mt-2">
                  <option value="">{{ t('wsChooseAnswer') }}</option>
                  <option
                    v-for="(option, i) in question.options"
                    :key="option.id"
                    :value="option.id"
                  >
                    {{ number(i + 1) }} · {{ option.label[locale] }}
                  </option>
                </select></label
              >
            </article>
            <Button type="button" variant="outline" class="w-full border-dashed" @click="add"
              ><Plus class="size-4" />{{ t('wsAddQuestion') }}</Button
            >
          </div>
          <aside class="panel space-y-5 p-6 xl:sticky xl:top-24">
            <ClipboardCheck class="size-8 text-primary-ink" aria-hidden="true" />
            <h2 class="font-semibold">{{ t('wsDemoDraft') }}</h2>
            <dl class="space-y-3 text-sm">
              <div class="flex justify-between gap-3">
                <dt class="text-muted-foreground">{{ t('wsQuestions') }}</dt>
                <dd>{{ number(questions.length) }}</dd>
              </div>
              <div class="flex justify-between gap-3">
                <dt class="text-muted-foreground">{{ t('wsPoints') }}</dt>
                <dd>{{ number(points) }}</dd>
              </div>
            </dl>
            <p class="text-xs leading-relaxed text-muted-foreground">
              {{ t('wsNoExamPublished') }}
            </p>
            <Button type="submit" class="w-full">{{ t('wsReviewExam') }}</Button>
          </aside>
        </form>
        <PreviewOverlay
          v-model:open="review"
          :title="t('wsBuilderResult')"
          :description="t('wsNoExamPublished')"
          ><FormStatePanel
            kind="success"
            :title="locale === 'ar' ? titleAr : titleEn"
            :description="t('wsNothingSaved')"
            ><p class="text-sm">
              {{ number(questions.length) }} {{ t('wsQuestions') }} · {{ number(points) }}
              {{ t('wsPoints') }}
            </p></FormStatePanel
          ></PreviewOverlay
        >
      </RouteFormModal>
    </div></DashboardLayout
  >
</template>
