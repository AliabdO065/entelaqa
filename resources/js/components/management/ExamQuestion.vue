<script setup lang="ts">
import type { ExamQuestion, ExamAnswer } from '@/types/assessments';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ question: ExamQuestion; index: number; readonly?: boolean; showKey?: boolean }>();
const answer = defineModel<ExamAnswer>('answer');
const { t, locale, number } = usePreferences();
</script>
<template>
  <fieldset class="panel min-w-0 space-y-4 p-5 sm:p-7">
    <legend class="sr-only">
      {{ number(index + 1) }}. {{ locale === 'ar' ? question.prompt_ar : question.prompt_en }}
    </legend>
    <div class="flex items-start justify-between gap-4">
      <h2 class="whitespace-pre-wrap text-lg font-semibold">
        {{ number(index + 1) }}. {{ locale === 'ar' ? question.prompt_ar : question.prompt_en }}
      </h2>
      <span class="shrink-0 rounded-lg bg-primary-soft px-2 py-1 text-xs text-primary-ink"
        >{{ question.maximum_mark }} {{ t('axPoints') }}</span
      >
    </div>
    <label v-if="question.type === 'short_answer'" class="block"
      ><span class="sr-only">{{ t('axWritten') }}</span
      ><textarea
        :value="answer?.answer_text ?? ''"
        :readonly="readonly"
        maxlength="10000"
        class="field-input min-h-32"
        @input="answer && (answer.answer_text = ($event.target as HTMLTextAreaElement).value)"
      />
    </label>
    <div v-else class="grid gap-3">
      <label
        v-for="option in question.options"
        :key="option.id"
        class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 focus-within:ring-2 focus-within:ring-ring"
        ><input
          type="radio"
          :name="`answer-${question.id ?? index}`"
          :value="option.id"
          :checked="answer?.question_option_id === option.id"
          :disabled="readonly"
          class="mt-1 size-4 shrink-0"
          @change="answer && (answer.question_option_id = option.id ?? null)"
        /><span class="min-w-0 whitespace-pre-wrap text-sm">{{
          locale === 'ar' ? option.label_ar : option.label_en
        }}</span
        ><span
          v-if="showKey && option.is_correct"
          class="ms-auto rounded-lg bg-success-soft px-2 py-1 text-xs text-success"
          >{{ t('axCorrect') }}</span
        ></label
      >
    </div>
    <p v-if="answer?.mark != null" class="rounded-xl bg-success-soft p-3 text-sm text-success">
      {{ t('axMark') }}: {{ answer.mark }} / {{ question.maximum_mark }}
    </p>
    <p v-if="answer?.feedback" class="whitespace-pre-wrap text-sm text-muted-foreground">
      {{ answer.feedback }}
    </p>
  </fieldset>
</template>
