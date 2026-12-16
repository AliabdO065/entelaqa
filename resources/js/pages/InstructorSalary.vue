<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { WalletCards, Calculator, CheckCheck } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import TeamNavigation from '@/components/TeamNavigation.vue';
import FilterBar from '@/components/FilterBar.vue';
import EmptyState from '@/components/EmptyState.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import DateField from '@/components/DateField.vue';
import { Button } from '@/components/ui/button';
import { calendarDate, dateFormatter } from '@/lib/datePresentation';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext, ServerPage } from '@/types/management';
import type {
  SalaryTeacher,
  SalaryQuote,
  SalaryStatement,
  SalaryBasis,
} from '@/types/academy-services';
const props = defineProps<{
  teachers: ServerPage<SalaryTeacher>;
  teacher: SalaryTeacher | null;
  quote: SalaryQuote | null;
  statement: SalaryStatement | null;
  plan: { basis: SalaryBasis; rate: string; revision: number } | null;
  month: string;
  closedMonth: boolean;
  canManage: boolean;
  base: string;
  management: ManagementContext;
}>();
const { t, locale, number } = usePreferences();
const teacher = ref(props.teacher?.id.toString() ?? ''),
  month = ref(props.month),
  open = ref(false),
  confirm = ref(false);
const plan = useForm({
  teacher_id: props.teacher?.id ?? 0,
  month: props.month,
  basis: (props.plan?.basis ?? props.quote?.basis ?? 'monthly') as SalaryBasis,
  rate: props.plan?.rate ?? props.quote?.rate ?? '',
  expected_revision: props.plan?.revision ?? 0,
});
const pay = useForm({
  teacher_id: 0,
  month: '',
  quote: '',
  confirmed: true,
  request_key: crypto.randomUUID(),
});
watch(
  () => [props.teacher, props.month, props.plan, props.quote] as const,
  () => {
    plan.reset();
    plan.teacher_id = props.teacher?.id ?? 0;
    plan.month = props.month;
    plan.basis = props.plan?.basis ?? props.quote?.basis ?? 'monthly';
    plan.rate = props.plan?.rate ?? props.quote?.rate ?? '';
    plan.expected_revision = props.plan?.revision ?? 0;
    pay.request_key = crypto.randomUUID();
  },
);
function filter() {
  router.get(
    props.base + '/teachers/payroll',
    { teacher: teacher.value, month: month.value },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function save() {
  plan.post(props.base + '/teachers/payroll/plan', {
    preserveScroll: true,
    onSuccess: () => {
      open.value = false;
    },
  });
}
function payout() {
  if (!props.teacher || !props.quote) return;
  pay.teacher_id = props.teacher.id;
  pay.month = props.month;
  pay.quote = props.quote.quote;
  pay.post(props.base + '/teachers/payroll/pay', {
    preserveScroll: true,
    onSuccess: () => {
      confirm.value = false;
    },
  });
}
function amount(value: string) {
  return number(Number(value), { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function basis(value: SalaryBasis) {
  return t(value === 'monthly' ? 'slMonthly' : value === 'session' ? 'slSession' : 'slPercentage');
}
</script>
<template>
  <Head :title="t('slTitle')" />
  <DashboardLayout
    :active="canManage ? 'team' : 'salary'"
    :title="t('slTitle')"
    :admin="management.admin"
    ><div class="space-y-6">
      <PageHeader :title="t('slTitle')" :description="t('slCopy')"
        ><Button
          v-if="canManage && teacher"
          variant="outline"
          @click="
            plan.clearErrors();
            open = true;
          "
          ><Calculator class="size-4" />{{ t('slConfigure') }}</Button
        ></PageHeader
      >
      <TeamNavigation v-if="canManage" :base="base" active="salary" />
      <FilterBar @apply="filter"
        ><label v-if="canManage" class="space-y-2 text-sm"
          ><span>{{ t('acTeacher') }}</span
          ><select v-model="teacher" class="field-input">
            <option v-for="member in teachers.data" :key="member.id" :value="member.id">
              {{ member.name[locale] }}
            </option>
          </select></label
        ><label class="block space-y-2 text-sm"
          ><span>{{ t('slMonth') }}</span
          ><DateField v-model="month" type="month" :aria-label="t('slMonth')" /></label></FilterBar
      ><ServerPagination v-if="canManage && teachers.last_page > 1" :page="teachers" />
      <EmptyState v-if="!teacher" :title="t('slEmpty')" :description="t('slCopy')" />
      <section v-else class="panel overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b p-5 sm:p-7">
          <div>
            <p class="text-sm text-muted-foreground">
              {{ t('slMonth') }} &middot;
              <bdi>{{
                dateFormatter(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
                  new Date(month + '-01T12:00:00Z'),
                )
              }}</bdi>
            </p>
            <h2 class="mt-2 text-xl font-semibold">{{ props.teacher?.name[locale] }}</h2>
          </div>
          <WalletCards class="size-8 text-primary-ink" />
        </div>
        <template v-if="statement || quote"
          ><div class="grid gap-5 p-5 sm:grid-cols-3 sm:p-7">
            <div>
              <p class="text-sm text-muted-foreground">{{ t('slMethod') }}</p>
              <p class="mt-2 font-semibold">{{ basis((statement || quote)!.basis) }}</p>
              <p class="mt-1 text-xs text-muted-foreground">
                {{ t('slRate') }}: {{ amount((statement || quote)!.rate)
                }}{{ (statement || quote)!.basis === 'percentage' ? '%' : '' }}
              </p>
            </div>
            <div>
              <p class="text-sm text-muted-foreground">
                {{ t((statement || quote)!.basis === 'percentage' ? 'slCollected' : 'slCount') }}
              </p>
              <p class="mt-2 text-xl font-semibold">
                {{
                  (statement || quote)!.basis === 'percentage'
                    ? amount((statement || quote)!.basis_amount)
                    : number((statement || quote)!.units)
                }}
              </p>
            </div>
            <div class="rounded-2xl bg-primary-soft p-4">
              <p class="text-sm text-primary-ink">
                {{ t(statement ? 'slRecorded' : 'slEstimated') }}
              </p>
              <p class="mt-2 text-3xl font-semibold text-primary-ink" dir="ltr">
                {{ amount((statement || quote)!.amount) }}
              </p>
              <p class="mt-2 text-xs text-primary-ink">{{ t('slCurrency') }}</p>
            </div>
          </div>
          <div class="border-t p-5 sm:px-7">
            <p class="text-sm leading-relaxed text-muted-foreground">
              {{ t('slCalculationHelp') }}
            </p>
            <p
              v-if="statement"
              class="mt-4 inline-flex items-center gap-2 text-sm font-semibold"
              :class="statement.voided_at ? 'text-destructive' : 'text-success'"
            >
              <CheckCheck class="size-4" />{{ t(statement.voided_at ? 'slVoided' : 'slPaid') }}
              &middot;
              {{ calendarDate(statement.paid_on, locale) }}
            </p>
            <p v-else-if="!closedMonth" class="mt-4 text-sm text-muted-foreground">
              {{ t('slOpenMonth') }}
            </p>
            <Button
              v-else-if="canManage && quote && Number(quote.amount) > 0"
              class="mt-4"
              @click="confirm = true"
              >{{ t('slPay') }}</Button
            >
          </div></template
        ><EmptyState v-else :title="t('slNoPlan')" :description="t('slCopy')" />
      </section>
      <p class="text-xs leading-relaxed text-muted-foreground">{{ t('slPrivacy') }}</p>
    </div>
    <PreviewOverlay v-model:open="open" :title="t('slConfigure')" :description="t('slPlanHelp')"
      ><form class="space-y-5" @submit.prevent="save">
        <p v-for="error in plan.errors" :key="error" role="alert" class="text-sm text-destructive">
          {{ error }}
        </p>
        <label class="block space-y-2 text-sm"
          ><span>{{ t('slEffective') }}</span
          ><DateField
            v-model="plan.month"
            type="month"
            :aria-label="t('slEffective')"
            required /></label
        ><label class="block space-y-2 text-sm"
          ><span>{{ t('slMethod') }}</span
          ><select v-model="plan.basis" class="field-input">
            <option value="monthly">{{ t('slMonthly') }}</option>
            <option value="session">{{ t('slSession') }}</option>
            <option value="percentage">{{ t('slPercentage') }}</option>
          </select></label
        ><label class="block space-y-2 text-sm"
          ><span>{{ t('slRate') }}</span
          ><input
            v-model="plan.rate"
            type="number"
            min="0"
            :max="plan.basis === 'percentage' ? 100 : 99999999.99"
            step="0.01"
            required
            class="field-input"
            dir="ltr" /></label
        ><Button type="submit" class="w-full" :disabled="plan.processing">{{ t('slSave') }}</Button>
      </form></PreviewOverlay
    >
    <PreviewOverlay v-model:open="confirm" :title="t('slPay')" :description="t('slPayHelp')"
      ><form class="space-y-5" @submit.prevent="payout">
        <p v-for="error in pay.errors" :key="error" role="alert" class="text-sm text-destructive">
          {{ error }}
        </p>
        <p class="rounded-xl bg-primary-soft p-4 text-xl font-semibold text-primary-ink">
          {{ props.teacher?.name[locale] }} &middot; {{ quote ? amount(quote.amount) : '' }}
        </p>
        <Button type="submit" :disabled="pay.processing">{{ t('confirm') }}</Button>
      </form></PreviewOverlay
    >
  </DashboardLayout>
</template>
