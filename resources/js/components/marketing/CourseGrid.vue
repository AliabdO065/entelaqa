<script setup lang="ts">
import { ArrowUpRight, Atom, BookOpen, ClipboardCheck, Layers3 } from '@lucide/vue';
import SectionHeading from './SectionHeading.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicCourse } from '@/types/marketing';
defineProps<{ courses: PublicCourse[]; isTemplate?: boolean }>();
const { t, locale } = usePreferences();
const icons = [Layers3, Atom, ClipboardCheck];
const tones = [
  'bg-primary-soft text-primary-ink',
  'bg-success-soft text-success',
  'bg-warning-soft text-warning',
];
</script>
<template>
  <section
    id="courses"
    tabindex="-1"
    class="mx-auto max-w-[1200px] px-5 py-16 outline-none sm:px-8 sm:py-20"
  >
    <SectionHeading
      :eyebrow="t('publicCoursesEyebrow')"
      :title="t('publicCoursesTitle')"
      :description="t('publicCoursesCopy')"
    />
    <div class="mt-10 grid gap-5 md:grid-cols-3">
      <article
        v-for="(course, index) in courses"
        :key="course.id"
        class="panel flex flex-col p-6 transition-shadow hover:shadow-overlay"
      >
        <div class="flex items-center justify-between gap-3">
          <span
            :class="[
              'flex size-12 items-center justify-center rounded-xl',
              tones[index % tones.length],
            ]"
            ><component :is="icons[index % icons.length]" class="size-6" aria-hidden="true" /></span
          ><span
            class="rounded-lg bg-muted px-2.5 py-1 text-[11px] font-medium text-muted-foreground"
            >{{ t(course.kind === 'review' ? 'publicReview' : 'publicCourse') }}</span
          >
        </div>
        <p class="mt-7 text-xs font-medium text-primary-ink">{{ course.level[locale] }}</p>
        <h3 class="mt-2 text-xl leading-snug font-semibold">{{ course.title[locale] }}</h3>
        <p class="mt-3 flex-1 text-sm leading-relaxed text-muted-foreground">
          {{ course.description[locale] }}
        </p>
        <p class="mt-6 flex items-center gap-2 text-xs text-muted-foreground">
          <BookOpen class="size-3.5" aria-hidden="true" />{{ course.focus[locale] }}
        </p>
        <a
          href="#contact"
          class="text-link mt-5 border-t pt-4 text-xs"
          :aria-label="`${t('publicCourseAsk')}: ${course.title[locale]}`"
          >{{ t('publicCourseAsk')
          }}<ArrowUpRight class="ms-auto size-4 rtl:-rotate-90" aria-hidden="true"
        /></a>
      </article>
    </div>
    <p v-if="isTemplate" class="mt-5 max-w-2xl text-xs leading-relaxed text-muted-foreground">
      {{ t('publicCourseNote') }}
    </p>
  </section>
</template>
