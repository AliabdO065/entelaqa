<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { ManagementContext } from '@/types/management';
import type { WorkspaceBrand } from '@/types/branding';
import { PanelLeftClose, PanelLeftOpen, ArrowUpRight, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import { useSidebar } from '@/composables/useSidebar';
import Brand from '@/components/Brand.vue';
import SidebarNavigationItem from '@/components/SidebarNavigationItem.vue';
import { useNavigation } from '@/composables/useNavigation';
import { usePreferences } from '@/composables/usePreferences';
const props = withDefaults(
  defineProps<{ active?: string; student?: boolean; mobile?: boolean; admin?: boolean }>(),
  { active: 'overview', student: false, mobile: false, admin: false },
);
defineEmits<{ navigate: [] }>();
const { t, locale } = usePreferences();
const { collapsed, toggle } = useSidebar();
const compact = computed(() => !props.mobile && collapsed.value);
const page = usePage<{ management?: ManagementContext; workspaceBrand?: WorkspaceBrand | null }>();
const { items, secondary } = useNavigation(props.student, props.admin);
</script>
<template>
  <aside
    :class="[
      'app-sidebar flex h-full flex-col bg-card',
      compact && 'sidebar-compact',
      mobile ? 'w-full' : compact ? 'w-[80px]' : 'w-[252px]',
      !mobile && 'fixed inset-y-0 start-0 z-30 hidden border-e lg:flex',
    ]"
  >
    <div
      class="sidebar-brand-row flex min-h-16 shrink-0 items-center justify-center gap-2 px-3 py-2"
    >
      <Brand :compact="compact" class="flex-1" /><button
        v-if="!mobile"
        type="button"
        class="icon-button sidebar-toggle"
        :aria-label="t(compact ? 'expandSidebar' : 'collapseSidebar')"
        :title="t(compact ? 'expandSidebar' : 'collapseSidebar')"
        :aria-expanded="!compact"
        @click="toggle"
      >
        <component
          :is="compact ? PanelLeftOpen : PanelLeftClose"
          class="size-[18px] rtl:rotate-180"
        />
      </button>
    </div>
    <div v-if="!compact" class="px-4">
      <div class="flex items-center gap-3 rounded-xl border bg-background/70 px-3 py-3">
        <img
          v-if="page.props.management?.avatar_url"
          :src="page.props.management.avatar_url"
          alt=""
          class="size-10 shrink-0 rounded-xl object-cover"
        />
        <span
          v-else
          class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-sm font-semibold text-primary-ink"
          >{{
            page.props.management?.name[locale].slice(0, 2) ?? (admin ? 'A' : t('teacherInitials'))
          }}</span
        >
        <div class="min-w-0">
          <p class="truncate text-xs font-semibold">
            {{ page.props.management?.name[locale] ?? t(admin ? 'wsPlatform' : 'workspace') }}
          </p>
          <p class="mt-0.5 text-[10px] text-muted-foreground">
            {{ t(admin ? 'wsAdmin' : student ? 'studentRole' : 'teacher') }}
          </p>
        </div>
      </div>
    </div>
    <div class="sidebar-scroll min-h-0 flex-1 overflow-y-auto px-4 py-3">
      <p v-if="!page.props.management" class="eyebrow px-3 text-[10px]">
        {{ t('workspaceLabel') }}
      </p>
      <nav class="space-y-0.5" :aria-label="t('navigation')">
        <SidebarNavigationItem
          v-for="item in items"
          :key="item.key"
          :item="item"
          :active="active"
          :floating="!mobile"
          :compact="compact"
          :count="item.key === 'tasks' && !student && !page.props.management ? 2 : undefined"
          @navigate="$emit('navigate')"
        />
      </nav>
      <p v-if="!page.props.management" class="eyebrow mt-4 px-3 text-[10px]">
        {{ t(page.props.management ? 'stAccount' : 'resourcesLabel') }}
      </p>
      <nav
        v-if="secondary.length"
        class="mt-2 space-y-0.5 border-t pt-2"
        :aria-label="t(page.props.management ? 'stAccount' : 'resourcesLabel')"
      >
        <Link
          v-for="item in secondary"
          :key="item.key"
          :title="compact ? item.label : undefined"
          :aria-label="item.label"
          :href="item.href"
          :aria-current="active === item.key ? 'page' : undefined"
          class="flex min-h-11 items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
          @click="$emit('navigate')"
          ><component :is="item.icon" class="size-[18px]" aria-hidden="true" />{{
            item.label
          }}</Link
        >
      </nav>
    </div>
    <div
      v-if="!page.props.management && !compact"
      class="mx-4 mb-4 rounded-xl bg-primary-soft/60 p-4"
    >
      <Sparkles class="mb-2 size-4 text-primary-ink" aria-hidden="true" />
      <p class="text-xs font-semibold">{{ t('quickNote') }}</p>
      <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground">{{ t('noteCopy') }}</p>
    </div>
    <Link
      :href="page.props.workspaceBrand?.href ?? '/'"
      class="flex min-h-11 shrink-0 items-center gap-2 border-t px-6 text-xs text-muted-foreground hover:text-primary-ink"
      @click="$emit('navigate')"
      >{{ t('website') }}<ArrowUpRight class="ms-auto size-4 rtl:-rotate-90" aria-hidden="true"
    /></Link>
  </aside>
</template>
