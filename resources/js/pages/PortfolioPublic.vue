<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PortfolioCanvas from '@/components/portfolio/PortfolioCanvas.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { PortfolioData } from '@/types/portfolio';
defineProps<{ portfolio: PortfolioData }>();
const { locale } = usePreferences();
</script>
<template>
  <Head :title="portfolio.name[locale]"
    ><meta name="robots" content="noindex,nofollow" /><meta
      name="description"
      :content="portfolio.headline[locale]" /></Head
  ><PortfolioCanvas :profile="portfolio" />
</template>
