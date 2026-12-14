<script setup lang="ts">
import { CircleHelp } from '@lucide/vue';
import { Link, usePage } from '@inertiajs/vue3';
import type { ManagementContext } from '@/types/management';
import AccountMenu from '@/components/AccountMenu.vue';
import MobileNav from '@/components/MobileNav.vue';
import Brand from '@/components/Brand.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(
  defineProps<{ active?: string; student?: boolean; title: string; admin?: boolean }>(),
  {
    active: 'overview',
    student: false,
    admin: false,
  },
);
const { t, locale } = usePreferences();
const page = usePage<{
  management?: ManagementContext;
  studentViewer?: { name: { ar: string; en: string }; avatar_url: string | null } | null;
}>();
</script>
<template>
  <header
    class="sticky top-0 z-20 flex h-[76px] items-center justify-between gap-2 border-b bg-card/95 px-4 backdrop-blur-md sm:px-8"
  >
    <div class="flex min-w-0 items-center gap-2">
      <MobileNav :active="active" :student="student" :admin="admin" /><span
        v-if="page.props.management && !admin"
        class="shrink-0 lg:hidden"
        ><Brand compact /></span
      ><span class="hidden text-sm text-muted-foreground sm:block"
        >{{ page.props.management?.name[locale] ?? t(admin ? 'wsAllWorkspaces' : 'workspace')
        }}<span class="mx-3 text-border">/</span></span
      ><span class="truncate text-sm font-medium">{{ title }}</span>
    </div>
    <div class="flex shrink-0 items-center gap-0.5 sm:gap-1">
      <Link
        v-if="!page.props.management"
        href="/demo/components"
        class="icon-button hidden sm:flex"
        :aria-label="t('components')"
        ><CircleHelp class="size-[18px]" /></Link
      ><LanguageSwitcher /><ThemeSwitcher /><span
        class="mx-2 hidden h-6 border-s sm:block"
      /><AccountMenu :student="student" :admin="admin" />
    </div>
  </header>
</template>
