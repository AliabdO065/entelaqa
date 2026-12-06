<script setup lang="ts">
import { BookOpen, ChartNoAxesCombined, KeyRound, MessagesSquare } from '@lucide/vue';
import SectionHeading from './SectionHeading.vue';
import { usePreferences } from '@/composables/usePreferences';
const { t, number } = usePreferences();
const steps = [
  { title: 'publicStepOne', copy: 'publicStepOneCopy', icon: MessagesSquare },
  { title: 'publicStepTwo', copy: 'publicStepTwoCopy', icon: KeyRound },
  { title: 'publicStepThree', copy: 'publicStepThreeCopy', icon: BookOpen },
  { title: 'publicStepFour', copy: 'publicStepFourCopy', icon: ChartNoAxesCombined },
] as const;
</script>
<template>
  <section id="how-it-works" tabindex="-1" class="border-y bg-background/70 outline-none">
    <div class="mx-auto max-w-[1200px] px-5 py-16 sm:px-8 sm:py-20">
      <SectionHeading
        :eyebrow="t('publicHowEyebrow')"
        :title="t('publicHowTitle')"
        :description="t('publicHowCopy')"
        centered
      />
      <ol class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
        <li v-for="(step, i) in steps" :key="step.title" class="relative">
          <div class="mb-6 flex items-center gap-4">
            <span
              class="flex size-12 shrink-0 items-center justify-center rounded-2xl border bg-card text-primary-ink"
              ><component :is="step.icon" class="size-5" aria-hidden="true" /></span
            ><span class="h-px flex-1 bg-border" aria-hidden="true" /><span
              class="text-xs tabular-nums text-muted-foreground"
              >{{ number(i + 1, { minimumIntegerDigits: 2 }) }}</span
            >
          </div>
          <h3 class="text-base font-semibold">{{ t(step.title) }}</h3>
          <p class="mt-3 text-sm leading-relaxed text-muted-foreground">{{ t(step.copy) }}</p>
        </li>
      </ol>
    </div>
  </section>
</template>
