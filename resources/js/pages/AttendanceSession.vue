<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import AttendanceScanner from '@/components/management/AttendanceScanner.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { Bilingual } from '@/types';
import type {
  AttendancePreview,
  AttendanceRow,
  AttendanceSessionData,
  AttendanceStatus,
} from '@/types/attendance';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  session: AttendanceSessionData;
  roster: ServerPage<AttendanceRow>;
  search: string;
  counts: Partial<Record<AttendanceStatus, number>>;
  report: boolean;
  canManage: boolean;
  timezone: string;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const statuses: Record<AttendanceStatus, TranslationKey> = {
  present: 'atPresent',
  absent: 'atAbsent',
  late: 'atLate',
  excused: 'atExcused',
};
const payload = ref(''),
  search = ref(props.search),
  busy = ref(false),
  error = ref(''),
  notice = ref(''),
  preview = ref<AttendancePreview | null>(null),
  previewOpen = ref(false),
  verified = ref(false),
  status = ref<AttendanceStatus>('present');
const windowConfirm = ref(false),
  correctOpen = ref(false),
  correctRow = ref<AttendanceRow | null>(null),
  reason = ref(''),
  historyOpen = ref(false),
  history = ref<
    {
      revision: number;
      kind: string;
      previous_status: AttendanceStatus | null;
      status: AttendanceStatus;
      reason: string | null;
      occurred_at: string;
      actor: Bilingual | null;
    }[]
  >([]);
const historyNext = ref<string | null>(null),
  historyBusy = ref(false);
const now = ref(Date.now()),
  timer = setInterval(() => (now.value = Date.now()), 1000);
