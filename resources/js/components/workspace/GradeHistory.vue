<script setup lang="ts">
import { computed, ref } from 'vue';
import { Pencil, Send } from '@lucide/vue';
import DataTable from '@/components/DataTable.vue';
import PreviewOverlay from './PreviewOverlay.vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import { Button } from '@/components/ui/button';
import { demoGrades } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import type { GradeRecord } from '@/types/workspace';
const props = withDefaults(defineProps<{ studentId?: string; management?: boolean }>(), {
  studentId: undefined,
  management: false,
});
const { t, locale, number } = usePreferences();
const { date, studentName } = useWorkspaceData();
const columns = computed(() => [
  ...(props.management ? [{ key: 'student', label: t('students') }] : []),
  { key: 'title', label: t('assessment') },
  { key: 'date', label: t('wsDate') },
  { key: 'score', label: t('wsScore') },
  { key: 'status', label: t('status') },
  ...(props.management ? [{ key: 'actions', label: t('wsActions') }] : []),
]);
const rows = computed(() =>
  demoGrades
    .filter(
      (g) =>
        (!props.studentId || g.studentId === props.studentId) && (props.management || g.released),
    )
    .map((g) => ({
      id: g.id,
      student: studentName(g.studentId),
      title: g.title[locale.value],
      date: date(g.date),
      score: `${number(g.score)} / ${number(g.maximum)}`,
      status: g.released ? 'released' : 'unreleased',
    })),
);
const open = ref(false),
  reviewed = ref(false),
  invalid = ref(false),
  release = ref(false);
const selected = ref<GradeRecord | null>(null);
const score = ref(0);
function edit(id: string | number, isRelease = false) {
  selected.value = demoGrades.find((g) => g.id === id) ?? null;
  if (!selected.value) return;
  score.value = selected.value.score;
  release.value = isRelease;
  reviewed.value = false;
  invalid.value = false;
  open.value = true;
}
function review() {
  invalid.value =
    !Number.isFinite(score.value) ||
    score.value < 0 ||
    score.value > (selected.value?.maximum ?? 0);
  if (!invalid.value) reviewed.value = true;
}
</script>
<template>
  <section class="panel overflow-hidden">
    <div class="p-5 sm:p-6">
      <h2 class="font-semibold">{{ t(management ? 'wsGradeManagement' : 'wsRecentGrades') }}</h2>
      <p class="mt-1 text-xs text-muted-foreground">
        {{ t(management ? 'wsGradeNote' : 'wsOwnRecords') }}
      </p>
    </div>
    <DataTable
      :columns="columns"
      :rows="rows"
      :caption="t('wsRecentGrades')"
      :search-placeholder="t('assessment')"
      ><template #cell-score="{ value }"
        ><bdi class="numeric-value font-semibold">{{ value }}</bdi></template
      ><template #cell-status="{ value }"><WorkspaceStatus :status="String(value)" /></template
      ><template #cell-actions="{ row }"
        ><div class="flex gap-1">
          <button
            class="icon-button"
            :aria-label="`${t('wsGradeEdit')}: ${row.title}`"
            @click="edit(row.id)"
          >
            <Pencil class="size-4" /></button
          ><button
            v-if="row.status === 'unreleased'"
            class="icon-button"
            :aria-label="`${t('wsReleasePreview')}: ${row.title}`"
            @click="edit(row.id, true)"
          >
            <Send class="size-4" />
          </button></div></template
    ></DataTable>
  </section>
  <PreviewOverlay
    v-model:open="open"
    :title="t(release ? 'wsReleasePreview' : 'wsGradeEdit')"
    :description="t(release ? 'wsReleaseCopy' : 'wsGradeNote')"
    ><FormStatePanel
      v-if="reviewed"
      kind="success"
      :title="t('wsPreviewChanges')"
      :description="t('wsNothingSaved')"
    />
    <form v-else id="grade-draft" class="space-y-5" novalidate @submit.prevent="review">
      <p class="font-medium">{{ selected?.title[locale] }}</p>
      <p class="text-sm text-muted-foreground">
        {{ selected ? studentName(selected.studentId) : '' }}
      </p>
      <label class="block text-sm"
        >{{ t('wsScore')
        }}<input
          v-model.number="score"
          class="field-input mt-2"
          type="number"
          min="0"
          :max="selected?.maximum"
          :readonly="release"
          :aria-invalid="invalid"
          aria-describedby="grade-maximum"
      /></label>
      <p id="grade-maximum" class="text-xs text-muted-foreground">
        {{ t('wsMaximum') }}: {{ number(selected?.maximum ?? 0) }}
      </p>
      <p v-if="invalid" role="alert" class="text-sm text-destructive">{{ t('wsInvalidGrade') }}</p>
    </form>
    <template #footer
      ><Button v-if="!reviewed" type="submit" form="grade-draft">{{ t('wsReviewDemo') }}</Button
      ><Button v-else variant="outline" @click="open = false">{{ t('wsClose') }}</Button></template
    ></PreviewOverlay
  >
</template>
