<script setup lang="ts">
import { ConfigProvider } from 'reka-ui';
import { usePage } from '@inertiajs/vue3';
import { useSidebar } from '@/composables/useSidebar';
import AppSidebar from '@/components/AppSidebar.vue';
import Header from '@/components/Header.vue';
import PoweredBy from '@/components/PoweredBy.vue';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(defineProps<{ active?: string; title: string; admin?: boolean }>(), {
  active: 'overview',
  admin: false,
});
const { t, direction } = usePreferences();
const page = usePage();
const { collapsed } = useSidebar();
</script>
<template>
  <ConfigProvider :dir="direction"
    ><a class="skip-link" href="#main-content">{{ t('skip') }}</a
    ><AppSidebar :active="active" :admin="admin" />
    <div class="dashboard-body min-h-dvh" :class="collapsed ? 'lg:ms-[80px]' : 'lg:ms-[252px]'">
      <Header :active="active" :title="title" :admin="admin" />
      <main
        id="main-content"
        tabindex="-1"
        class="page-content mx-auto max-w-[1480px] px-4 py-6 outline-none sm:px-8 sm:py-8"
      >
        <slot />
      </main>
      <footer
        class="mx-4 flex flex-wrap items-center justify-between gap-2 border-t py-5 text-[11px] text-muted-foreground sm:mx-8"
      >
        <PoweredBy />
        <span v-if="!page.props.management">{{ t('previewNotice') }}</span>
      </footer>
    </div></ConfigProvider
  >
</template>
