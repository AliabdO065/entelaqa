<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Upload, Download, Archive, RotateCcw, Trash2 } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import FilterBar from '@/components/FilterBar.vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import ActionButton from '@/components/ActionButton.vue';
import CopyButton from '@/components/CopyButton.vue';
import FormField from '@/components/FormField.vue';
import DateField from '@/components/DateField.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import { dateFormatter } from '@/lib/datePresentation';
import type { ManagementContext, ServerPage } from '@/types/management';
import type { StudentReportRow, SalaryTeacher } from '@/types/academy-services';
const props = defineProps<{
  records: ServerPage<StudentReportRow>;
  filters: { search?: string; archived?: boolean };
  base: string;
  maxUploadBytes: number;
  canManage: boolean;
  management: ManagementContext;
}>();
const { t, locale, number } = usePreferences();
const layout = computed(() => (props.management.student_base ? StudentLayout : DashboardLayout));
const search = ref(props.filters.search ?? ''),
  archived = ref(!!props.filters.archived),
  open = ref(false),
  selected = ref<StudentReportRow | null>(null);
const form = useForm<{
  title: string;
  reported_on: string;
  student_profile_id: number | null;
  file: File | null;
}>({ title: '', reported_on: '', student_profile_id: null, file: null });
const action = useForm({ confirmed: true, restore: false });
const deleting = ref<StudentReportRow | null>(null);
const removal = useForm({ confirmed: true });
function destroy() {
  if (!deleting.value) return;
  removal.delete(props.base + '/resources/reports/' + deleting.value.id, {
    preserveScroll: true,
    onSuccess: () => {
      deleting.value = null;
    },
  });
}
const term = ref(''),
  candidates = ref<SalaryTeacher[]>([]),
  loading = ref(false),
  lookupError = ref(false),
  chosen = ref<SalaryTeacher | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
