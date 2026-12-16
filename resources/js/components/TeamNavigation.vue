<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Users, WalletCards } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ base: string; active: 'members' | 'salary' }>();
const { t } = usePreferences();
</script>
<template>
  <nav :aria-label="t('tmTitle')" class="grid grid-cols-2 gap-2 rounded-2xl border bg-card p-2">
    <Link
      v-for="item in [
        { key: 'members', label: t('tmTitle'), href: base + '/teachers', icon: Users },
        { key: 'salary', label: t('slTitle'), href: base + '/teachers/payroll', icon: WalletCards },
      ]"
      :key="item.key"
      :href="item.href"
      preserve-scroll
      :aria-current="active === item.key ? 'page' : undefined"
      class="flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      :class="
        active === item.key
          ? 'bg-primary text-primary-foreground shadow-sm'
          : 'text-muted-foreground hover:bg-muted hover:text-foreground'
      "
    >
      <component :is="item.icon" class="size-4 shrink-0" /><span>{{ item.label }}</span>
    </Link>
  </nav>
</template>
