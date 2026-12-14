<script setup lang="ts">
import SortHeading from '@/components/SortHeading.vue';
import { useTableSort } from '@/composables/useTableSort';
import { calendarDate } from '@/lib/datePresentation';
import DateField from '@/components/DateField.vue';
import FilterBar from '@/components/FilterBar.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
  WalletCards,
  Receipt,
  TrendingUp,
  CircleDollarSign,
  RefreshCw,
  Plus,
  Settings2,
  Eye,
  Undo2,
  Pencil,
  Pause,
} from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import ActionButton from '@/components/ActionButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import FormField from '@/components/FormField.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import { examPost } from '@/lib/exams';
import { financeMoney, financeRequestKey } from '@/lib/finance';
import type {
  FinanceData,
  FinanceStudent,
  FinanceEntry,
  FinanceCharge,
  FeeKind,
  FinanceStatus,
} from '@/types/finance';
import type { ManagementContext, ServerPage } from '@/types/management';
import type { TranslationKey } from '@/i18n/dictionary';
const { ordering } = useTableSort();
const props = defineProps<
  FinanceData & {
    filters: { month: string; search?: string; status?: string };
    base: string;
    platform: boolean;
    today: string;
    canManage: boolean;
    management: ManagementContext;
  }
>();
const { t, locale, number } = usePreferences();
const money = (value: string) => `${financeMoney(value, locale.value)} ${t('fnCurrency')}`;
const kinds: Record<FeeKind, TranslationKey> = {
  monthly: 'fnMonthly',
  session: 'fnSession',
  course: 'fnCourse',
};
const states: Record<FinanceStatus, TranslationKey> = {
  paid: 'fnPaid',
  unpaid: 'fnUnpaid',
  partial: 'fnPartial',
  no_due: 'fnNoDue',
  unconfigured: 'fnUnconfigured',
};
const categoryKeys: Record<string, TranslationKey> = {
  rent: 'fnRent',
  transport: 'fnTransport',
  materials: 'fnMaterials',
  salaries: 'fnSalaries',
  hosting: 'fnHosting',
  marketing: 'fnMarketing',
  utilities: 'fnUtilities',
  other: 'fnOther',
  student_fee: 'fnReceipt',
  platform_income: 'fnIncome',
};
function categoriesKey(key: string): TranslationKey {
  return categoryKeys[key] ?? 'fnOther';
}
const month = ref(props.filters.month),
  search = ref(props.filters.search ?? ''),
  status = ref(props.filters.status ?? ''),
  selected = ref<number[]>([]);
const error = ref(''),
  notice = ref(''),
  busy = ref(false),
  syncing = ref(false),
  open = ref(false);
type Mode = 'plan' | 'receipt' | 'expense' | 'void' | 'adjust' | 'stop';
const mode = ref<Mode>('plan'),
  student = ref<FinanceStudent | null>(null),
  entry = ref<FinanceEntry | null>(null),
  charge = ref<FinanceCharge | null>(null);
