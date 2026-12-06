<script setup lang="ts">
import { CalendarCheck2, ChartNoAxesCombined, ClipboardCheck, ShieldCheck } from '@lucide/vue';
import SectionHeading from './SectionHeading.vue';
import { usePreferences } from '@/composables/usePreferences';
const { t } = usePreferences();
const benefits = [
  {
    title: 'publicExamsTitle',
    copy: 'publicExamsCopy',
    icon: ClipboardCheck,
    tone: 'bg-primary-soft text-primary-ink',
  },
  {
    title: 'publicProgressTitle',
    copy: 'publicProgressCopy',
    icon: ChartNoAxesCombined,
    tone: 'bg-success-soft text-success',
  },
  {
    title: 'publicAttendanceTitle',
    copy: 'publicAttendanceCopy',
    icon: CalendarCheck2,
    tone: 'bg-warning-soft text-warning',
  },
  {
    title: 'publicPrivateTitle',
    copy: 'publicPrivateCopy',
    icon: ShieldCheck,
    tone: 'bg-muted text-muted-foreground',
  },
] as const;
</script>
<template>
  <section
    id="experience"
    tabindex="-1"
    class="mx-auto max-w-[1200px] px-5 py-16 outline-none sm:px-8 sm:py-20"
  >
    <div class="grid gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20">
      <SectionHeading
        :eyebrow="t('publicBenefitsEyebrow')"
        :title="t('publicBenefitsTitle')"
        :description="t('philosophyCopy')"
      />
      <div class="grid gap-x-7 gap-y-9 sm:grid-cols-2">
        <article v-for="benefit in benefits" :key="benefit.title">
          <span :class="['mb-4 flex size-11 items-center justify-center rounded-xl', benefit.tone]"
            ><component :is="benefit.icon" class="size-5" aria-hidden="true"
          /></span>
          <h3 class="font-semibold">{{ t(benefit.title) }}</h3>
          <p class="mt-3 text-sm leading-relaxed text-muted-foreground">{{ t(benefit.copy) }}</p>
        </article>
      </div>
    </div>
  </section>
</template>
