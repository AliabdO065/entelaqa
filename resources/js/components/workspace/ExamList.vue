<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Plus, ArrowUpRight, ClipboardCheck } from '@lucide/vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import EmptyState from '@/components/EmptyState.vue';
import { demoExams, demoExamResults } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
const props = withDefaults(
  defineProps<{ student?: boolean; groupId?: string; studentId?: string }>(),
  {
    student: false,
    groupId: undefined,
    studentId: undefined,
  },
);
const { t, locale, number } = usePreferences();
const { date, groupName } = useWorkspaceData();
const exams = computed(() =>
  demoExams.filter((e) => !props.student || (e.groupId === props.groupId && e.status !== 'draft')),
);
function result(examId: string) {
  return demoExamResults.find(
    (r) => r.examId === examId && r.studentId === props.studentId && r.released,
  );
}
</script>
<template>
  <section id="exams" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="font-semibold">{{ t(student ? 'wsExamHistory' : 'exams') }}</h2>
      <Link v-if="!student" href="/demo/exams/builder" class="text-link text-sm"
        ><Plus class="size-4" />{{ t('wsNewExam') }}</Link
      >
    </div>
    <div v-if="exams.length" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="exam in exams" :key="exam.id" class="panel flex flex-col p-5 sm:p-6">
        <div class="flex items-center justify-between gap-2">
          <span
            class="flex size-11 items-center justify-center rounded-xl bg-primary-soft text-primary-ink"
            ><ClipboardCheck class="size-5" aria-hidden="true" /></span
          ><WorkspaceStatus :status="exam.status" />
        </div>
        <h3 class="mt-5 font-semibold">{{ exam.title[locale] }}</h3>
        <p class="mt-1 text-xs text-muted-foreground">{{ groupName(exam.groupId) }}</p>
        <div class="my-5 space-y-2 text-xs text-muted-foreground">
          <p>{{ date(exam.date) }} · {{ number(exam.duration) }} {{ t('minutes') }}</p>
          <p v-if="student && result(exam.id)">
            {{ t('wsScore') }}:
            <bdi class="numeric-value font-semibold text-foreground"
              >{{ number(result(exam.id)!.score) }} / {{ number(result(exam.id)!.maximum) }}</bdi
            >
          </p>
          <p v-else>{{ t('wsMaximum') }}: {{ number(exam.maximum) }}</p>
        </div>
        <Link
          :href="student ? '/demo/exams/take' : '/demo/exams/builder'"
          class="text-link mt-auto min-h-11 border-t pt-4 text-xs"
          >{{ t(student ? 'wsOpenExam' : 'wsExamBuilder')
          }}<ArrowUpRight class="size-4 rtl:-rotate-90"
        /></Link>
      </article>
    </div>
    <div v-else class="panel">
      <EmptyState :title="t('wsEmptyTitle')" :description="t('wsOwnRecords')" />
    </div>
  </section>
</template>