const syncCursor = ref(0);
const form = ref({
  amount: '',
  paid_on: props.today,
  starts_on: props.today,
  kind: 'monthly' as FeeKind,
  label: '',
  category: 'materials',
  description: '',
  reason: '',
  confirmed: false,
  request_key: '',
  expected_plans: {} as Record<string, number | null>,
  expected_plan_id: null as number | null,
});
const allSelected = computed(
  () =>
    !!props.students?.data.length &&
    props.students.data.filter((s) => !s.archived).every((s) => selected.value.includes(s.id)),
);
const title = computed(() =>
  t(
    mode.value === 'stop'
      ? 'fnStop'
      : mode.value === 'plan'
        ? 'fnPlan'
        : mode.value === 'receipt'
          ? props.platform
            ? 'fnIncome'
            : 'fnReceipt'
          : mode.value === 'expense'
            ? 'fnExpense'
            : mode.value === 'void'
              ? 'fnVoid'
              : 'fnAdjust',
  ),
);
function filter() {
  router.get(
    `${props.base}/finance`,
    { month: month.value, search: search.value, status: status.value, ...ordering() },
    { replace: true, preserveState: true, preserveScroll: true },
  );
}
watch(
  () => props.students,
  () => (selected.value = []),
);
function edit(next: Mode, row?: FinanceStudent | FinanceEntry | FinanceCharge) {
  mode.value = next;
  student.value =
    (next === 'plan' || next === 'receipt' || next === 'stop') && row
      ? (row as FinanceStudent)
      : null;
  entry.value = next === 'void' ? (row as FinanceEntry) : null;
  charge.value = next === 'adjust' ? (row as FinanceCharge) : null;
  form.value = {
    amount:
      next === 'receipt'
        ? (student.value?.balance ?? '')
        : next === 'adjust'
          ? charge.value!.amount
          : (student.value?.plan?.amount ?? ''),
    paid_on: props.today,
    starts_on: props.today,
    kind: student.value?.plan?.kind ?? 'monthly',
    label: student.value?.plan?.label ?? '',
    category: 'materials',
    description: '',
    reason: '',
    confirmed: false,
    request_key: financeRequestKey(),
    expected_plans: Object.fromEntries(
      (student.value ? [student.value.id] : selected.value).map((id) => [
        id,
        props.students?.data.find((row) => row.id === id)?.plan?.id ?? null,
      ]),
    ),
    expected_plan_id: student.value?.plan?.id ?? null,
  };
  error.value = '';
  open.value = true;
}
async function save() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    const endpoint =
      mode.value === 'void'
        ? `${entry.value!.id}/void`
        : mode.value === 'adjust'
          ? `${charge.value!.id}/adjust`
          : mode.value;
    const payload =
      mode.value === 'plan'
        ? {
            student_ids: student.value ? [student.value.id] : selected.value,
            kind: form.value.kind,
            amount: form.value.amount,
            starts_on: form.value.starts_on,
            label: form.value.label,
            confirmed: form.value.confirmed,
            request_key: form.value.request_key,
            expected_plans: form.value.expected_plans,
          }
        : mode.value === 'stop'
          ? {
              student_id: student.value!.id,
              expected_plan_id: form.value.expected_plan_id,
              reason: form.value.reason,
              confirmed: form.value.confirmed,
            }
          : mode.value === 'void'
            ? { reason: form.value.reason, confirmed: form.value.confirmed }
            : mode.value === 'adjust'
              ? {
                  amount: form.value.amount,
                  reason: form.value.reason,
                  expected_revision: charge.value!.revision,
                  confirmed: form.value.confirmed,
                }
              : {
                  amount: form.value.amount,
                  paid_on: form.value.paid_on,
                  description:
                    form.value.description.trim() ||
                    (mode.value === 'expense' ? t(categoriesKey(form.value.category)) : ''),
                  request_key: form.value.request_key,
                  ...(mode.value === 'expense'
                    ? { category: form.value.category }
                    : !props.platform
                      ? { student_id: student.value!.id }
                      : {}),
                };
    const result = await examPost(`${props.base}/finance/${endpoint}`, payload);
    if (!result?.saved) throw new Error(t('fnFailure'));
    open.value = false;
    if (mode.value === 'plan' && !props.platform) {
      await sync();
      return;
    }
    notice.value = 'fnSaved';
    await new Promise<void>((resolve) => router.reload({ onFinish: () => resolve() }));
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('fnFailure');
  } finally {
    busy.value = false;
  }
}
async function sync(quiet = false) {
  if (syncing.value) return;
  syncing.value = true;
  error.value = '';
  let after = syncCursor.value;
  try {
    for (let count = 0; count < 100; count++) {
      const result = await examPost(`${props.base}/finance/sync`, { after });
      if (typeof result?.more !== 'boolean' || typeof result?.after !== 'number')
        throw new Error(t('fnFailure'));
      after = result.after;
      syncCursor.value = after;
      if (!result.more) {
        syncCursor.value = 0;
        if (!quiet) notice.value = 'fnSaved';
        await new Promise<void>((resolve) => router.reload({ onFinish: () => resolve() }));
        return;
      }
    }
    notice.value = 'fnMoreSync';
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('fnFailure');
  } finally {
    syncing.value = false;
  }
}
const detailsOpen = ref(false),
  detailsBusy = ref(false),
  detailsError = ref(''),
  charges = ref<ServerPage<FinanceCharge> | null>(null),
  detailsStudent = ref<FinanceStudent | null>(null);
