<script setup lang="ts">
import { BookOpen, CheckCheck, GraduationCap, ListTodo, MessageSquareText } from '@lucide/vue';
import OrbitIllustration from '@/components/OrbitIllustration.vue';
import { usePreferences } from '@/composables/usePreferences';
const { t } = usePreferences();
</script>
<template>
  <div class="relative mx-auto w-full max-w-[460px] px-4 pb-7 pt-3">
    <div
      class="absolute inset-x-3 top-3 bottom-6 -rotate-3 rounded-[2rem] bg-muted"
      aria-hidden="true"
    />
    <div class="relative rounded-2xl border bg-card p-5 shadow-overlay sm:p-6">
      <div class="flex items-center gap-3">
        <span
          class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary-ink"
          ><BookOpen class="size-5" aria-hidden="true"
        /></span>
        <div>
          <p class="text-sm font-semibold">{{ t('publicLearningPreview') }}</p>
          <p class="mt-0.5 text-[10px] text-muted-foreground">{{ t('publicSampleEyebrow') }}</p>
        </div>
      </div>
      <div class="relative mt-5 overflow-hidden rounded-xl bg-navy p-5 text-white">
        <div class="relative z-10 max-w-[70%]">
          <p class="text-[10px] text-[#C6C2FF]">{{ t('nextLesson') }}</p>
          <h3 class="mt-3 text-xl font-semibold">{{ t('publicSampleLesson') }}</h3>
          <p class="mt-2 text-xs text-slate-300">
            {{ t('publicConcepts') }} · {{ t('publicPractice') }} · {{ t('publicGrow') }}
          </p>
        </div>
        <OrbitIllustration compact class="absolute -end-5 top-3 opacity-75" />
      </div>
      <div class="mt-4 space-y-3">
        <div
          v-for="(key, i) in ['publicSampleTask', 'publicSampleFeedback'] as const"
          :key="key"
          class="flex items-center gap-3 rounded-xl border p-3.5"
        >
          <span
            :class="[
              'flex size-9 shrink-0 items-center justify-center rounded-lg',
              i === 0 ? 'bg-primary-soft text-primary-ink' : 'bg-success-soft text-success',
            ]"
            ><component
              :is="i === 0 ? ListTodo : MessageSquareText"
              class="size-4"
              aria-hidden="true"
          /></span>
          <p class="text-xs font-medium">{{ t(key) }}</p>
          <CheckCheck class="ms-auto size-4 shrink-0 text-success" aria-hidden="true" />
        </div>
      </div>
    </div>
    <span
      class="absolute end-0 top-0 flex size-12 rotate-12 items-center justify-center rounded-xl bg-primary text-white shadow-lg"
      aria-hidden="true"
      ><GraduationCap class="size-6"
    /></span>
  </div>
</template>
