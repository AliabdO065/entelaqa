<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui';
import type { NavigationItem } from '@/types/navigation';
import { usePreferences } from '@/composables/usePreferences';
const props = defineProps<{
  item: NavigationItem;
  active: string;
  count?: number;
  floating?: boolean;
  compact?: boolean;
}>();
defineEmits<{ navigate: [] }>();
const page = usePage();
const { number, direction } = usePreferences();
const id = useId();
const open = ref(false);
function matches(item: NavigationItem) {
  if (
    item.key === 'learning' &&
    ['resources', 'reports', 'assessments', 'exams', 'grades', 'tasks', 'attendance'].includes(
      props.active,
    )
  )
    return true;
  if (item.key === 'resources' && props.active === 'reports') return false;
  const current = new URL(page.url, 'http://local');
  const target = new URL(item.href, 'http://local');
  if (target.searchParams.has('kind'))
    return (
      current.pathname === target.pathname &&
      (current.searchParams.get('kind') ?? 'school_years') === target.searchParams.get('kind')
    );
  return (
    props.active === item.key ||
    current.pathname === target.pathname ||
    (item.key !== 'overview' && current.pathname.startsWith(target.pathname + '/'))
  );
}
const inside = computed(() => props.item.children?.some(matches) ?? matches(props.item));
watch(
  () => page.url,
  () => {
    if (!props.floating && props.item.children && inside.value) open.value = true;
  },
  { immediate: true },
);
</script>
<template>
  <PopoverRoot v-if="item.children && floating" v-model:open="open">
    <PopoverTrigger as-child
      ><button
        type="button"
        :title="compact ? item.label : undefined"
        :aria-label="item.label"
        class="flex min-h-11 w-full items-center gap-3 rounded-xl px-3 py-2 text-start text-sm font-medium transition-colors"
        :class="
          inside || open
            ? 'bg-primary-soft text-primary-ink'
            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
        "
      >
        <component :is="item.icon" class="size-[18px] shrink-0" aria-hidden="true" /><span
          v-if="!compact"
          class="min-w-0 flex-1"
          >{{ item.label }}</span
        ><ChevronDown
          v-if="!compact"
          class="size-4 shrink-0 transition-transform motion-reduce:transition-none"
          :class="open ? 'rotate-180' : ''"
          aria-hidden="true"
        /></button
    ></PopoverTrigger>
    <PopoverPortal
      ><PopoverContent
        :side="direction === 'rtl' ? 'left' : 'right'"
        align="start"
        :side-offset="12"
        class="sidebar-flyout z-50 w-64 max-w-[calc(100vw-2rem)] max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl border bg-card p-2 shadow-xl"
        :aria-label="item.label"
        ><p class="px-3 py-2 text-xs font-semibold text-muted-foreground">{{ item.label }}</p>
        <SidebarNavigationItem
          v-for="child in item.children"
          :key="child.key"
          :item="child"
          :active="active"
          @navigate="
            open = false;
            $emit('navigate');
          " /></PopoverContent
    ></PopoverPortal>
  </PopoverRoot>
  <div v-else-if="item.children" class="space-y-1">
    <button
      type="button"
      :aria-expanded="open"
      :aria-controls="id"
      class="flex min-h-11 w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start text-sm font-medium transition-colors"
      :class="
        inside
          ? 'bg-primary-soft text-primary-ink'
          : 'text-muted-foreground hover:bg-muted hover:text-foreground'
      "
      @click="open = !open"
    >
      <component :is="item.icon" class="size-[18px] shrink-0" aria-hidden="true" /><span
        v-if="!compact"
        >{{ item.label }}</span
      ><ChevronDown
        class="ms-auto size-4 shrink-0 transition-transform motion-reduce:transition-none"
        :class="open ? 'rotate-180' : ''"
        aria-hidden="true"
      />
    </button>
    <Transition name="sidebar-submenu"
      ><div
        v-show="open"
        :id="id"
        role="group"
        :aria-label="item.label"
        class="ms-5 space-y-1 border-s border-border py-1 ps-2"
      >
        <SidebarNavigationItem
          v-for="child in item.children"
          :key="child.key"
          :item="child"
          :active="active"
          @navigate="$emit('navigate')"
        /></div
    ></Transition>
  </div>
  <Link
    v-else
    :href="item.href"
    :title="compact ? item.label : undefined"
    :aria-label="item.label"
    view-transition
    preserve-scroll
    :aria-current="inside ? 'page' : undefined"
    class="flex min-h-11 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors"
    :class="
      inside
        ? 'bg-primary-soft text-primary-ink'
        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
    "
    @click="$emit('navigate')"
    ><component :is="item.icon" class="size-[18px] shrink-0" aria-hidden="true" /><span
      v-if="!compact"
      >{{ item.label }}</span
    ><span
      v-if="!compact && count !== undefined"
      class="ms-auto rounded-md bg-card px-1.5 text-[10px] text-muted-foreground"
      >{{ number(count) }}</span
    ><span v-if="inside && !compact" class="ms-auto h-4 w-[3px] shrink-0 rounded-full bg-primary"
  /></Link>
</template>
