<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Flag, Clock3, ArrowRight, ArrowLeft, ClipboardCheck } from '@lucide/vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import { Button } from '@/components/ui/button';
import { demoQuestions } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
const { t, locale, number } = usePreferences();
const stage = ref<'intro' | 'attempt' | 'complete'>('intro'),
  current = ref(0),
  answers = ref<Record<string, string>>({}),
  flags = ref<string[]>([]),
  confirm = ref(false);
const question = computed(() => demoQuestions[current.value]!);
const answered = computed(() => Object.keys(answers.value).length);
async function go(index: number) {
  current.value = index;
  await nextTick();
  document.getElementById('question-title')?.focus();
}
function finish() {
  answers.value = {};
  flags.value = [];
  stage.value = 'complete';
}
function start() {
  current.value = 0;
  answers.value = {};
  flags.value = [];
  stage.value = 'attempt';
}
function flag() {
  const id = question.value.id;
  flags.value = flags.value.includes(id)
    ? flags.value.filter((f) => f !== id)
    : [...flags.value, id];
}
</script>
<template>
  <Head :title="t('wsExamTaking')" /><StudentLayout
    ><DemoBanner /><PageHeader :title="t('wsExamTaking')" :description="t('wsExamTakingCopy')" />
    <section v-if="stage === 'intro'" class="panel mx-auto max-w-2xl p-6 sm:p-10">
      <span
        class="mb-6 flex size-14 items-center justify-center rounded-2xl bg-primary-soft text-primary-ink"
        ><ClipboardCheck class="size-7" aria-hidden="true"
      /></span>
      <h2 class="text-2xl font-semibold">{{ t('electricFields') }}</h2>
      <p class="mt-4 text-sm leading-relaxed text-muted-foreground">{{ t('wsExamRules') }}</p>
      <div class="mt-6 flex flex-wrap gap-4 text-xs text-muted-foreground">
        <span>{{ number(demoQuestions.length) }} {{ t('wsQuestions') }}</span
        ><span>{{ t('wsTimer') }}</span>
      </div>
      <Button class="mt-8" @click="start">{{ t('wsStartExam') }}</Button>
    </section>
    <div v-else-if="stage === 'attempt'" class="grid items-start gap-5 lg:grid-cols-[1fr_280px]">
      <section class="panel min-w-0 p-5 sm:p-8">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
          <span class="text-xs font-semibold text-primary-ink"
            >{{ t('wsQuestion') }}
            <bdi class="numeric-value"
              >{{ number(current + 1) }} / {{ number(demoQuestions.length) }}</bdi
            ></span
          ><span class="text-xs text-muted-foreground"
            >{{ number(question.points) }} {{ t('wsPoints') }}</span
          >
        </div>
        <h2
          id="question-title"
          tabindex="-1"
          class="text-xl leading-relaxed font-semibold outline-none"
        >
          {{ question.prompt[locale] }}
        </h2>
        <fieldset class="mt-7 space-y-3">
          <legend class="sr-only">{{ question.prompt[locale] }}</legend>
          <label
            v-for="(option, i) in question.options"
            :key="`${question.id}-${option.id}`"
            :class="[
              'flex min-h-16 cursor-pointer items-center gap-4 rounded-xl border p-4 transition-colors',
              answers[question.id] === option.id
                ? 'border-primary bg-primary-soft'
                : 'hover:bg-muted',
            ]"
            ><input
              v-model="answers[question.id]"
              :value="option.id"
              type="radio"
              :name="question.id"
              class="size-5 shrink-0 accent-primary"
            /><span class="text-sm"
              ><span class="me-3 text-xs text-muted-foreground">{{ number(i + 1) }}.</span
              >{{ option.label[locale] }}</span
            ></label
          >
        </fieldset>
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
          <Button variant="ghost" :aria-pressed="flags.includes(question.id)" @click="flag"
            ><Flag class="size-4" />{{
              t(flags.includes(question.id) ? 'wsFlagged' : 'wsFlag')
            }}</Button
          >
          <div class="flex gap-2">
            <Button
              variant="outline"
              :disabled="current === 0"
              :aria-label="t('wsPreviousQuestion')"
              @click="go(current - 1)"
              ><ArrowLeft class="size-4 rtl:rotate-180" /></Button
            ><Button
              :disabled="current === demoQuestions.length - 1"
              :aria-label="t('wsNextQuestion')"
              @click="go(current + 1)"
              ><ArrowRight class="size-4 rtl:rotate-180"
            /></Button>
          </div>
        </div>
      </section>
      <aside class="panel space-y-6 p-6">
        <div class="flex items-start gap-3 text-muted-foreground">
          <Clock3 class="size-5 shrink-0" aria-hidden="true" />
          <div>
            <p class="text-xs">{{ t('wsTimer') }}</p>
            <p class="mt-2 font-mono text-xl text-foreground" dir="ltr">30:00</p>
          </div>
        </div>
        <div>
          <p class="text-xs text-muted-foreground">
            {{ t('wsAnswered') }}:
            <bdi class="numeric-value"
              >{{ number(answered) }} / {{ number(demoQuestions.length) }}</bdi
            >
          </p>
          <nav class="mt-4 grid grid-cols-5 gap-2" :aria-label="t('wsQuestionNavigation')">
            <button
              v-for="(q, i) in demoQuestions"
              :key="q.id"
              :class="[
                'relative min-h-11 rounded-lg border text-sm',
                current === i ? 'border-primary ring-2 ring-primary/20' : '',
                answers[q.id] ? 'bg-primary-soft text-primary-ink' : 'bg-background',
              ]"
              :aria-current="current === i ? 'step' : undefined"
              :aria-label="`${t('wsQuestion')} ${number(i + 1)} · ${t(answers[q.id] ? 'wsAnswered' : 'wsSkipped')}${flags.includes(q.id) ? ` · ${t('wsFlagged')}` : ''}`"
              @click="go(i)"
            >
              {{ number(i + 1)
              }}<Flag
                v-if="flags.includes(q.id)"
                class="absolute end-0 top-0 size-2.5 text-warning"
                aria-hidden="true"
              />
            </button>
          </nav>
        </div>
        <p class="text-xs leading-relaxed text-muted-foreground">{{ t('wsExamRules') }}</p>
        <Button class="w-full" @click="confirm = true">{{ t('wsSubmitExam') }}</Button>
      </aside>
    </div>
    <div v-else class="mx-auto max-w-2xl">
      <FormStatePanel kind="success" :title="t('wsExamComplete')" :description="t('wsNoExamGraded')"
        ><p class="mb-5 text-sm font-medium">{{ t('wsNoScore') }}</p>
        <Button @click="start">{{ t('wsTryAgain') }}</Button></FormStatePanel
      >
    </div>
    <ConfirmDialog
      v-model:open="confirm"
      :title="t('wsSubmitExamTitle')"
      :description="t('wsSubmitExamCopy')"
      :confirm-label="t('wsSubmitExam')"
      @confirm="finish"
  /></StudentLayout>
</template>
