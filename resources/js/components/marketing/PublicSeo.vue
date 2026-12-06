<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { usePreferences } from '@/composables/usePreferences';
import type { Bilingual } from '@/types';
const props = defineProps<{
  title: Bilingual;
  description: Bilingual;
  path: string;
  baseUrl: string;
  image?: string | null;
}>();
const { locale } = usePreferences();
const canonical = computed(() => `${props.baseUrl}${props.path}`);
const copy = computed(() =>
  (props.description[locale.value] || props.title[locale.value])
    .replace(/<[^>]*>/g, '')
    .slice(0, 160),
);
const socialImage = computed(() => (props.image ? new URL(props.image, canonical.value).href : ''));
</script>
<template>
  <Head :title="title[locale]"
    ><meta head-key="description" name="description" :content="copy" /><link
      head-key="canonical"
      rel="canonical"
      :href="canonical" /><meta
      head-key="og:title"
      property="og:title"
      :content="title[locale]" /><meta
      head-key="og:description"
      property="og:description"
      :content="copy" /><meta head-key="og:type" property="og:type" content="website" /><meta
      head-key="og:url"
      property="og:url"
      :content="canonical" /><meta
      v-if="image"
      head-key="og:image"
      property="og:image"
      :content="socialImage" /><meta head-key="robots" name="robots" content="index,follow"
  /></Head>
</template>
