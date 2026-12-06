<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight, MapPin, Users } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import { useDemoData } from '@/composables/useDemoData';
const { t, number } = usePreferences();
const { sessions } = useDemoData();
</script>
<template>
  <section class="panel overflow-hidden">
    <div class="flex flex-wrap items-start justify-between gap-2 border-b px-5 py-5 sm:px-6">
      <div>
        <h2 class="font-semibold">{{ t('yourDay') }}</h2>
        <p class="mt-1 text-xs text-muted-foreground">{{ t('agendaSubtitle') }}</p>
      </div>
      <Link href="/demo/dashboard/schedule" class="text-link text-xs"
        >{{ t('viewSchedule') }}<ArrowUpRight class="size-3.5 rtl:-rotate-90" aria-hidden="true"
      /></Link>
    </div>
    <ol class="divide-y px-5 sm:px-6">
      <li v-for="(session, i) in sessions" :key="session.id" class="flex gap-4 py-5">
        <div class="w-12 shrink-0 pt-1 tabular-nums">
          <p class="text-sm font-semibold" dir="auto">{{ session.time }}</p>
          <p class="mt-1 text-[10px] text-muted-foreground" dir="auto">{{ session.end }}</p>
        </div>
        <div
          :class="[
            'min-w-0 flex-1 border-s-[3px] ps-4',
            i === 0 ? 'border-primary' : i === 1 ? 'border-emerald' : 'border-[#E2B36C]',
          ]"
        >
          <p v-if="i === 0" class="mb-1 text-[9px] font-semibold tracking-wide text-primary-ink">
            {{ t('nextUp') }}
          </p>
          <h3 class="text-sm font-semibold">{{ session.title }}</h3>
          <p class="mt-0.5 text-xs text-muted-foreground">{{ session.group }}</p>
          <div
            class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[10px] text-muted-foreground"
          >
            <span class="inline-flex items-center gap-1"
              ><MapPin class="size-3" aria-hidden="true" />{{ session.room }}</span
            ><span class="inline-flex items-center gap-1"
              ><Users class="size-3" aria-hidden="true" />{{ number(session.count) }}
              {{ t('studentCount') }}</span
            >
          </div>
        </div>
        <Link
          href="/demo/dashboard/schedule"
          class="icon-button self-center"
          :aria-label="`${t('viewSchedule')}: ${session.title}`"
          ><ArrowUpRight class="size-4 rtl:-rotate-90"
        /></Link>
      </li>
    </ol>
  </section>
</template>
