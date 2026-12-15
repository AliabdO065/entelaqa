<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
  DropdownMenuRoot,
  DropdownMenuTrigger,
  DropdownMenuPortal,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
} from 'reka-ui';
import { KeyRound, LogOut, UserRoundPen, ChevronDown } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext } from '@/types/management';
const props = withDefaults(defineProps<{ student?: boolean; admin?: boolean }>(), {
  student: false,
  admin: false,
});
const { t, locale, direction } = usePreferences();
const page = usePage<{
  management?: ManagementContext;
  accountViewer?: { name: { ar: string; en: string } } | null;
  workspaceRole?: string;
  studentViewer?: { name: { ar: string; en: string }; avatar_url: string | null } | null;
}>();
const context = computed(() => page.props.management);
const name = computed(
  () =>
    page.props.accountViewer?.name[locale.value] ??
    page.props.studentViewer?.name[locale.value] ??
    context.value?.name[locale.value] ??
    t(props.admin ? 'wsAdmin' : props.student ? 'studentName' : 'teacherName'),
);
const photo = computed(
  () =>
    page.props.studentViewer?.avatar_url ??
    (page.props.workspaceRole === 'instructor' ? null : context.value?.avatar_url),
);
const profile = computed(() =>
  context.value?.admin
    ? '/admin/settings'
    : page.props.workspaceRole === 'instructor'
      ? null
      : context.value
        ? context.value.base + '/portfolio/settings'
        : null,
);
</script>
<template>
  <DropdownMenuRoot v-if="context" :dir="direction" :modal="false">
    <DropdownMenuTrigger
      class="account-trigger ms-1 flex min-h-11 items-center gap-1 rounded-full p-1 focus-visible:outline-2 focus-visible:outline-ring"
      :aria-label="t('accountMenu')"
    >
      <img v-if="photo" :src="photo" alt="" class="size-9 rounded-full object-cover" />
      <span
        v-else
        class="grid size-9 place-items-center rounded-full bg-primary-soft text-xs font-semibold text-primary-ink"
        >{{ name.slice(0, 2) }}</span
      >
      <ChevronDown class="size-3 text-muted-foreground" />
    </DropdownMenuTrigger>
    <DropdownMenuPortal>
      <DropdownMenuContent
        :dir="direction"
        align="end"
        :side-offset="10"
        class="account-menu z-50 w-64 rounded-2xl border bg-card p-2 shadow-overlay"
      >
        <DropdownMenuLabel class="truncate px-3 py-3 text-sm font-semibold">{{
          name
        }}</DropdownMenuLabel>
        <DropdownMenuSeparator class="mb-1 border-t" />
        <DropdownMenuItem v-if="profile" as-child
          ><Link :href="profile" class="account-menu-item"
            ><UserRoundPen class="size-4" />{{ t('editProfile') }}</Link
          ></DropdownMenuItem
        >
        <DropdownMenuItem v-if="context" as-child
          ><Link :href="context.base + '/change-password'" class="account-menu-item"
            ><KeyRound class="size-4" />{{ t('accountPassword') }}</Link
          ></DropdownMenuItem
        >
        <DropdownMenuSeparator v-if="context" class="my-1 border-t" />
        <DropdownMenuItem v-if="context" as-child
          ><Link
            :href="context.base + '/logout'"
            method="post"
            as="button"
            class="account-menu-item w-full text-destructive"
            ><LogOut class="size-4" />{{ t('authLogout') }}</Link
          ></DropdownMenuItem
        >
      </DropdownMenuContent>
    </DropdownMenuPortal>
  </DropdownMenuRoot>
  <span
    v-else
    class="ms-1 grid size-9 place-items-center rounded-full bg-primary-soft text-xs font-semibold text-primary-ink"
    :aria-label="name"
    >{{ name.slice(0, 2) }}</span
  >
</template>
