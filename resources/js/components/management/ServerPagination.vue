<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{
  page: {
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
  };
}>();
const { t, number } = usePreferences();
</script>
<template>
  <nav
    class="flex flex-wrap items-center justify-between gap-3 border-t p-4"
    :aria-label="t('navigation')"
  >
    <span class="text-xs text-muted-foreground"
      >{{ number(page.current_page) }} / {{ number(page.last_page) }} · {{ t('mgTotal') }}
      {{ number(page.total) }}</span
    >
    <div class="flex gap-2">
      <Button v-if="page.prev_page_url" as-child variant="outline"
        ><Link view-transition preserve-scroll :href="page.prev_page_url">{{
          t('previous')
        }}</Link></Button
      ><Button v-if="page.next_page_url" as-child variant="outline"
        ><Link view-transition preserve-scroll :href="page.next_page_url">{{
          t('next')
        }}</Link></Button
      >
    </div>
  </nav>
</template>
