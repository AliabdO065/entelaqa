<script setup lang="ts">
import { computed } from 'vue';
import PortfolioCanvas from '@/components/portfolio/PortfolioCanvas.vue';
import ContactSection from '@/components/marketing/ContactSection.vue';
import PublicSeo from '@/components/marketing/PublicSeo.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacher, PublicSiteSettings } from '@/types/marketing';
import type { PortfolioData } from '@/types/portfolio';
const props = defineProps<{
  teacher: PublicTeacher;
  site: PublicSiteSettings;
  contactToken: string;
  portfolio?: PortfolioData | null;
}>();
const { locale } = usePreferences();
const profile = computed<PortfolioData>(
  () =>
    props.portfolio ?? {
      name: props.teacher.displayName,
      headline: props.teacher.headline,
      bio: props.teacher.biography,
      skills: props.teacher.subjects,
      services: [],
      brandMode: props.teacher.avatarUrl ? 'photo' : 'text',
      brandLabel: '',
      imageUrl: props.teacher.avatarUrl ?? null,
      kind: 'teacher',
      path: `/${props.teacher.slug}`,
      loginUrl: `/${props.teacher.slug}/login`,
      accent: props.teacher.brandColor,
      defaultAppearance: props.teacher.defaultAppearance,
    },
);
</script>
<template>
  <PublicSeo
    :title="profile.name"
    :description="profile.bio"
    :path="profile.path"
    :base-url="site.baseUrl"
    :image="profile.imageUrl"
  /><PortfolioCanvas :profile="profile" :contact-phone="teacher.contactPhone"
    ><template #contact
      ><ContactSection
        :context-label="teacher.displayName[locale]"
        teacher
        :action="`/${teacher.slug}/contact`"
        :token="contactToken" /></template
  ></PortfolioCanvas>
</template>
