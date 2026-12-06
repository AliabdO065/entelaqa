<script setup lang="ts">
import { onMounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext } from '@/types/management';
const props = defineProps<{ management: ManagementContext }>();
const { t } = usePreferences();
onMounted(() => router.visit(`${props.management.base}/portfolio/settings`, { replace: true }));
</script>
<template>
  <Head :title="t('pfTitle')" />
  <DashboardLayout active="portfolio" :title="t('pfTitle')"
    ><LoadingSkeleton /><Link
      :href="`${management.base}/portfolio/settings`"
      class="mt-4 inline-flex min-h-11 items-center text-primary-ink"
      >{{ t('pfTitle') }}</Link
    ></DashboardLayout
  >
</template>
