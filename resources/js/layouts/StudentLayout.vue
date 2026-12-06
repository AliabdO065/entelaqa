<script setup lang="ts">
import { ConfigProvider } from 'reka-ui';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import type { ManagementContext } from '@/types/management';
import Header from '@/components/Header.vue';
import Brand from '@/components/Brand.vue';
import PoweredBy from '@/components/PoweredBy.vue';
import { useNavigation } from '@/composables/useNavigation';
import { usePreferences } from '@/composables/usePreferences';
const { t, direction } = usePreferences();
const { items } = useNavigation(true);
const active = ref('learning');
const page = usePage<{ management?: ManagementContext }>();
function syncSection() {
  if (page.props.management?.student_base) {
    active.value = page.url.split('?')[0]?.split('/').at(-1) ?? 'overview';
    if (/^\/[^/]+\/groups(?:\/|$)/.test(page.url)) active.value = 'groups';
    if (/^\/[^/]+\/exams(?:\/|$)/.test(page.url)) active.value = 'exams';
    if (/^\/[^/]+\/tasks(?:\/|$)/.test(page.url)) active.value = 'tasks';
    if (active.value === 'sessions') active.value = 'schedule';
    if (page.url.includes('/portfolio/')) active.value = 'portfolio';
    if (
      ![
        'overview',
        'groups',
        'grades',
        'exams',
        'attendance',
        'schedule',
        'tasks',
        'resources',
        'community',
        'portfolio',
        'account',
        'card',
      ].includes(active.value)
    )
      active.value = 'overview';
    return;
  }
  active.value = page.url.startsWith('/demo/student/profile')
    ? 'profile'
    : ((
        {
          '#lesson': 'schedule',
          '#tasks': 'tasks',
          '#grades': 'grades',
          '#attendance': 'attendance',
        } as Record<string, string>
      )[window.location.hash] ?? 'learning');
}
onMounted(() => {
  syncSection();
  window.addEventListener('hashchange', syncSection);
});
onUnmounted(() => window.removeEventListener('hashchange', syncSection));
watch(() => page.url, syncSection);
</script>
<template>
  <ConfigProvider :dir="direction"
    ><a class="skip-link" href="#main-content">{{ t('skip') }}</a>
    <div class="border-b bg-card">
      <div class="mx-auto flex max-w-[1280px] items-center px-4 sm:px-8">
        <div class="hidden shrink-0 pe-10 lg:block"><Brand /></div>
        <div class="min-w-0 flex-1">
          <Header student :active="active" :title="t('studentRole')" />
        </div>
      </div>
    </div>
    <nav class="border-b bg-card" :aria-label="t('navigation')">
      <div
        class="student-tab-strip mx-auto grid max-w-[1280px] grid-cols-3 gap-1 px-4 py-2 sm:grid-cols-4 sm:px-8 lg:grid-cols-6 xl:grid-cols-[repeat(var(--student-tab-count),minmax(0,1fr))]"
        :style="{ '--student-tab-count': items.length }"
      >
        <Link
          v-for="item in items"
          :key="item.key"
          view-transition
          :href="item.href"
          preserve-scroll
          :aria-current="active === item.key ? 'page' : undefined"
          :class="[
            'flex min-h-12 min-w-0 items-center justify-center gap-1.5 rounded-xl px-2 py-2 text-center text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring motion-reduce:transition-none',
            active === item.key
              ? 'bg-primary-soft text-primary-ink'
              : 'text-muted-foreground hover:bg-muted hover:text-foreground',
          ]"
          ><component :is="item.icon" class="size-4 shrink-0" aria-hidden="true" /><span
            class="min-w-0 leading-5"
            >{{ item.label }}</span
          ></Link
        >
      </div>
    </nav>
    <main
      id="main-content"
      tabindex="-1"
      class="page-content mx-auto max-w-[1120px] space-y-7 px-4 py-7 outline-none sm:px-8 sm:py-10"
    >
      <slot />
    </main>
    <footer class="mx-auto mt-6 max-w-[1120px] px-4 pb-8 text-center text-xs text-muted-foreground">
      <div><PoweredBy /></div>
      <Link
        v-if="page.props.management"
        :href="`${page.props.management.base}/logout`"
        method="post"
        as="button"
        class="text-primary-ink"
        >{{ t('authLogout') }}</Link
      >
      <template v-else>{{ t('previewNotice') }}</template>
    </footer></ConfigProvider
  >
</template>
