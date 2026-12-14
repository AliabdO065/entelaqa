<script setup lang="ts">
import SortHeading from '@/components/SortHeading.vue';
import { useTableSort } from '@/composables/useTableSort';
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { ref } from 'vue';
import { Mail, MessageCircle, Phone, ArrowUpRight } from '@lucide/vue';
import { Head, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagementContext, ServerPage } from '@/types/management';
import type { TranslationKey } from '@/i18n/dictionary';
interface Lead {
  id: number;
  name: string;
  mobile: string;
  email: string | null;
  inquiry_type: string;
  message: string;
  status: string;
  private_notes: string | null;
  revision: number;
  created_at: string;
}
const { ordering } = useTableSort();
const props = defineProps<{
  leads: ServerPage<Lead>;
  filters: { search?: string; status?: string };
  base: string;
  management: ManagementContext;
  canManage: boolean;
}>();
const { t, locale } = usePreferences();
const statuses: Record<string, TranslationKey> = {
    new: 'ctNew',
    contacted: 'ctContacted',
    converted: 'ctConverted',
    closed: 'ctClosed',
  },
  types: Record<string, TranslationKey> = {
    student: 'publicStudent',
    teacher: 'publicTeacher',
    parent: 'publicParent',
    other: 'publicOther',
  };
const search = ref(props.filters.search ?? ''),
  filter = ref(props.filters.status ?? ''),
  selected = ref<Lead | null>(null),
  open = ref(false),
  status = ref('new'),
  notes = ref(''),
  error = ref(''),
  busy = ref(false);
function apply() {
  router.get(
    `${props.base}/contact`,
    { search: search.value, status: filter.value, ...ordering() },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function edit(lead: Lead) {
  selected.value = lead;
  status.value = lead.status;
  notes.value = lead.private_notes ?? '';
  error.value = '';
  open.value = true;
}
async function save() {
  if (!selected.value) return;
  busy.value = true;
  error.value = '';
  try {
    await examPost(`${props.base}/contact/${selected.value.id}`, {
      status: status.value,
      private_notes: notes.value,
      revision: selected.value.revision,
    });
    open.value = false;
    notes.value = '';
    selected.value = null;
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('mgError');
  } finally {
    busy.value = false;
  }
}
function date(v: string) {
  return dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(v));
}
</script>
<template>
  <Head :title="t('ctTitle')" /><DashboardLayout
    active="contact"
    :admin="management.admin"
    :title="t('ctTitle')"
    ><div class="space-y-6">
      <PageHeader
        :title="t('ctTitle')"
        :description="management.name[locale]"
        :eyebrow="t('ctScope')"
      />
      <FilterBar @apply="apply">
        <label class="block min-w-0 space-y-2 text-sm sm:min-w-48 sm:flex-1"
          ><span>{{ t('ctSearch') }}</span
          ><input v-model="search" type="search" maxlength="100" class="field-input" /></label
        ><label class="block min-w-0 space-y-2 text-sm"
          ><span>{{ t('ctStatus') }}</span
          ><select v-model="filter" class="field-input" :aria-label="t('ctStatus')">
            <option value="">{{ t('ctAll') }}</option>
            <option v-for="(key, value) in statuses" :key="value" :value="value">
              {{ t(key) }}
            </option>
          </select></label
        >
      </FilterBar>
      <div class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
        <SortHeading column="created_at" :label="t('fnDate')" /><SortHeading
          column="name"
          :label="t('publicFullName')"
        /><SortHeading column="status" :label="t('ctStatus')" />
      </div>
      <EmptyState v-if="!leads.data.length" :title="t('ctEmpty')" :description="t('ctEmptyCopy')" />
      <div v-else class="grid gap-4 md:grid-cols-2">
        <article
          v-for="lead in leads.data"
          :key="lead.id"
          class="inquiry-card panel min-w-0 space-y-4 break-words p-5"
        >
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="flex items-center gap-3 font-semibold">
              <span
                class="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary-ink"
                ><MessageCircle class="size-5" /></span
              >{{ lead.name }}
            </h2>
            <span class="rounded-lg bg-primary-soft px-3 py-1 text-xs text-primary-ink">{{
              t(statuses[lead.status] ?? 'ctNew')
            }}</span>
          </div>
          <div class="flex flex-wrap gap-3 text-sm">
            <a :href="`tel:${lead.mobile}`" class="text-primary-ink" dir="ltr"
              ><Phone class="me-1 inline size-3.5" />{{ lead.mobile }}</a
            ><span class="text-muted-foreground">{{
              t(types[lead.inquiry_type] ?? 'publicOther')
            }}</span>
          </div>
          <p
            class="min-h-20 rounded-xl bg-background p-3 line-clamp-3 whitespace-pre-wrap text-sm leading-relaxed text-muted-foreground"
          >
            {{ lead.message }}
          </p>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-muted-foreground">{{ date(lead.created_at) }}</p>
            <Button variant="outline" @click="edit(lead)"
              >{{ t('ctReview') }}<ArrowUpRight class="size-4 rtl:-rotate-90"
            /></Button>
          </div>
        </article>
      </div>
      <ServerPagination :page="leads" /><PreviewOverlay
        v-model:open="open"
        :title="selected?.name ?? t('ctTitle')"
        :description="t('ctScope')"
        ><div v-if="selected" class="space-y-5">
          <p
            class="rounded-xl border bg-background p-4 whitespace-pre-wrap text-sm leading-relaxed break-words"
          >
            {{ selected.message }}
          </p>
          <a
            v-if="selected.email"
            :href="`mailto:${selected.email}`"
            class="text-sm break-all text-primary-ink"
            dir="ltr"
            ><Mail class="me-1 inline size-4" />{{ selected.email }}</a
          >
          <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
          <form class="space-y-4" @submit.prevent="save">
            <label class="block space-y-2 text-sm"
              ><span>{{ t('ctStatus') }}</span
              ><select
                v-model="status"
                :disabled="!canManage || busy"
                class="field-input"
                :aria-label="t('ctStatus')"
              >
                <option v-for="(key, value) in statuses" :key="value" :value="value">
                  {{ t(key) }}
                </option>
              </select></label
            ><label class="block space-y-2 text-sm"
              ><span>{{ t('ctNotes') }}</span
              ><textarea
                v-model="notes"
                :readonly="!canManage"
                maxlength="5000"
                class="field-input min-h-32"
              /></label
            ><Button v-if="canManage" type="submit" :disabled="busy">{{
              t(busy ? 'loading' : 'ctSave')
            }}</Button>
          </form>
        </div></PreviewOverlay
      >
    </div></DashboardLayout
  >
</template>
