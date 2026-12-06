<script setup lang="ts">
import { ArrowUpRight, BookOpen, GraduationCap, UserRound } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import SectionHeading from './SectionHeading.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacher } from '@/types/marketing';
withDefaults(defineProps<{ teacher: PublicTeacher; teaser?: boolean }>(), { teaser: false });
const { t, locale } = usePreferences();
</script>
<template>
  <section id="about" tabindex="-1" class="border-y bg-background/65 outline-none">
    <div
      class="mx-auto grid max-w-[1200px] gap-10 px-5 py-16 sm:px-8 sm:py-20 lg:grid-cols-[1fr_1.1fr] lg:gap-20"
    >
      <div>
        <SectionHeading :eyebrow="t('publicAboutEyebrow')" :title="t('publicAboutTitle')" />
        <p class="mt-6 text-base leading-[1.9] text-muted-foreground">
          {{ teacher.biography[locale] }}
        </p>
        <Link v-if="teaser" :href="`/${teacher.slug}`" class="text-link mt-5"
          >{{ t('publicTeacherLink')
          }}<ArrowUpRight class="size-4 rtl:-rotate-90" aria-hidden="true"
        /></Link>
      </div>
      <div class="panel p-6 sm:p-8">
        <div class="flex items-center gap-3">
          <span
            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary-ink"
            ><UserRound class="size-5" aria-hidden="true"
          /></span>
          <div>
            <h3 class="text-lg font-semibold">{{ teacher.displayName[locale] }}</h3>
            <p v-if="teacher.isTemplate" class="text-xs text-muted-foreground">
              {{ t('publicTemplate') }}
            </p>
          </div>
        </div>
        <div class="mt-7 grid gap-6 sm:grid-cols-2">
          <div>
            <p class="mb-3 flex items-center gap-2 text-xs font-semibold text-muted-foreground">
              <BookOpen class="size-4" aria-hidden="true" />{{ t('publicSubjects') }}
            </p>
            <div class="flex flex-wrap gap-2">
              <span
                v-for="subject in teacher.subjects"
                :key="subject.en"
                class="rounded-lg bg-primary-soft px-3 py-1 text-sm text-primary-ink"
                >{{ subject[locale] }}</span
              >
            </div>
          </div>
          <div>
            <p class="mb-3 flex items-center gap-2 text-xs font-semibold text-muted-foreground">
              <GraduationCap class="size-4" aria-hidden="true" />{{ t('publicLevels') }}
            </p>
            <div class="flex flex-wrap gap-2">
              <span
                v-for="level in teacher.levels"
                :key="level.en"
                class="rounded-lg bg-muted px-3 py-1 text-sm"
                >{{ level[locale] }}</span
              >
            </div>
          </div>
        </div>
        <div class="mt-7 border-t pt-5">
          <h3 class="text-sm font-semibold">{{ t('publicExperienceLabel') }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted-foreground">
            {{ teacher.experience?.[locale] ?? t('publicExperiencePlaceholder') }}
          </p>
        </div>
      </div>
    </div>
  </section>
</template>
