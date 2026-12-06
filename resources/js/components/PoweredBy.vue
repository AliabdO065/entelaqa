<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { usePreferences } from '@/composables/usePreferences';
const { t } = usePreferences();
</script>
<template>
  <Link
    href="/"
    class="inline-flex min-h-11 items-center rounded-md text-xs text-muted-foreground transition-colors hover:text-primary-ink"
    data-testid="platform-credit"
    >{{ t('uxPoweredBy') }}</Link
  >
</template>
