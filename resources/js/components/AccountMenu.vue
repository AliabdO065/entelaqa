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
import { KeyRound, LogOut, CircleUserRound, ChevronDown } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import ProfileAvatar from '@/components/ProfileAvatar.vue';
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
const photo = computed(() => {
  if (props.admin || context.value?.admin) return null;
  if (page.props.studentViewer) return page.props.studentViewer.avatar_url;
  if (props.student || context.value?.student_base || page.props.workspaceRole === 'instructor')
    return null;
  return context.value?.avatar_url;
});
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
      <ProfileAvatar :name="name" :src="photo" />
      <ChevronDown class="size-3 text-muted-foreground" />
    </DropdownMenuTrigger>
    <DropdownMenuPortal>
      <DropdownMenuContent
        :dir="direction"
        align="end"
        :side-offset="10"
        class="account-menu z-50 w-64 rounded-2xl border bg-card p-2 shadow-overlay"
      >
        <DropdownMenuLabel class="flex items-center gap-3 px-3 py-4">
          <ProfileAvatar :name="name" :src="photo" />
          <span class="min-w-0"
            ><span class="block truncate text-sm font-semibold">{{ name }}</span
            ><span class="mt-1 block text-xs text-muted-foreground">{{
              t(
                admin || context?.admin
                  ? 'wsAdmin'
                  : student || context?.student_base
                    ? 'studentRole'
                    : 'teacher',
              )
            }}</span></span
          >
        </DropdownMenuLabel>
        <DropdownMenuSeparator class="mb-1 border-t" />
        <DropdownMenuItem v-if="profile" as-child
          ><Link :href="profile" class="account-menu-item"
            ><CircleUserRound class="size-4" />{{ t('profileLabel') }}</Link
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
