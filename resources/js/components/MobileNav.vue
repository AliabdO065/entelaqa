<script setup lang="ts">
import { Menu, X } from '@lucide/vue';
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
import { ref } from 'vue';
import AppSidebar from '@/components/AppSidebar.vue';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(defineProps<{ active?: string; student?: boolean; admin?: boolean }>(), {
  active: 'overview',
  student: false,
  admin: false,
});
const open = ref(false);
const { t, direction } = usePreferences();
</script>
<template>
  <DialogRoot v-model:open="open"
    ><DialogTrigger
      class="icon-button lg:hidden"
      :aria-label="t('openMenu')"
      data-testid="mobile-menu"
      ><Menu class="size-5" /></DialogTrigger
    ><DialogPortal
      ><DialogOverlay class="fixed inset-0 z-40 bg-navy/55 backdrop-blur-sm" /><DialogContent
        :dir="direction"
        class="fixed inset-y-0 start-0 z-50 w-[min(292px,calc(100%-2rem))] bg-card shadow-overlay"
        ><DialogTitle class="sr-only">{{ t('navigation') }}</DialogTitle
        ><DialogDescription class="sr-only">{{
          t(admin ? 'wsAdmin' : student ? 'studentRole' : 'teacher')
        }}</DialogDescription
        ><DialogClose class="icon-button absolute end-1 top-5 z-10" :aria-label="t('closeMenu')"
          ><X class="size-4" /></DialogClose
        ><AppSidebar
          :active="active"
          :student="student"
          :admin="admin"
          mobile
          @navigate="open = false" /></DialogContent></DialogPortal
  ></DialogRoot>
</template>
