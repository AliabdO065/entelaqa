<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, Check, Languages, ShieldCheck } from '@lucide/vue';
import MarketingLayout from '@/layouts/MarketingLayout.vue';
import LearningPreview from '@/components/marketing/LearningPreview.vue';
import TeacherIntroduction from '@/components/marketing/TeacherIntroduction.vue';
import LearningBenefits from '@/components/marketing/LearningBenefits.vue';
import HowItWorks from '@/components/marketing/HowItWorks.vue';
import FaqSection from '@/components/marketing/FaqSection.vue';
import ContactSection from '@/components/marketing/ContactSection.vue';
import PublicSeo from '@/components/marketing/PublicSeo.vue';
import PublicPortrait from '@/components/marketing/PublicPortrait.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacher, PublicSiteSettings } from '@/types/marketing';
withDefaults(
  defineProps<{
    demoEnabled?: boolean;
    teacher?: PublicTeacher | null;
    site: PublicSiteSettings;
    contactToken: string;
  }>(),
  {
    demoEnabled: false,
    teacher: null,
  },
);
const { t, locale } = usePreferences();
</script>
<template>
  <PublicSeo
    :title="site.name"
    :description="site.bio"
    path="/"
    :base-url="site.baseUrl"
    :image="site.photoUrl"
  /><MarketingLayout
    :site="site"
    :demo-enabled="demoEnabled"
    :login-href="teacher ? `/${teacher.slug}/login` : ''"
    ><section
      class="mx-auto grid max-w-[1200px] items-center gap-12 overflow-hidden px-5 pt-14 pb-16 sm:px-8 sm:pt-24 sm:pb-24 lg:grid-cols-[1.05fr_1fr] lg:gap-16"
    >
      <div class="page-enter">
        <p
          class="mb-6 inline-flex items-center gap-2 text-xs font-semibold tracking-widest text-primary-ink"
        >
          <span class="h-px w-7 bg-primary" aria-hidden="true" />{{ t('marketingEyebrow') }}
        </p>
        <h1 class="text-[clamp(2.75rem,5.4vw,4.5rem)] leading-[1.18] font-semibold tracking-tight">
          {{ site.subtitle[locale] }}
        </h1>
        <p class="mt-7 max-w-lg text-base leading-[1.9] text-muted-foreground">
          {{ site.bio[locale] }}
        </p>
        <div v-if="site.subjects.length" class="mt-4 flex flex-wrap gap-2">
          <span
            v-for="subject in site.subjects"
            :key="subject.en"
            class="rounded-lg bg-primary-soft px-3 py-1 text-xs text-primary-ink"
            >{{ subject[locale] }}</span
          >
        </div>
        <div class="mt-8 flex flex-wrap items-center gap-3">
          <Button v-if="teacher" as-child size="lg"
            ><Link :href="`/${teacher.slug}`"
              >{{ t('publicExploreTeacher')
              }}<ArrowUpRight class="size-4 rtl:-rotate-90" aria-hidden="true" /></Link></Button
          ><Button as-child variant="outline" size="lg"
            ><a href="#contact">{{ t('publicContact') }}</a></Button
          >
        </div>
        <ul class="mt-7 flex flex-wrap gap-x-5 gap-y-2 text-xs text-muted-foreground">
          <li class="flex items-center gap-1.5">
            <ShieldCheck class="size-3.5 text-success" aria-hidden="true" />{{
              t('privateByDesign')
            }}
          </li>
          <li class="flex items-center gap-1.5">
            <Languages class="size-3.5 text-primary-ink" aria-hidden="true" />{{ t('bilingual') }}
          </li>
          <li class="flex items-center gap-1.5">
            <Check class="size-3.5 text-success" aria-hidden="true" />{{ t('everyDevice') }}
          </li>
        </ul>
      </div>
      <PublicPortrait
        v-if="site.photoUrl"
        :avatar-url="site.photoUrl"
        :name="site.name[locale]"
      /><LearningPreview v-else />
    </section>
    <LearningBenefits /><TeacherIntroduction
      v-if="teacher"
      :teacher="teacher"
      teaser /><HowItWorks /><FaqSection /><ContactSection
      action="/contact"
      :token="contactToken"
      :context-label="site.name[locale]"
  /></MarketingLayout>
</template>