let request: AbortController | null = null;
async function details(row: FinanceStudent, url?: string) {
  request?.abort();
  request = new AbortController();
  const current = request;
  detailsStudent.value = row;
  detailsOpen.value = true;
  detailsBusy.value = true;
  detailsError.value = '';
  charges.value = null;
  try {
    const response = await fetch(url ?? `${props.base}/finance/students/${row.id}/charges`, {
      headers: { Accept: 'application/json' },
      cache: 'no-store',
      signal: current.signal,
    });
    if (!response.ok) throw Error();
    const data = await response.json();
    if (!current.signal.aborted) charges.value = data.charges;
  } catch {
    if (!current.signal.aborted) detailsError.value = t('fnFailure');
  } finally {
    if (!current.signal.aborted) detailsBusy.value = false;
  }
}
watch(detailsOpen, (value) => {
  if (!value) {
    request?.abort();
    charges.value = null;
    detailsStudent.value = null;
  }
});
function clear() {
  request?.abort();
  charges.value = null;
  detailsStudent.value = null;
  detailsOpen.value = false;
  open.value = false;
  form.value.description = '';
  form.value.reason = '';
}
const remove = router.on('start', clear);
onMounted(() => {
  window.addEventListener('pagehide', clear);
  if (!props.platform && props.canManage) void sync(true);
});
onBeforeUnmount(() => {
  clear();
  remove();
  window.removeEventListener('pagehide', clear);
});
</script>
<template>
  <Head :title="t(platform ? 'fnPlatform' : 'fnTitle')" />
  <DashboardLayout
    active="finance"
    :admin="management.admin"
    :title="t(platform ? 'fnPlatform' : 'fnTitle')"
  >
    <div class="space-y-6">
      <PageHeader
        :title="t(platform ? 'fnPlatform' : 'fnTitle')"
        :description="t(platform ? 'fnPlatformCopy' : 'fnCopy')"
        :eyebrow="management.name[locale]"
      >
        <div v-if="canManage" class="flex flex-wrap gap-2">
          <Button v-if="!platform" variant="outline" :disabled="syncing || busy" @click="sync()"
            ><RefreshCw
              :class="['size-4', syncing && 'animate-spin motion-reduce:animate-none']"
            />{{ t(syncing ? 'fnSyncing' : 'fnSync') }}</Button
          >
          <Button v-if="platform" variant="outline" @click="edit('receipt')"
            ><Plus class="size-4" />{{ t('fnIncome') }}</Button
          >
          <Button :disabled="syncing || busy" @click="edit('expense')"
            ><Plus class="size-4" />{{ t('fnExpense') }}</Button
          >
        </div>
      </PageHeader>
      <p v-if="notice" role="status" class="rounded-xl bg-success-soft p-3 text-sm text-success">
        {{ t(notice as TranslationKey) }}
      </p>
      <p
        v-if="error && !open"
        role="alert"
        class="rounded-xl bg-danger-soft p-3 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <FilterBar @apply="filter">
        <label class="w-full space-y-2 text-sm sm:w-auto"
          ><span>{{ t('fnMonth') }}</span
          ><DateField
            v-model="month"
            type="month"
            :max="today.slice(0, 7)"
            required
            class="field-input"
        /></label>
        <label v-if="!platform" class="w-full min-w-0 flex-1 space-y-2 text-sm sm:w-auto"
          ><span>{{ t('fnSearch') }}</span
          ><input v-model="search" type="search" maxlength="100" class="field-input"
        /></label>
        <label v-if="!platform" class="space-y-2 text-sm"
          ><span>{{ t('stStatus') }}</span
          ><select v-model="status" class="field-input">
            <option value="">{{ t('fnAll') }}</option>
            <option
              v-for="value in ['paid', 'partial', 'unpaid', 'unconfigured'] as const"
              :key="value"
              :value="value"
            >
              {{ t(states[value]) }}
            </option>
          </select></label
        >
      </FilterBar>
      <div
        :class="[
          'finance-kpis grid grid-cols-2 gap-3',
          platform ? 'lg:grid-cols-3' : 'lg:grid-cols-5',
        ]"
      >
        <StatCard
          v-if="!platform"
          :label="t('fnDue')"
          :value="money(summary.due)"
          :icon="WalletCards"
          compact
        />
        <StatCard
          :label="t('fnReceived')"
          :value="money(summary.received)"
          :icon="CircleDollarSign"
          compact
          tone="success"
        />
        <StatCard
          v-if="!platform"
          :label="t('fnBalance')"
          :value="money(summary.balance)"
          :icon="Receipt"
          compact
          tone="warning"
        />
        <StatCard
          :label="t('fnExpenses')"
          :value="money(summary.expenses)"
          :icon="WalletCards"
          compact
          tone="neutral"
        />
        <StatCard
          :label="t('fnNet')"
          :value="money(summary.net)"
          :hint="t('fnNetHelp')"
          :icon="TrendingUp"
          compact
          :tone="summary.net.startsWith('-') ? 'warning' : 'success'"
          class="col-span-2 lg:col-span-1"
        />
      </div>
      <p class="text-xs leading-relaxed text-muted-foreground">
        {{ t(platform ? 'fnNetHelp' : 'fnReportHelp') }}
      </p>
      <section v-if="students" class="panel overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b p-4">
          <div class="space-y-1">
            <h2 class="font-semibold">{{ t('students') }}</h2>
            <p class="text-xs text-muted-foreground">
              {{ number(summary.paid_count) }} {{ t('fnPaid') }} ·
              {{ number(summary.partial_count) }} {{ t('fnPartial') }} ·
              {{ number(summary.unpaid_count) }} {{ t('fnUnpaid') }}
            </p>
          </div>
          <Button
            v-if="canManage"
            variant="outline"
            :disabled="!selected.length || syncing"
            @click="edit('plan')"
            ><Settings2 class="size-4" />{{ t('fnPlan')
            }}<span v-if="selected.length">({{ number(selected.length) }})</span></Button
          >
        </div>
        <p class="border-b bg-muted/30 p-4 text-xs leading-relaxed text-muted-foreground">
          {{ t('fnNotSetupHelp') }}
        </p>
        <EmptyState
          v-if="!students.data.length"
          :title="t('fnEmptyStudents')"
          :description="t('fnEmptyHint')"
        />
        <div v-else class="overflow-x-auto">
          <table class="data-table finance-table" role="table">
            <thead>
              <tr role="row">
                <th role="columnheader" class="p-3">
                  <input
                    type="checkbox"
                    :aria-label="t('stSelectPage')"
                    :checked="allSelected"
                    @change="
                      selected = allSelected
                        ? []
                        : students.data.filter((s) => !s.archived).map((s) => s.id)
                    "
                  />
                </th>
                <th
                  v-for="key in [
                    'students',
                    'fnPlanColumn',
                    'fnDue',
                    'fnPaidTotal',
                    'fnBalance',
                    'stStatus',
                    'stActions',
                  ]"
                  :key="key"
                  class="px-3 py-3 text-start"
                >
                  <SortHeading
                    v-if="
                      ['students', 'fnPlanColumn', 'fnDue', 'fnPaidTotal', 'fnBalance'].includes(
                        key,
                      )
                    "
                    :column="key"
                    :label="t(key as TranslationKey)"
                  /><template v-else>{{ t(key as TranslationKey) }}</template>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in students.data" :key="row.id" role="row">
                <td role="cell" class="p-3">
                  <input
                    v-model="selected"
                    type="checkbox"
                    :value="row.id"
                    :disabled="row.archived"
                    :aria-label="`${t('stSelect')} ${row.name[locale]}`"
                    class="accent-primary"
                  />
                </td>
                <td role="cell" class="px-3 py-3">
                  <p class="break-words font-semibold">{{ row.name[locale] }}</p>
                  <p class="mt-1 break-all text-xs text-muted-foreground" dir="ltr">
                    {{ row.username }}
                  </p>
                  <span v-if="row.archived" class="text-xs text-muted-foreground">{{
                    t('stArchived')
                  }}</span>
                </td>
                <td role="cell" class="px-3 py-3 text-xs">
                  <template v-if="row.plan"
                    ><p>{{ t(kinds[row.plan.kind]) }}</p>
                    <bdi class="mt-1 block text-muted-foreground">{{
                      money(row.plan.amount)
                    }}</bdi></template
                  ><span v-else class="text-muted-foreground">{{
                    t(row.due !== '0.00' ? 'fnStopped' : 'fnUnconfigured')
                  }}</span>
                </td>
                <td role="cell" :data-label="t('fnDue')" class="px-3 py-3">
                  <bdi>{{ money(row.due) }}</bdi>
                </td>
                <td role="cell" :data-label="t('fnPaidTotal')" class="px-3 py-3">
                  <bdi>{{ money(row.paid) }}</bdi>
                </td>
                <td role="cell" :data-label="t('fnBalance')" class="px-3 py-3 font-semibold">
                  <bdi>{{ money(row.balance) }}</bdi>
                </td>
                <td role="cell" class="px-3 py-3">
                  <StatusBadge
                    :label="t(states[row.status])"
                    :tone="
                      row.status === 'paid'
                        ? 'success'
                        : row.status === 'unpaid' || row.status === 'partial'
                          ? 'warning'
                          : 'neutral'
                    "
                  />
                </td>
                <td role="cell" class="px-3 py-3">
                  <div class="flex items-center gap-1">
                    <ActionButton
                      v-if="canManage && row.balance !== '0.00'"
                      :icon="CircleDollarSign"
                      :label="`${t('fnReceipt')}: ${row.name[locale]}`"
                      :disabled="syncing || busy"
                      @click="edit('receipt', row)"
                    /><ActionButton
                      v-if="canManage && !row.archived"
                      :icon="Settings2"
                      :label="`${t('fnPlan')}: ${row.name[locale]}`"
                      :disabled="syncing || busy"
                      @click="edit('plan', row)"
                    /><ActionButton
                      v-if="canManage && row.plan && !row.archived"
                      :icon="Pause"
                      :label="`${t('fnStop')}: ${row.name[locale]}`"
                      :disabled="syncing || busy"
                      @click="edit('stop', row)"
                    /><ActionButton
                      :icon="Eye"
                      :label="`${t('fnDetails')}: ${row.name[locale]}`"
                      :disabled="syncing || busy"
                      @click="details(row)"
                    />
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ServerPagination :page="students" />
      </section>
      <div class="grid gap-5 lg:grid-cols-[1fr_2fr]">
        <section class="panel p-5">
          <h2 class="mb-4 font-semibold">{{ t('fnBreakdown') }}</h2>
          <p v-if="!categories.length" class="text-sm text-muted-foreground">
            {{ t('fnEmptyExpenses') }}
          </p>
          <dl v-else class="space-y-4">
            <div
              v-for="item in categories"
              :key="item.category"
              class="flex flex-wrap justify-between gap-2 text-sm"
            >
              <dt>{{ t(categoriesKey(item.category)) }}</dt>
              <dd>
                <bdi>{{ money(item.amount) }}</bdi>
              </dd>
            </div>
          </dl>
        </section>
        <section class="panel overflow-hidden">
          <h2 class="border-b p-4 font-semibold">{{ t('fnTransactions') }}</h2>
          <EmptyState
            v-if="!entries.data.length"
            :title="t('fnEmptyEntries')"
            :description="t('fnEmptyHint')"
          />
          <div v-else class="data-list">
            <article
              v-for="row in entries.data"
              :key="row.id"
              class="data-row flex items-center justify-between gap-3"
            >
              <div class="min-w-0">
                <p class="text-sm font-medium">
                  {{ row.student?.[locale] ?? row.description ?? t(categoriesKey(row.category)) }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                  <bdi>{{ calendarDate(row.paid_on, locale) }}</bdi> ·
                  {{ t(categoriesKey(row.category))
                  }}<span v-if="row.voided"> · {{ t('fnVoided') }}</span>
                </p>
                <p v-if="row.void_reason" class="mt-1 break-words text-xs text-muted-foreground">
                  {{ row.void_reason }}
                </p>
              </div>
              <div class="flex shrink-0 items-center gap-1">
                <bdi
                  :class="
                    row.voided
                      ? 'text-muted-foreground line-through'
                      : row.kind === 'receipt'
                        ? 'text-success'
                        : 'text-destructive'
                  "
                  >{{ row.kind === 'expense' ? '−' : '+' }}{{ money(row.amount) }}</bdi
                ><ActionButton
                  v-if="canManage && !row.voided"
                  :icon="Undo2"
                  :label="t('fnVoid')"
                  destructive
                  @click="edit('void', row)"
                />
              </div>
            </article>
          </div>
          <ServerPagination :page="entries" />
        </section>
      </div>
    </div>
    <PreviewOverlay
      v-model:open="detailsOpen"
      :title="t('fnDetails')"
      :description="detailsStudent?.name[locale] ?? ''"
      wide
    >
      <LoadingSkeleton v-if="detailsBusy" />
      <p v-else-if="detailsError" role="alert">{{ detailsError }}</p>
      <template v-else-if="charges"
        ><p v-if="!charges.data.length" class="text-sm text-muted-foreground">
          {{ t('fnNoCharges') }}
        </p>
        <div v-else class="data-list">
          <article
            v-for="row in charges.data"
            :key="row.id"
            class="data-row flex flex-wrap items-center justify-between gap-3"
          >
            <div>
              <p class="text-sm font-medium">
                {{ t(kinds[row.kind]) }} · <bdi>{{ calendarDate(row.due_on, locale) }}</bdi>
              </p>
              <p class="mt-1 text-xs text-muted-foreground">
                {{ t('fnPaidTotal') }}: <bdi>{{ money(row.paid) }}</bdi>
              </p>
            </div>
            <div class="flex items-center gap-2">
              <bdi>{{ money(row.amount) }}</bdi
              ><ActionButton
                v-if="canManage"
                :icon="Pencil"
                :label="t('fnAdjust')"
                @click="edit('adjust', row)"
              />
            </div>
          </article>
        </div>
        <div class="mt-4 flex justify-between gap-2">
          <Button
            v-if="charges.prev_page_url"
            variant="outline"
            @click="details(detailsStudent!, charges.prev_page_url)"
            >{{ t('previous') }}</Button
          ><Button
            v-if="charges.next_page_url"
            variant="outline"
            @click="details(detailsStudent!, charges.next_page_url)"
            >{{ t('next') }}</Button
          >
        </div></template
      >
    </PreviewOverlay>
    <PreviewOverlay v-model:open="open" :title="title" :description="student?.name[locale] ?? ''">
      <form id="finance-form" class="space-y-5" @submit.prevent="save">
        <p v-if="error" role="alert" class="rounded-xl bg-danger-soft p-3 text-sm text-destructive">
          {{ error }}
        </p>
        <div v-if="mode === 'expense' || mode === 'receipt'" class="finance-entry-summary">
          <component :is="mode === 'expense' ? Receipt : CircleDollarSign" aria-hidden="true" />
          <div>
            <p class="font-semibold">{{ title }}</p>
            <p class="text-xs text-muted-foreground">
              {{ student?.name[locale] ?? management.name[locale] }}
            </p>
          </div>
        </div>
        <fieldset :disabled="busy" class="grid gap-5 sm:grid-cols-2 finance-entry-fields">
          <template v-if="mode === 'plan'"
            ><p class="text-sm leading-relaxed text-muted-foreground">{{ t('fnPlanHelp') }}</p>
            <p v-if="!student" class="text-sm">
              {{ t('fnSelected') }}: {{ number(selected.length) }}
            </p>
            <label class="block space-y-2 text-sm"
              ><span>{{ t('fnKind') }}</span
              ><select v-model="form.kind" class="field-input">
                <option
                  v-for="value in ['monthly', 'session', 'course'] as const"
                  :key="value"
                  :value="value"
                >
                  {{ t(kinds[value]) }}
                </option>
              </select></label
            >
            <p
              v-if="form.kind === 'course'"
              class="rounded-xl bg-warning-soft p-3 text-sm text-warning"
            >
              {{ t('fnCourseWarning') }}
            </p></template
          >
          <label
            v-if="mode !== 'void' && mode !== 'stop'"
            class="block space-y-2 text-sm sm:col-span-2"
            ><span>{{ t('fnAmount') }}</span
            ><input
              v-model="form.amount"
              type="text"
              inputmode="decimal"
              dir="ltr"
              required
              class="field-input finance-amount"
          /></label>
          <template v-if="mode === 'plan'"
            ><label class="block space-y-2 text-sm"
              ><span>{{ t('fnFrom') }}</span
              ><DateField
                v-model="form.starts_on"
                type="date"
                :max="today"
                required
                class="field-input" /></label
            ><FormField v-model="form.label" :label="t('fnLabel')" :maxlength="120"
          /></template>
          <template v-if="mode === 'receipt' || mode === 'expense'"
            ><label class="block space-y-2 text-sm"
              ><span>{{ t('fnDate') }}</span
              ><DateField
                v-model="form.paid_on"
                type="date"
                :max="today"
                required
                class="field-input" /></label
            ><label v-if="mode === 'expense'" class="block space-y-2 text-sm"
              ><span>{{ t('fnCategory') }}</span
              ><select v-model="form.category" class="field-input">
                <option
                  v-for="value in [
                    'rent',
                    'transport',
                    'materials',
                    'salaries',
                    'hosting',
                    'marketing',
                    'utilities',
                    'other',
                  ]"
                  :key="value"
                  :value="value"
                >
                  {{ t(categoriesKey(value)) }}
                </option>
              </select></label
            ><FormField
              v-model="form.description"
              :label="t('fnDescription')"
              :placeholder="mode === 'expense' ? t(categoriesKey(form.category)) : ''"
              :required="mode !== 'expense' && platform"
              :maxlength="240"
          /></template>
          <template v-if="mode === 'void' || mode === 'adjust' || mode === 'stop'"
            ><p class="text-sm leading-relaxed text-muted-foreground">
              {{
                t(mode === 'void' ? 'fnVoidHelp' : mode === 'stop' ? 'fnStopHelp' : 'fnAdjustHelp')
              }}
            </p>
            <FormField v-model="form.reason" :label="t('fnReason')" required :maxlength="240"
          /></template>
          <label
            v-if="mode === 'plan' || mode === 'void' || mode === 'adjust' || mode === 'stop'"
            class="flex items-start gap-2 text-sm"
            ><input
              v-model="form.confirmed"
              type="checkbox"
              required
              class="mt-1 size-4 accent-primary"
            /><span>{{ t(mode === 'plan' ? 'fnConfirmPlan' : 'stConfirm') }}</span></label
          >
        </fieldset>
      </form>
      <template #footer
        ><Button variant="outline" :disabled="busy" @click="open = false">{{ t('cancel') }}</Button
        ><Button
          form="finance-form"
          type="submit"
          :disabled="busy"
          :variant="mode === 'void' ? 'destructive' : 'default'"
          >{{ t(busy ? 'loading' : 'fnSave') }}</Button
        ></template
      >
    </PreviewOverlay>
  </DashboardLayout>
</template>
