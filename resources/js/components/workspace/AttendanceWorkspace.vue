<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { CameraOff, ScanLine, Search, ShieldCheck } from '@lucide/vue';
import { demoLessons, demoStudents } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
import { useWorkspaceData } from '@/composables/useWorkspaceData';
import { Button } from '@/components/ui/button';
import DataTable from '@/components/DataTable.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import WorkspaceStatus from './WorkspaceStatus.vue';
import PreviewOverlay from './PreviewOverlay.vue';
const { t, locale } = usePreferences();
const { date } = useWorkspaceData();
const session = ref('l1'),
  sample = ref('01'),
  reference = ref(''),
  selectedId = ref(''),
  attempted = ref(false),
  verified = ref(false),
  result = ref(false),
  scanner = ref(false);
const lesson = computed(() => demoLessons.find((l) => l.id === session.value)!);
const selected = computed(() => demoStudents.find((s) => s.id === selectedId.value));
const eligible = computed(() => selected.value?.groupId === lesson.value.groupId);
const columns = computed(() => [
  { key: 'name', label: t('name') },
  { key: 'reference', label: t('wsReference') },
  { key: 'status', label: t('status') },
]);
const rows = computed(() =>
  demoStudents
    .filter((s) => s.groupId === lesson.value.groupId)
    .map((s) => ({
      id: s.id,
      name: s.name[locale.value],
      reference: s.reference,
      status: 'unmarked',
    })),
);
watch([session, sample], () => {
  selectedId.value = '';
  attempted.value = false;
  verified.value = false;
  result.value = false;
});
watch(scanner, () => {
  selectedId.value = '';
  attempted.value = false;
  verified.value = false;
  result.value = false;
  reference.value = '';
});
function lookup(manual = false) {
  selectedId.value = manual
    ? (demoStudents.find(
        (s) => s.teacherId === 't1' && s.reference === reference.value.trim().toUpperCase(),
      )?.id ?? '')
    : sample.value;
  attempted.value = true;
  verified.value = false;
  result.value = false;
}
</script>
<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <label class="block max-w-lg flex-1 text-xs font-medium"
        >{{ t('wsChooseSession')
        }}<select v-model="session" class="field-input mt-2">
          <option v-for="item in demoLessons" :key="item.id" :value="item.id">
            {{ item.title[locale] }} · {{ date(item.startsAt, true) }}
          </option>
        </select></label
      ><Button @click="scanner = true"><ScanLine class="size-4" />{{ t('wsScanner') }}</Button>
    </div>
    <div class="panel overflow-hidden">
      <div class="p-5">
        <h2 class="font-semibold">{{ t('wsRoster') }}</h2>
        <p class="mt-1 text-xs text-muted-foreground">{{ t('wsAttendanceCopy') }}</p>
      </div>
      <DataTable :rows="rows" :columns="columns" :caption="t('wsRoster')"
        ><template #cell-status="{ value }"><WorkspaceStatus :status="String(value)" /></template
      ></DataTable>
    </div>
  </div>
  <PreviewOverlay
    v-model:open="scanner"
    :title="t('wsScannerTitle')"
    :description="t('wsCameraCopy')"
    wide
    ><div class="space-y-5">
      <div
        class="relative flex min-h-40 flex-col items-center justify-center rounded-2xl border border-dashed border-primary/40 bg-navy p-6 text-white"
      >
        <CameraOff class="mb-3 size-8 text-[#BAB5FF]" aria-hidden="true" />
        <p class="text-sm font-medium">{{ t('wsCameraOff') }}</p>
        <p class="mt-2 max-w-sm text-center text-xs leading-relaxed text-slate-300">
          {{ t('wsCameraCopy') }}
        </p>
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        <label class="text-xs font-medium"
          >{{ t('wsChooseStudent')
          }}<select v-model="sample" class="field-input mt-2">
            <option
              v-for="student in demoStudents.filter((s) => s.teacherId === 't1')"
              :key="student.id"
              :value="student.id"
            >
              {{ student.name[locale] }}
            </option>
          </select></label
        >
        <div class="flex items-end">
          <Button variant="outline" class="w-full" @click="lookup()"
            ><ScanLine class="size-4" />{{ t('wsSimulate') }}</Button
          >
        </div>
      </div>
      <div class="rounded-xl border bg-background p-4">
        <label for="manual-reference" class="text-xs font-medium">{{ t('wsManual') }}</label>
        <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="lookup(true)">
          <input
            id="manual-reference"
            v-model="reference"
            class="field-input min-w-0 flex-1"
            dir="ltr"
            placeholder="ST-0001"
            maxlength="24"
            aria-describedby="reference-help"
          /><Button type="submit" variant="outline"
            ><Search class="size-4" />{{ t('wsLookup') }}</Button
          >
        </form>
        <p id="reference-help" class="mt-2 text-xs text-muted-foreground">
          {{ t('wsReferenceHint') }}
        </p>
      </div>
      <FormStatePanel
        v-if="result"
        kind="success"
        :title="t('wsAttendanceResult')"
        :description="t('wsNoAttendance')"
      /><template v-else-if="attempted"
        ><p
          v-if="!selected || !eligible"
          role="alert"
          class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
        >
          {{ t(selected ? 'wsNotOnRoster' : 'wsNotFound') }}
        </p>
        <div v-if="selected" class="rounded-2xl border p-5">
          <p class="font-semibold">{{ selected.name[locale] }}</p>
          <p class="mt-1 text-xs text-muted-foreground">
            {{ selected.reference }} · {{ lesson.title[locale] }}
          </p>
          <p class="mt-2 text-xs text-muted-foreground">{{ date(lesson.startsAt, true) }}</p>
          <div class="mt-3"><WorkspaceStatus status="unmarked" /></div>
          <template v-if="eligible"
            ><p class="mt-4 flex items-center gap-2 text-sm text-success">
              <ShieldCheck class="size-4" />{{ t('wsEligible') }}
            </p>
            <label class="my-4 flex min-h-11 items-center gap-3 text-sm"
              ><input v-model="verified" type="checkbox" class="size-5 shrink-0 accent-primary" />{{
                t('wsVerifyIdentity')
              }}</label
            ><Button class="w-full" :disabled="!verified" @click="result = true">{{
              t('wsConfirmAttendance')
            }}</Button></template
          >
        </div></template
      >
    </div></PreviewOverlay
  >
</template>