let version = 0;
async function find() {
  clearTimeout(timer);
  controller?.abort();
  const current = ++version;
  controller = new AbortController();
  loading.value = true;
  lookupError.value = false;
  try {
    const r = await fetch(
      props.base + '/resources/reports/candidates?search=' + encodeURIComponent(term.value),
      { headers: { Accept: 'application/json' }, signal: controller.signal },
    );
    if (!r.ok) throw new Error();
    const result = await r.json();
    if (current === version) candidates.value = result.data;
  } catch {
    if (current === version) lookupError.value = true;
  } finally {
    if (current === version) loading.value = false;
  }
}
watch(term, () => {
  clearTimeout(timer);
  timer = setTimeout(() => void find(), 320);
});
watch(open, (value) => {
  if (!value) {
    clearTimeout(timer);
    controller?.abort();
    version++;
    candidates.value = [];
    form.reset();
    form.clearErrors();
    chosen.value = null;
    term.value = '';
  } else void find();
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  controller?.abort();
  version++;
  form.reset();
});
function filter() {
  router.get(
    props.base + '/resources/reports',
    { search: search.value, archived: archived.value ? 1 : 0 },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function upload() {
  if (!form.file || form.file.size > props.maxUploadBytes) {
    form.setError(
      'file',
      t('lrHint').replace(
        ':limit',
        number(props.maxUploadBytes / 1048576, { maximumFractionDigits: 2 }),
      ),
    );
    return;
  }
  form.post(props.base + '/resources/reports', {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      open.value = false;
    },
  });
}
function lifecycle() {
  if (!selected.value) return;
  action.restore = selected.value.archived;
  action.post(props.base + '/resources/reports/' + selected.value.id + '/archive', {
    preserveScroll: true,
    onSuccess: () => {
      selected.value = null;
    },
  });
}
</script>
<template>
  <Head :title="t('rpTitle')" />
  <component :is="layout" active="reports" :title="t('rpTitle')" :admin="management.admin">
    <div class="space-y-6">
      <PageHeader :title="t('rpTitle')" :description="t('rpCopy')"
        ><Button v-if="canManage" @click="open = true"
          ><Upload class="size-4" />{{ t('rpUpload') }}</Button
        ><Button as-child variant="outline"
          ><Link :href="base + '/resources'">{{ t('lrTitle') }}</Link></Button
        ></PageHeader
      >
      <section class="panel min-w-0 overflow-hidden">
        <FilterBar @apply="filter"
          ><label class="sm:col-span-2"
            ><span class="sr-only">{{ t('stSearch') }}</span
            ><input
              v-model="search"
              type="search"
              class="field-input"
              :placeholder="t('stSearch')" /></label
          ><label v-if="canManage" class="flex items-center gap-2 text-sm"
            ><input v-model="archived" type="checkbox" />{{ t('acArchived') }}</label
          ></FilterBar
        >
        <EmptyState v-if="!records.data.length" :title="t('rpEmpty')" :description="t('rpCopy')" />
        <div v-else class="overflow-x-auto">
          <table class="report-table data-table w-full">
            <thead>
              <tr>
                <th>{{ t('students') }}</th>
                <th>{{ t('rpReport') }}</th>
                <th v-if="canManage">{{ t('stGuardian') }}</th>
                <th>{{ t('acDay') }}</th>
                <th>
                  <span class="sr-only">{{ t('wsActions') }}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in records.data" :key="row.id">
                <td :data-label="t('students')" class="font-medium">{{ row.student[locale] }}</td>
                <td :data-label="t('rpReport')">
                  <p class="font-medium">{{ row.title }}</p>
                  <p class="mt-1 text-xs text-muted-foreground">
                    {{ row.filename }} &middot;
                    {{ number(row.size / 1048576, { maximumFractionDigits: 2 }) }} MB
                  </p>
                </td>
                <td v-if="canManage" :data-label="t('stGuardian')">
                  <p>{{ row.guardian?.name || '\u2014' }}</p>
                  <span v-if="row.guardian?.mobile" class="inline-flex items-center gap-2"
                    ><bdi dir="ltr">{{ row.guardian.mobile }}</bdi
                    ><CopyButton :value="row.guardian.mobile"
                  /></span>
                  <p v-else class="text-xs text-muted-foreground">{{ t('rpGuardianHint') }}</p>
                </td>
                <td :data-label="t('acDay')" class="whitespace-nowrap">
                  {{
                    dateFormatter(locale, { dateStyle: 'medium' }).format(
                      new Date(row.reported_on + 'T12:00:00'),
                    )
                  }}
                </td>
                <td>
                  <div class="flex items-center gap-1">
                    <a
                      v-if="!row.archived"
                      :href="row.download_url"
                      class="icon-button"
                      :aria-label="t('lrDownload')"
                      :title="t('lrDownload')"
                      ><Download class="size-4" /></a
                    ><ActionButton
                      v-if="canManage"
                      :icon="row.archived ? RotateCcw : Archive"
                      :label="t(row.archived ? 'stRestore' : 'stArchive')"
                      @click="selected = row"
                    /><ActionButton
                      v-if="canManage"
                      :icon="Trash2"
                      :label="t('lrDelete')"
                      @click="deleting = row"
                    />
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ServerPagination :page="records" />
      </section>
    </div>
    <PreviewOverlay v-model:open="open" :title="t('rpUpload')" :description="t('rpPrivate')">
      <form class="space-y-5" @submit.prevent="upload">
        <p
          v-for="(error, key) in form.errors"
          :key="key"
          role="alert"
          class="text-sm text-destructive"
        >
          {{ error }}
        </p>
        <div class="rounded-2xl border bg-muted/30 p-4">
          <p v-if="chosen" class="mb-3 font-semibold text-primary-ink">{{ chosen.name[locale] }}</p>
          <label class="block space-y-2 text-sm"
            ><span>{{ t('rpChooseStudent') }}</span
            ><input
              v-model="term"
              class="field-input"
              type="search"
              maxlength="100"
              @keydown.enter.prevent="find" /></label
          ><LoadingSkeleton v-if="loading" />
          <p v-else-if="lookupError" role="alert" class="mt-3 text-sm text-destructive">
            {{ t('tkSaveError') }}
          </p>
          <div v-else class="mt-3 max-h-48 space-y-1 overflow-y-auto">
            <p v-if="!candidates.length" class="text-sm text-muted-foreground">
              {{ t('stEmpty') }}
            </p>
            <button
              v-for="person in candidates"
              :key="person.id"
              type="button"
              class="flex min-h-11 w-full items-center rounded-xl px-3 text-start text-sm hover:bg-primary-soft"
              :class="chosen?.id === person.id ? 'bg-primary-soft text-primary-ink' : ''"
              @click="
                chosen = person;
                form.student_profile_id = person.id;
              "
            >
              {{ person.name[locale] }}
            </button>
          </div>
        </div>
        <FormField v-model="form.title" :label="t('rpReport')" :maxlength="160" required />
        <label class="block space-y-2 text-sm"
          ><span>{{ t('acDay') }}</span
          ><DateField v-model="form.reported_on" :aria-label="t('acDay')" required
        /></label>
        <label class="block space-y-2 text-sm"
          ><span
            >{{ t('rpFile') }} ·
            {{
              t('lrHint').replace(
                ':limit',
                number(maxUploadBytes / 1048576, { maximumFractionDigits: 2 }),
              )
            }}</span
          ><input
            type="file"
            accept=".pdf,.jpg,.jpeg,.png,.webp"
            required
            class="field-input"
            @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
        /></label>
        <Button
          type="submit"
          class="w-full"
          :disabled="form.processing || !form.student_profile_id"
          >{{ t(form.processing ? 'loading' : 'rpUpload') }}</Button
        >
      </form>
    </PreviewOverlay>
    <PreviewOverlay
      :open="!!selected"
      :title="t(selected?.archived ? 'stRestore' : 'stArchive')"
      :description="selected?.title ?? ''"
      @update:open="
        (value) => {
          if (!value) selected = null;
        }
      "
      ><form class="space-y-4" @submit.prevent="lifecycle">
        <p v-for="error in action.errors" :key="error" role="alert" class="text-destructive">
          {{ error }}
        </p>
        <p class="text-sm text-muted-foreground">{{ t('rpArchiveHint') }}</p>
        <Button type="submit" :disabled="action.processing">{{ t('confirm') }}</Button>
      </form></PreviewOverlay
    >
    <PreviewOverlay
      :open="!!deleting"
      :title="t('lrDelete')"
      :description="deleting?.title ?? ''"
      @update:open="
        (value) => {
          if (!value) deleting = null;
        }
      "
      ><form class="space-y-4" @submit.prevent="destroy">
        <p v-for="error in removal.errors" :key="error" role="alert" class="text-destructive">
          {{ error }}
        </p>
        <p class="text-sm text-muted-foreground">{{ t('lrDeleteCopy') }}</p>
        <Button type="submit" variant="destructive" :disabled="removal.processing">{{
          t('lrDelete')
        }}</Button>
      </form></PreviewOverlay
    >
  </component>
</template>
