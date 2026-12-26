<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { moduleOf } from '@/composables/useNavigation';
import { FolderOpen, ClipboardCheck, ListTodo } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const props = defineProps<{ base: string; current: string }>();
const { t } = usePreferences();
const page = usePage<{ workspaceFeatures?: { modules?: string[] } | null }>();
const granted = (key: string) => {
  const modules = page.props.workspaceFeatures?.modules;
  return !modules || !moduleOf[key] || modules.includes(moduleOf[key]);
};
const allGroups = computed(() => [
  {
    key: 'files',
    label: t('learningFiles'),
    icon: FolderOpen,
    items: [
      { key: 'resources', label: t('lrTitle'), path: '/resources' },
      { key: 'reports', label: t('rpTitle'), path: '/resources/reports' },
    ],
  },
  {
    key: 'assessment',
    label: t('learningAssessment'),
    icon: ClipboardCheck,
    items: [
      { key: 'exams', label: t('mgAssessments'), path: '/exams' },
      { key: 'grades', label: t('grades'), path: '/grades' },
    ],
  },
  {
    key: 'progress',
    label: t('learningProgress'),
    icon: ListTodo,
    items: [
      { key: 'tasks', label: t('tasks'), path: '/tasks' },
      { key: 'attendance', label: t('atTitle'), path: '/attendance' },
    ],
  },
]);
const groups = computed(() =>
  allGroups.value
    .map((group) => ({ ...group, items: group.items.filter((item) => granted(item.key)) }))
    .filter((group) => group.items.length),
);
const selected = computed(
  () =>
    groups.value.find((group) => group.items.some((item) => item.key === props.current)) ??
    groups.value[0]!,
);
</script>
<template>
  <section class="mb-6 space-y-3" data-testid="learning-navigation">
    <nav
      :aria-label="t('uxLearning')"
      class="grid gap-1.5 rounded-2xl border bg-card p-2"
      :class="
        groups.length === 3 ? 'grid-cols-3' : groups.length === 2 ? 'grid-cols-2' : 'grid-cols-1'
      "
    >
      <Link
        v-for="group in groups"
        :key="group.key"
        :href="
          base +
          (group.key === selected.key
            ? (group.items.find((item) => item.key === current)?.path ?? group.items[0]!.path)
            : group.items[0]!.path)
        "
        view-transition
        preserve-scroll
        :aria-current="group.key === selected.key ? 'page' : undefined"
        class="flex min-h-12 min-w-0 flex-col items-center justify-center gap-1 rounded-xl px-2 py-2 text-center text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:flex-row sm:gap-2 sm:text-sm"
        :class="
          group.key === selected.key
            ? 'bg-primary text-primary-foreground shadow-sm'
            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
        "
        ><component :is="group.icon" class="size-4 shrink-0" /><span>{{ group.label }}</span></Link
      >
    </nav>
    <nav :aria-label="selected.label" class="grid grid-cols-2 gap-2">
      <Link
        v-for="item in selected.items"
        :key="item.key"
        :href="base + item.path"
        view-transition
        preserve-scroll
        :aria-current="current === item.key ? 'page' : undefined"
        class="flex min-h-11 items-center justify-center rounded-xl border bg-card px-3 py-2 text-center text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        :class="
          current === item.key
            ? 'border-primary/30 bg-primary/5 font-semibold text-primary-ink'
            : 'text-muted-foreground hover:bg-muted'
        "
        >{{ item.label }}</Link
      >
    </nav>
  </section>
</template>
