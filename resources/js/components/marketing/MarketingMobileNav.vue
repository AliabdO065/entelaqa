<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Menu, X, ArrowUpRight } from '@lucide/vue';
import {
  DialogRoot,
  DialogTrigger,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
  DialogClose,
} from 'reka-ui';
import Brand from '@/components/Brand.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ links: { label: string; href: string }[]; loginHref?: string }>();
const open = ref(false);
const { t, direction } = usePreferences();
let pendingHref = '';
function navigate(event: MouseEvent, href: string) {
  if (new URL(href, location.href).pathname === location.pathname) {
    event.preventDefault();
    pendingHref = href;
  }
  open.value = false;
}
function afterClose(event: Event) {
  if (!pendingHref) return;
  event.preventDefault();
  const href = pendingHref;
  pendingHref = '';
  requestAnimationFrame(() => {
    location.hash = new URL(href, location.href).hash;
    const target = document.getElementById(location.hash.slice(1));
    target?.scrollIntoView({ block: 'start' });
    target?.focus({ preventScroll: true });
  });
}
</script>
<template>
  <DialogRoot v-model:open="open"
    ><DialogTrigger
      class="icon-button lg:hidden"
      :aria-label="t('openMenu')"
      data-testid="marketing-menu"
      ><Menu class="size-5" /></DialogTrigger
    ><DialogPortal
      ><DialogOverlay class="fixed inset-0 z-40 bg-navy/55 backdrop-blur-sm" /><DialogContent
        :dir="direction"
        class="fixed inset-y-0 end-0 z-50 flex w-[min(340px,calc(100%-2rem))] flex-col overflow-y-auto bg-card p-6 shadow-overlay"
        @close-auto-focus="afterClose"
        ><div class="flex items-center justify-between">
          <Brand /><DialogClose class="icon-button" :aria-label="t('closeMenu')"
            ><X class="size-5"
          /></DialogClose>
        </div>
        <DialogTitle class="mt-10 text-xl font-semibold">{{ t('publicExplore') }}</DialogTitle
        ><DialogDescription class="mt-2 text-sm text-muted-foreground">{{
          t('brandTagline')
        }}</DialogDescription>
        <nav class="mt-6 space-y-2" :aria-label="t('navigation')">
          <a
            v-for="link in links"
            :key="link.href"
            :href="link.href"
            class="flex min-h-12 items-center justify-between rounded-xl px-3 py-3 text-sm font-medium hover:bg-muted"
            @click="navigate($event, link.href)"
            >{{ link.label
            }}<ArrowUpRight class="size-4 text-muted-foreground rtl:-rotate-90" aria-hidden="true"
          /></a>
        </nav>
        <Button v-if="loginHref" as-child class="mt-7"
          ><Link :href="loginHref" @click="open = false">{{ t('publicLogin') }}</Link></Button
        >
        <p class="mt-auto border-t pt-6 text-xs leading-relaxed text-muted-foreground">
          {{ t('publicFooterNote') }}
        </p></DialogContent
      ></DialogPortal
    ></DialogRoot
  >
</template>
