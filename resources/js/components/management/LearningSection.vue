<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ title: string; href?: string; empty?: boolean; description?: string }>();
const { t } = usePreferences();
</script>
<template>
  <section class="panel min-w-0 overflow-hidden">
    <div class="flex items-start justify-between gap-3 border-b p-5 sm:px-6">
      <div>
        <h2 class="text-lg font-semibold">{{ title }}</h2>
        <p v-if="description" class="mt-2 text-xs leading-relaxed text-muted-foreground">
          {{ description }}
        </p>
      </div>
      <Link
        v-if="href"
        :href="href"
        class="inline-flex min-h-11 shrink-0 items-center text-xs font-medium text-primary-ink"
        >{{ t('sdViewAll') }}</Link
      >
    </div>
    <div v-if="empty" class="p-6">
      <p class="text-sm font-medium">{{ t('sdEmpty') }}</p>
      <p class="mt-2 text-xs leading-relaxed text-muted-foreground">{{ t('sdEmptyCopy') }}</p>
    </div>
    <slot v-else />
  </section>
</template>
