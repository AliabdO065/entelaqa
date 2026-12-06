<script setup lang="ts">
import { BookOpen, UserRound } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const { t } = usePreferences();
defineProps<{ avatarUrl?: string | null; name?: string }>();
</script>
<template>
  <div class="relative mx-auto w-full max-w-[420px] pb-7 ps-5">
    <div
      class="absolute inset-x-4 top-4 bottom-8 rotate-3 rounded-[2rem] bg-primary-soft"
      aria-hidden="true"
    />
    <div class="relative overflow-hidden rounded-[2rem] border bg-navy px-7 pt-7 pb-10 text-white">
      <p class="text-[11px] font-medium tracking-wide text-[#C6C2FF]">{{ t('publicPortrait') }}</p>
      <div
        class="relative mx-auto mt-6 flex aspect-[1/1.1] max-w-[260px] items-end justify-center overflow-hidden rounded-t-full border border-white/15 bg-white/5"
      >
        <div class="absolute inset-7 rounded-t-full border border-white/10" aria-hidden="true" />
        <img
          v-if="avatarUrl"
          :src="avatarUrl"
          :alt="name ?? ''"
          class="absolute inset-0 size-full object-cover"
        />
        <UserRound
          v-else
          class="relative mb-8 size-36 stroke-[0.65] text-[#A5A0F7]"
          aria-hidden="true"
        />
        <div
          class="absolute bottom-0 h-16 w-full bg-gradient-to-t from-navy to-transparent"
          aria-hidden="true"
        />
      </div>
      <p class="mt-5 text-center text-xs text-slate-300">{{ t('publicPortraitPlaceholder') }}</p>
      <div class="mt-6 flex justify-center gap-2">
        <span
          v-for="key in ['publicConcepts', 'publicPractice', 'publicGrow'] as const"
          :key="key"
          class="rounded-full border border-white/15 px-3 py-1 text-[11px] text-slate-300"
          >{{ t(key) }}</span
        >
      </div>
    </div>
    <div
      class="absolute start-0 bottom-0 flex items-center gap-3 rounded-xl border bg-card px-5 py-4 shadow-overlay"
    >
      <span class="flex size-10 items-center justify-center rounded-xl bg-success-soft text-success"
        ><BookOpen class="size-5" aria-hidden="true" /></span
      ><span class="text-sm font-semibold">{{ t('brandTagline') }}</span>
    </div>
  </div>
</template>
