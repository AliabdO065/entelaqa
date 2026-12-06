<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import type { WorkspaceBrand } from '@/types/branding';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(defineProps<{ compact?: boolean; displayName?: string }>(), {
  compact: false,
  displayName: '',
});
const { t, locale } = usePreferences();
const page = usePage<{ workspaceBrand?: WorkspaceBrand | null }>();
const workspace = computed(() => page.props.workspaceBrand);
</script>
<template>
  <Head
    ><link
      head-key="icon"
      rel="icon"
      :href="workspace ? (workspace.imageUrl ?? '/workspace-icon.svg') : '/favicon.svg'"
  /></Head>
  <Link
    :href="workspace?.href ?? '/'"
    class="inline-flex min-w-0 items-center gap-2.5 rounded-lg text-foreground"
    :aria-label="workspace?.name[locale] || displayName || t('brand')"
    data-testid="primary-brand"
  >
    <img
      v-if="workspace?.imageUrl"
      :src="workspace.imageUrl"
      alt=""
      class="size-10 shrink-0 rounded-xl border bg-card object-contain p-0.5"
    />
    <span
      v-else-if="workspace"
      class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary-soft text-xs font-bold text-primary-ink"
      >{{ workspace.label.slice(0, 4) || workspace.name[locale].slice(0, 2) }}</span
    >
    <svg v-else class="size-10 shrink-0" viewBox="0 0 48 48" fill="none" aria-hidden="true">
      <rect width="48" height="48" rx="14" fill="var(--primary)" />
      <path
        d="M13 33V22l7-4v15m4-2V15l7-4v20m4-1V21"
        stroke="white"
        stroke-width="3"
        stroke-linecap="round"
        stroke-linejoin="round"
      />
    </svg>
    <span
      v-if="!compact"
      :class="
        workspace
          ? 'min-w-0 truncate text-base font-bold leading-relaxed'
          : 'min-w-0 max-w-32 truncate text-2xl font-bold tracking-tight sm:max-w-48'
      "
      >{{ workspace?.name[locale] || displayName || t('brand')
      }}<span v-if="!workspace" class="text-primary">.</span></span
    >
  </Link>
</template>
