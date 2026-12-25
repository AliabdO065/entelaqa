<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { Pencil, Trash2 } from '@lucide/vue';
import ActionButton from '@/components/ActionButton.vue';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import ServerPagination from './ServerPagination.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { AcademicLesson } from '@/types/academics';
import type { ServerPage } from '@/types/management';
defineProps<{
  records: ServerPage<AcademicLesson>;
  editable?: boolean;
  deletable?: boolean;
  timezone: string;
}>();
defineEmits<{ edit: [lesson: AcademicLesson]; remove: [lesson: AcademicLesson] }>();
const { t, locale } = usePreferences();
function date(value: string, zone: string) {
  return dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    timeZone: zone,
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value));
}
</script>
<template>
  <section class="panel overflow-hidden">
    <EmptyState v-if="!records.data.length" :title="t('acEmpty')" :description="t('acEmptyCopy')" />
    <div v-else class="data-list">
      <article
        v-for="lesson in records.data"
        :key="lesson.id"
        class="data-row flex flex-wrap items-center justify-between gap-3"
      >
        <div class="min-w-0">
          <h3 class="font-semibold">{{ locale === 'ar' ? lesson.title_ar : lesson.title_en }}</h3>
          <p class="mt-1 text-sm text-muted-foreground">
            {{ lesson.group?.[locale] }} · {{ lesson.location || '—' }}
          </p>
          <p class="mt-2 text-xs text-muted-foreground">
            {{ date(lesson.starts_at, timezone) }} –
            {{
              dateFormatter(locale === 'ar' ? 'ar-EG' : 'en-GB', {
                timeZone: timezone,
                timeStyle: 'short',
              }).format(new Date(lesson.ends_at))
            }}
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <Button v-if="lesson.join_url" as-child size="sm"
            ><a :href="lesson.join_url" target="_blank" rel="noopener noreferrer">{{
              t('acJoinMeeting')
            }}</a></Button
          >
          <Button v-if="editable && lesson.attendance_url" as-child variant="outline" size="sm"
            ><Link :href="lesson.attendance_url">{{ t('atTitle') }}</Link></Button
          >
          <span class="rounded-lg bg-muted px-3 py-1 text-xs">{{
            t(
              lesson.status === 'scheduled'
                ? 'acScheduled'
                : lesson.status === 'completed'
                  ? 'acCompleted'
                  : 'acCancelled',
            )
          }}</span
          ><ActionButton
            v-if="editable"
            :icon="Pencil"
            :label="t('acEdit')"
            @click="$emit('edit', lesson)"
          /><ActionButton
            v-if="deletable"
            :icon="Trash2"
            :label="t('acDelete')"
            @click="$emit('remove', lesson)"
          />
        </div>
        <p v-if="lesson.cancel_reason" class="w-full text-xs text-muted-foreground">
          {{ lesson.cancel_reason }}
        </p>
      </article>
    </div>
    <ServerPagination :page="records" />
  </section>
</template>