const isOpen = computed(
  () =>
    props.session.open &&
    !!props.session.closes_at &&
    new Date(props.session.closes_at).getTime() > now.value,
);
let requestVersion = 0;
function discard() {
  requestVersion++;
  preview.value = null;
  previewOpen.value = false;
  payload.value = '';
  history.value = [];
  historyOpen.value = false;
}
const remove = router.on('start', discard);
window.addEventListener('pagehide', discard);
onBeforeUnmount(() => {
  clearInterval(timer);
  discard();
  remove();
  window.removeEventListener('pagehide', discard);
});
function date(value: string) {
  return dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    timeZone: props.timezone,
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value));
}
function filter() {
  router.get(
    props.session.url,
    { search: search.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function print() {
  window.print();
}
function message(errors?: Record<string, string[]>) {
  return (
    Object.values(errors ?? {})
      .flat()
      .join(' ') || t('atError')
  );
}
async function request(operation: string, data: Record<string, string | number>) {
  const body = new FormData();
  Object.entries(data).forEach(([key, value]) => body.append(key, String(value)));
  return submitManagement(`${props.session.url}/${operation}`, body);
}
async function lookup(data: { payload?: string; student_id?: number }) {
  if (busy.value || !isOpen.value) return;
  busy.value = true;
  error.value = '';
  const version = ++requestVersion;
  preview.value = null;
  verified.value = false;
  try {
    const result = await request('lookup', data as Record<string, string | number>);
    if (version !== requestVersion) return;
    if (result.ok) {
      preview.value = result.payload;
      status.value = preview.value?.existing?.status ?? 'present';
      previewOpen.value = true;
    } else error.value = message(result.errors);
  } catch {
    if (version === requestVersion) error.value = t('atError');
  } finally {
    busy.value = false;
  }
}
async function mark() {
  if (!preview.value || !verified.value || busy.value) return;
  busy.value = true;
  error.value = '';
  const version = requestVersion;
  try {
    const result = await request('confirm', {
      ticket: preview.value.ticket,
      status: status.value,
      confirmed: 1,
      verified: 1,
    });
    if (version !== requestVersion) return;
    if (result.ok) {
      notice.value = t(result.payload.already_recorded ? 'atDuplicate' : 'atSaved');
      discard();
      router.reload();
    } else error.value = message(result.errors);
  } catch {
    error.value = t('atError');
  } finally {
    busy.value = false;
  }
}
async function windowAction() {
  busy.value = true;
  error.value = '';
  try {
    const result = await request(isOpen.value ? 'close' : 'open', { confirmed: 1 });
    if (result.ok) {
      discard();
      router.reload();
    } else error.value = message(result.errors);
  } catch {
    error.value = t('atError');
  } finally {
    busy.value = false;
  }
}
function correct(row: AttendanceRow) {
  correctRow.value = row;
  status.value = row.attendance!.status;
  reason.value = '';
  error.value = '';
  correctOpen.value = true;
}
async function saveCorrection() {
  if (!correctRow.value?.attendance || busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    const result = await request(`records/${correctRow.value.attendance.id}/correct`, {
      status: status.value,
      reason: reason.value,
      expected_revision: correctRow.value.attendance.revision,
      confirmed: 1,
    });
    if (result.ok) {
      correctOpen.value = false;
      notice.value = t('atSaved');
      router.reload();
    } else error.value = message(result.errors);
  } catch {
    error.value = t('atError');
  } finally {
    busy.value = false;
  }
}
async function showHistory(row: AttendanceRow) {
  if (!row.attendance) return;
  history.value = [];
  historyNext.value = null;
  historyOpen.value = true;
  await loadHistory(`${props.session.url}/records/${row.attendance.id}/history`);
}
async function loadHistory(url: string) {
  const version = requestVersion;
  historyBusy.value = true;
  error.value = '';
  try {
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) throw new Error();
    const result = await response.json();
    if (version !== requestVersion || !historyOpen.value) return;
    history.value.push(...result.changes.data);
    historyNext.value = result.changes.next_page_url;
  } catch {
    error.value = t('atError');
  } finally {
    historyBusy.value = false;
  }
}
</script>
<template>
  <Head :title="t(report ? 'atReport' : 'atTitle')" /><DashboardLayout
    active="attendance"
    :admin="management.admin"
    :title="t('atTitle')"
    ><div class="print-document space-y-6">
      <PageHeader
        :title="session.title[locale]"
        :description="`${session.group[locale]} · ${date(session.starts_at)}`"
        :eyebrow="t(report ? 'atReport' : 'atTitle')"
        ><div class="print-hide flex flex-wrap gap-2">
          <Button variant="outline" @click="print">{{ t('atPrint') }}</Button
          ><Button as-child variant="outline"
            ><a :href="`${session.url}/export`">{{ t('atExport') }}</a></Button
          ><Button v-if="canManage && !report" :disabled="busy" @click="windowConfirm = true">{{
            t(isOpen ? 'atClose' : 'atOpen')
          }}</Button>
        </div></PageHeader
      >
      <p
        v-if="management.admin"
        class="print-hide rounded-xl bg-primary-soft p-3 text-sm text-primary-ink"
      >
        {{ t('mgAdminContext') }}
      </p>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div v-for="(label, key) in statuses" :key="key" class="panel p-4">
          <p class="text-xs text-muted-foreground">{{ t(label) }}</p>
          <p class="mt-2 text-xl font-semibold">{{ counts[key] ?? 0 }}</p>
        </div>
      </div>
      <p
        v-if="notice"
        role="status"
        class="print-hide rounded-xl bg-primary-soft p-3 text-sm text-primary-ink"
      >
        {{ notice }}
      </p>
      <p
        v-if="error && !previewOpen && !correctOpen && !historyOpen"
        role="alert"
        class="print-hide rounded-xl border border-destructive p-3 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <section v-if="!report && canManage" class="print-hide panel space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 class="font-semibold">{{ t(isOpen ? 'atOpened' : 'atClosed') }}</h2>
          <Link :href="`${session.url}/report`" class="text-sm text-primary-ink">{{
            t('atReport')
          }}</Link>
        </div>
        <p class="text-xs leading-relaxed text-muted-foreground">{{ t('atWindow') }}</p>
        <p class="rounded-xl bg-primary-soft p-3 text-sm leading-relaxed text-primary-ink">
          {{ t('atWarning') }}
        </p>
        <template v-if="isOpen"
          ><AttendanceScanner :key="session.closes_at ?? ''" @scan="lookup({ payload: $event })" />
          <form class="flex flex-wrap items-end gap-3" @submit.prevent="lookup({ payload })">
            <label class="min-w-0 flex-1 space-y-2 text-sm"
              ><span class="block">{{ t('atPayload') }}</span
              ><input
                v-model="payload"
                class="field-input"
                dir="ltr"
                maxlength="1024"
                required /></label
            ><Button type="submit" :disabled="busy">{{ t(busy ? 'loading' : 'atLookup') }}</Button>
          </form></template
        >
      </section>
      <section class="panel overflow-hidden">
        <FilterBar @apply="filter">
          <label class="min-w-0 flex-1"
            ><span class="sr-only">{{ t('atSearch') }}</span
            ><input v-model="search" class="field-input" type="search" :placeholder="t('atSearch')"
          /></label>
        </FilterBar>
        <EmptyState
          v-if="!roster.data.length"
          :title="t('atEmpty')"
          :description="t('acEmptyCopy')"
        />
        <div v-else class="divide-y">
          <article
            v-for="row in roster.data"
            :key="row.id"
            class="flex break-inside-avoid flex-wrap items-center justify-between gap-3 p-4"
          >
            <div>
              <Link :href="row.profile_url" class="font-medium text-primary-ink">{{
                row.name[locale]
              }}</Link>
              <p v-if="row.attendance?.marked_at" class="mt-1 text-xs text-muted-foreground">
                {{ date(row.attendance.marked_at) }}
              </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="rounded-lg bg-muted px-2 py-1 text-xs">{{
                row.attendance
                  ? t(statuses[row.attendance.status])
                  : t(row.eligible ? 'atUnmarked' : 'atWithdrawn')
              }}</span
              ><Button
                v-if="isOpen && canManage && row.eligible && !report"
                class="print-hide"
                variant="outline"
                size="sm"
                :disabled="busy"
                @click="lookup({ student_id: row.id })"
                >{{ t('atManual') }}</Button
              ><Button
                v-if="row.attendance && canManage"
                class="print-hide"
                variant="outline"
                size="sm"
                @click="correct(row)"
                >{{ t('atCorrect') }}</Button
              ><Button
                v-if="row.attendance"
                class="print-hide"
                variant="ghost"
                size="sm"
                @click="showHistory(row)"
                >{{ t('atHistory') }}</Button
              >
            </div>
          </article>
        </div>
        <ServerPagination :page="roster" />
      </section>
      <p class="text-xs text-muted-foreground">{{ t('atPrintPrivate') }}</p>
    </div>
    <ConfirmDialog
      v-model:open="windowConfirm"
      :title="t(isOpen ? 'atClose' : 'atOpen')"
      :description="t('atWindowConfirm')"
      @confirm="windowAction"
    />
    <PreviewOverlay v-model:open="previewOpen" :title="t('atLookup')" :description="t('atWarning')"
      ><div v-if="preview" class="space-y-5">
        <img
          v-if="preview.student.photo_url"
          :src="preview.student.photo_url"
          alt=""
          class="size-20 rounded-2xl object-cover"
        />
        <h2 class="text-xl font-semibold">{{ preview.student.name[locale] }}</h2>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        <p v-if="preview.existing" class="rounded-xl bg-muted p-3 text-sm">
          {{ t('atDuplicate') }} · {{ t(statuses[preview.existing.status]) }}
        </p>
        <label class="block space-y-2 text-sm"
          ><span>{{ t('atStatus') }}</span
          ><select v-model="status" :aria-label="t('atStatus')" class="field-input">
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ t(label) }}</option>
          </select></label
        ><label class="flex items-start gap-3 text-sm"
          ><input v-model="verified" type="checkbox" class="mt-1 size-4 shrink-0" />{{
            t('atVerified')
          }}</label
        ><Button :disabled="busy || !verified || !isOpen" @click="mark">{{
          t(busy ? 'loading' : 'atConfirm')
        }}</Button>
      </div>
      <template #footer
        ><Button variant="outline" @click="discard">{{ t('mgDone') }}</Button></template
      ></PreviewOverlay
    >
    <PreviewOverlay v-model:open="correctOpen" :title="t('atCorrect')" :description="t('atReason')"
      ><form class="space-y-4" @submit.prevent="saveCorrection">
        <h2 class="font-semibold">{{ correctRow?.name[locale] }}</h2>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
        <label class="block space-y-2 text-sm"
          ><span>{{ t('atStatus') }}</span
          ><select v-model="status" :aria-label="t('atStatus')" class="field-input">
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ t(label) }}</option>
          </select></label
        ><label class="block space-y-2 text-sm"
          ><span>{{ t('atReason') }}</span
          ><textarea
            v-model="reason"
            required
            maxlength="1000"
            class="field-input min-h-24"
          /></label
        ><Button type="submit" :disabled="busy">{{ t(busy ? 'loading' : 'acSave') }}</Button>
      </form>
      <template #footer
        ><Button variant="outline" @click="correctOpen = false">{{ t('mgDone') }}</Button></template
      ></PreviewOverlay
    >
    <PreviewOverlay
      v-model:open="historyOpen"
      :title="t('atHistory')"
      :description="t('atRevision')"
      ><p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
      <p v-else-if="!history.length" class="text-sm text-muted-foreground">
        {{ t('atNoHistory') }}
      </p>
      <ol v-else class="space-y-4">
        <li v-for="change in history" :key="change.revision" class="rounded-xl border p-4">
          <p class="text-sm font-semibold">
            {{ t('atRevision') }} {{ change.revision }} ·
            {{
              t(
                change.kind === 'corrected'
                  ? 'atCorrected'
                  : change.kind === 'baseline'
                    ? 'atBaseline'
                    : 'atRecorded',
              )
            }}
          </p>
          <p class="mt-2 text-sm">
            {{ change.previous_status ? t(statuses[change.previous_status]) : '—' }} →
            {{ t(statuses[change.status]) }}
          </p>
          <p v-if="change.reason" class="mt-2 whitespace-pre-wrap text-sm">{{ change.reason }}</p>
          <p class="mt-2 text-xs text-muted-foreground">{{ date(change.occurred_at) }}</p>
          <p v-if="change.actor" class="mt-1 text-xs text-muted-foreground">
            {{ change.actor[locale] }}
          </p>
        </li>
      </ol>
      <Button
        v-if="historyNext"
        :disabled="historyBusy"
        variant="outline"
        @click="loadHistory(historyNext)"
        >{{ t(historyBusy ? 'loading' : 'next') }}</Button
      >
      <template #footer
        ><Button variant="outline" @click="historyOpen = false">{{ t('mgDone') }}</Button></template
      ></PreviewOverlay
    >
  </DashboardLayout>
</template>
