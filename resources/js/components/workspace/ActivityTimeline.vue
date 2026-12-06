<script setup lang="ts">
import { ref, computed } from 'vue';
import { GraduationCap, UserCheck, UserPlus } from '@lucide/vue';
import { demoActivity } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(defineProps<{ compact?: boolean }>(), { compact: false });
const { t, locale } = usePreferences();
const filter = ref('all');
const items = computed(() =>
  demoActivity.filter((a) => filter.value === 'all' || a.kind === filter.value),
);
</script>
<template>
  <section class="panel p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="font-semibold">{{ t('wsActivity') }}</h2>
      <label v-if="!compact" class="text-xs"
        ><span class="sr-only">{{ t('wsAllActivity') }}</span
        ><select v-model="filter" class="field-input">
          <option value="all">{{ t('wsAllActivity') }}</option>
          <option value="account">{{ t('wsTeachers') }}</option>
          <option value="grade">{{ t('grades') }}</option>
          <option value="attendance">{{ t('attendance') }}</option>
        </select></label
      >
    </div>
    <p class="mt-2 text-xs text-muted-foreground">{{ t('wsAuditCopy') }}</p>
    <ol class="mt-6 space-y-6">
      <li v-for="activity in items" :key="activity.id" class="flex gap-3">
        <span
          class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary-ink"
          ><component
            :is="
              activity.kind === 'grade'
                ? GraduationCap
                : activity.kind === 'attendance'
                  ? UserCheck
                  : UserPlus
            "
            class="size-4"
            aria-hidden="true"
        /></span>
        <div class="min-w-0">
          <p class="text-xs font-semibold">{{ activity.actor[locale] }}</p>
          <p class="mt-1 text-xs text-muted-foreground">{{ activity.description[locale] }}</p>
          <p class="mt-2 text-[10px] text-muted-foreground">{{ activity.time[locale] }}</p>
        </div>
      </li>
    </ol>
  </section>
</template>
