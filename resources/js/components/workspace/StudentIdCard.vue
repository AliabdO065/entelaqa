<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue';
import Brand from '@/components/Brand.vue';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import type { StudentRecord } from '@/types/workspace';
defineProps<{ student: StudentRecord }>();
const { t, locale } = usePreferences();
const { groupName } = useWorkspaceData();
// Deliberately decorative: no encoded URL, identifier, authentication or QR payload.
const cells = Array.from({ length: 81 }, (_, i) => ({
  x: (i % 9) * 4 + 8,
  y: Math.floor(i / 9) * 4 + 8,
  on: (i * 7 + (i % 5)) % 3 === 0,
})).filter((c) => c.on);
</script>
<template>
  <section id="student-id" class="space-y-4">
    <h2 class="font-semibold">{{ t('wsStudentCard') }}</h2>
    <div
      class="relative overflow-hidden rounded-3xl border border-white/10 bg-navy p-6 text-white shadow-panel"
    >
      <div
        class="absolute -end-12 -top-16 size-48 rounded-full border border-white/10"
        aria-hidden="true"
      />
      <Brand />
      <div class="mt-8 flex flex-wrap items-center gap-5">
        <span
          class="flex size-16 shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-xl font-semibold"
          >{{ student.initials[locale] }}</span
        >
        <div>
          <p class="text-xl font-semibold">{{ student.name[locale] }}</p>
          <p class="mt-1 text-xs text-slate-300">{{ groupName(student.groupId) }}</p>
          <p class="mt-3 font-mono text-xs text-[#BAB5FF]" dir="ltr">{{ student.reference }}</p>
        </div>
      </div>
      <div class="mt-7 flex items-center gap-4 border-t border-white/15 pt-6">
        <div class="shrink-0 rounded-xl bg-white p-2">
          <svg
            viewBox="0 0 52 52"
            class="size-24 text-navy"
            role="img"
            :aria-label="t('wsQrIllustration')"
          >
            <rect
              v-for="(cell, i) in cells"
              :key="i"
              :x="cell.x"
              :y="cell.y"
              width="3"
              height="3"
              fill="currentColor"
            />
            <path
              d="M3 3h12v12H3z M37 3h12v12H37z M3 37h12v12H3z"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
            />
            <path d="m16 25 8 8 14-17" fill="none" stroke="#655CF6" stroke-width="3" />
          </svg>
        </div>
        <p class="text-xs leading-relaxed text-slate-300">{{ t('wsQrIllustration') }}</p>
      </div>
      <p class="mt-5 flex items-center gap-2 text-[11px] text-slate-300">
        <ShieldCheck class="size-4 shrink-0" aria-hidden="true" />{{ t('wsCardScope') }}
      </p>
    </div>
    <p class="text-xs leading-relaxed text-muted-foreground">{{ t('wsQrHelp') }}</p>
  </section>
</template>
