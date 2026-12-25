<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, RotateCcw, Download, FileText, Trash2, Upload } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import ActionButton from '@/components/ActionButton.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { LearningResource } from '@/types/learning-resources';
import type { Bilingual } from '@/types';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  resources: ServerPage<LearningResource>;
  filters: { search?: string; archived?: boolean; teacher?: string };
  teachers: { id: number; name: Bilingual }[];
  selfId: number | null;
  shareGroups: { id: number; name: Bilingual }[];
  shareStudents: { id: number; name: Bilingual }[];
  canManage: boolean;
  base: string;
  usedBytes: number | null;
  quotaBytes: number;
  maxUploadBytes: number;
  management: ManagementContext;
}>();
const { t, number, locale } = usePreferences();
const page = usePage<{ workspaceRole?: string }>();
const layout = computed(() => (props.management.student_base ? StudentLayout : DashboardLayout));
const search = ref(props.filters.search ?? '');
const teacher = ref(props.filters.teacher ?? '');
function audienceLabel(id: number) {
  if (id === props.selfId) return t('lrForMine');
  const row = props.teachers.find((item) => item.id === id);
  return t('lrForTeacher').replace(':name', row ? row.name[locale.value] : '');
}
const open = ref(false);
const selected = ref<LearningResource | null>(null);
const notice = ref(false);
const uploadHint = computed(() =>
  t('lrHint').replace(
    ':limit',
    number(props.maxUploadBytes / 1048576, { maximumFractionDigits: 2 }),
  ),
);
const form = useForm<{
  title: string;
  description: string;
  file: File | null;
  audience_teacher_user_id: number | null;
  audience_group_id: number | null;
  student_ids: number[];
}>({
  title: '',
  description: '',
  file: null,
  audience_teacher_user_id: props.selfId,
  audience_group_id: null,
  student_ids: [],
});
// Share with: a teacher's students (management) / my students (assistant), one group, chosen students, or everyone.
// A platform admin has no students of their own, so their default is the whole workspace.
const defaultShare = () => (props.selfId === null && props.teachers.length ? 'all' : 'teacher');
const shareMode = ref<'teacher' | 'group' | 'students' | 'all'>(defaultShare());
const studentFilter = ref('');
const visibleStudents = computed(() => {
  const needle = studentFilter.value.trim().toLowerCase();
  return props.shareStudents
    .filter(
      (row) => !needle || `${row.name.ar} ${row.name.en ?? ''}`.toLowerCase().includes(needle),
    )
    .slice(0, 50);
});
function audienceText(file: LearningResource) {
  const audience = file.audience;
  if (!audience || audience.type === 'all') return t('lrForAll');
  if (audience.type === 'group') return audience.name?.[locale.value] ?? '';
  if (audience.type === 'students')
    return t('lrForStudentsCount').replace(':count', number(audience.count ?? 0));
  return t('lrForTeacher').replace(':name', audience.name?.[locale.value] ?? '');
}
const operation = useForm({ confirmed: true, restore: false });
const deleting = ref<LearningResource | null>(null);
const removal = useForm({ confirmed: true });
function destroy() {
  if (!deleting.value) return;
  removal.delete(`${props.base}/resources/${deleting.value.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      deleting.value = null;
    },
  });
}
function filter(archived = !!props.filters.archived) {
  router.get(
    props.base + '/resources',
    { search: search.value, archived: archived ? 1 : 0, teacher: teacher.value || undefined },
    { preserveScroll: true, preserveState: true, replace: true },
  );
}
function upload() {
  if (!form.file || form.file.size > props.maxUploadBytes) {
    form.setError('file', uploadHint.value);
    return;
  }
  if (shareMode.value !== 'group') form.audience_group_id = null;
  if (shareMode.value !== 'students') form.student_ids = [];
  if (shareMode.value === 'all') form.audience_teacher_user_id = null;
  if (
    (shareMode.value === 'group' && !form.audience_group_id) ||
    (shareMode.value === 'students' && !form.student_ids.length)
  ) {
    form.setError('student_ids', t('lrForPick'));
    return;
  }
  form.post(props.base + '/resources', {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      open.value = false;
      form.reset();
      notice.value = true;
    },
  });
}
function lifecycle() {
  if (!selected.value) return;
  operation.restore = selected.value.archived;
  operation.post(`${props.base}/resources/${selected.value.id}/archive`, {
    preserveScroll: true,
    onSuccess: () => {
      selected.value = null;
    },
  });
}
function size(bytes: number) {
  return `${number(bytes / 1048576, { maximumFractionDigits: 2 })} MB`;
}
</script>
<template>
  <Head :title="t('lrTitle')" />
  <component :is="layout" active="resources" :title="t('lrTitle')" :admin="management.admin">
    <PageHeader class="mb-6" :title="t('lrTitle')" :description="t('lrCopy')"
      ><Button as-child variant="outline"
        ><Link :href="base + '/resources/reports'">{{ t('rpTitle') }}</Link></Button
      ><Button
        v-if="canManage"
        @click="
          notice = false;
          form.reset();
          form.clearErrors();
          shareMode = defaultShare();
          studentFilter = '';
          open = true;
        "
        ><Upload class="size-4" />{{ t('lrUpload') }}</Button
      ></PageHeader
    >
    <p
      v-if="notice"
      role="status"
      class="mb-5 rounded-2xl bg-emerald-500/10 p-4 text-emerald-700 dark:text-emerald-300"
    >
      {{ t('lrUploaded') }}
    </p>
    <FilterBar @apply="filter()">
      <FormField v-model="search" :label="t('lrSearch')" class="min-w-0 flex-1" />
      <label v-if="teachers.length" class="space-y-2 text-sm"
        ><span>{{ t('lrFor') }}</span
        ><select v-model="teacher" class="field-input">
          <option value="">{{ t('lrAllTeachers') }}</option>
          <option value="all">{{ t('lrForAll') }}</option>
          <option v-for="item in teachers" :key="item.id" :value="String(item.id)">
            {{ audienceLabel(item.id) }}
          </option>
        </select></label
      >
      <p v-if="canManage && usedBytes !== null" class="w-full text-xs text-muted-foreground">
        {{ t('lrStorage') }}: <bdi>{{ size(usedBytes) }} / {{ size(quotaBytes) }}</bdi>
      </p>
    </FilterBar>
    <EmptyState
      v-if="!resources.data.length"
      :title="t('lrEmpty')"
      :description="t('lrEmptyCopy')"
    />
    <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <article
        v-for="file in resources.data"
        :key="file.id"
        class="flex min-w-0 flex-col rounded-2xl border border-border bg-card p-5 shadow-sm"
      >
        <div class="mb-4 flex items-center justify-between gap-3">
          <span class="rounded-xl bg-primary/10 p-3 text-primary"><FileText class="size-5" /></span
          ><span class="text-xs text-muted-foreground">{{
            dateFormatter(locale, { day: 'numeric', month: 'short', year: 'numeric' }).format(
              new Date(file.created_at),
            )
          }}</span>
        </div>
        <h2 class="break-words text-lg font-semibold">{{ file.title }}</h2>
        <p
          v-if="file.description"
          class="mt-2 whitespace-pre-line break-words text-sm leading-7 text-muted-foreground"
        >
          {{ file.description }}
        </p>
        <p v-if="canManage && file.audience" class="mt-3 text-xs font-medium text-primary-ink">
          {{ t('lrFor') }}: {{ audienceText(file) }}
        </p>
        <p class="mt-4 truncate text-xs text-muted-foreground" :title="file.filename">
          {{ file.filename }} · <bdi>{{ size(file.size) }}</bdi>
        </p>
        <div class="mt-auto flex items-center justify-between gap-2 pt-5">
          <Button v-if="!file.archived" as-child variant="outline"
            ><a :href="file.download_url"
              ><Download class="size-4" />{{ t('lrDownload') }}</a
            ></Button
          ><ActionButton
            v-if="canManage"
            :icon="file.archived ? RotateCcw : Archive"
            :label="t(file.archived ? 'lrRestore' : 'lrArchive')"
            @click="selected = file"
          /><ActionButton
            v-if="canManage"
            :icon="Trash2"
            :label="t('lrDelete')"
            @click="deleting = file"
          />
        </div>
      </article>
    </div>
    <ServerPagination :page="resources" />
    <PreviewOverlay v-model:open="open" :title="t('lrUpload')" :description="uploadHint">
      <form id="resource-upload" class="space-y-5" @submit.prevent="upload">
        <p class="rounded-xl bg-primary/5 p-4 text-sm leading-7 text-muted-foreground">
          {{ t(page.props.workspaceRole === 'instructor' ? 'tmFileAudience' : 'lrAudience') }}
        </p>
        <label class="block space-y-2 text-sm font-medium"
          ><span>{{ t('lrFor') }}</span
          ><select v-model="shareMode" class="field-input">
            <option value="teacher">
              {{ t(teachers.length ? 'lrShareTeacher' : 'lrForMine') }}
            </option>
            <option v-if="shareGroups.length" value="group">{{ t('acGroup') }}</option>
            <option v-if="shareStudents.length" value="students">
              {{ t('lrShareStudents') }}
            </option>
            <option v-if="teachers.length" value="all">{{ t('lrForAll') }}</option>
          </select>
          <select
            v-if="shareMode === 'teacher' && teachers.length"
            v-model="form.audience_teacher_user_id"
            class="field-input"
          >
            <option v-for="item in teachers" :key="item.id" :value="item.id">
              {{ audienceLabel(item.id) }}
            </option>
          </select>
          <select v-if="shareMode === 'group'" v-model="form.audience_group_id" class="field-input">
            <option :value="null" disabled>{{ t('acGroup') }}</option>
            <option v-for="item in shareGroups" :key="item.id" :value="item.id">
              {{ item.name[locale] || item.name.ar }}
            </option>
          </select>
          <span v-if="shareMode === 'students'" class="block space-y-2">
            <input
              v-model="studentFilter"
              type="search"
              class="field-input"
              :placeholder="t('stSearchAction')"
            />
            <span
              class="block max-h-48 space-y-1 overflow-y-auto rounded-xl border border-border p-2"
            >
              <label
                v-for="item in visibleStudents"
                :key="item.id"
                class="flex items-center gap-2 text-sm font-normal"
                ><input v-model="form.student_ids" type="checkbox" :value="item.id" />{{
                  item.name[locale] || item.name.ar
                }}</label
              >
            </span>
            <span class="block text-xs font-normal text-muted-foreground">{{
              t('lrForStudentsCount').replace(':count', number(form.student_ids.length))
            }}</span>
          </span>
          <span class="block text-xs font-normal leading-6 text-muted-foreground">{{
            t('lrForCopy')
          }}</span></label
        >
        <p
          v-if="form.errors.audience_teacher_user_id"
          role="alert"
          class="text-sm text-destructive"
        >
          {{ form.errors.audience_teacher_user_id }}
        </p>
        <p
          v-if="form.errors.audience_group_id || form.errors.student_ids"
          role="alert"
          class="text-sm text-destructive"
        >
          {{ form.errors.audience_group_id || form.errors.student_ids }}
        </p>
        <FormField
          v-model="form.title"
          :label="t('lrName')"
          :error="form.errors.title"
          required
          :maxlength="160"
        />
        <label class="block text-sm font-medium"
          >{{ t('lrDescription')
          }}<textarea
            v-model="form.description"
            maxlength="3000"
            class="mt-2 block min-h-28 w-full rounded-xl border border-border bg-background p-3"
          />
        </label>
        <p v-if="form.errors.description" role="alert" class="text-sm text-destructive">
          {{ form.errors.description }}
        </p>
        <p class="text-sm font-medium">{{ t('lrFile') }}</p>
        <label
          class="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border border-dashed border-primary/35 bg-primary/5 p-3 focus-within:ring-2 focus-within:ring-ring"
        >
          <input
            class="sr-only"
            type="file"
            accept="application/pdf,image/jpeg,image/png,image/webp"
            :aria-label="t('lrChoose')"
            required
            @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
          /><Upload class="size-5 shrink-0 text-primary" aria-hidden="true" /><span
            class="min-w-0 text-sm"
            ><span class="block font-semibold text-primary-ink">{{ t('lrChoose') }}</span
            ><span class="block truncate text-xs text-muted-foreground">{{
              form.file?.name ?? t('lrNoFile')
            }}</span></span
          >
        </label>
        <p v-if="form.errors.file" role="alert" class="text-sm text-destructive">
          {{ form.errors.file }}
        </p>
        <progress
          v-if="form.progress"
          class="w-full"
          :value="form.progress.percentage"
          max="100"
          :aria-label="t('lrUploading')"
        />
      </form>
      <template #footer
        ><Button
          variant="outline"
          :disabled="form.processing"
          @click="
            open = false;
            form.reset();
          "
          >{{ t('lrCancel') }}</Button
        ><Button form="resource-upload" type="submit" :disabled="form.processing">{{
          t(form.processing ? 'lrUploading' : 'lrSave')
        }}</Button></template
      >
    </PreviewOverlay>
    <PreviewOverlay
      :open="!!selected"
      :title="t(selected?.archived ? 'lrRestore' : 'lrArchive')"
      :description="t(selected?.archived ? 'lrRestoreCopy' : 'lrArchiveCopy')"
      @update:open="if (!$event) selected = null;"
    >
      <p class="font-semibold">{{ selected?.title }}</p>
      <p v-if="Object.keys(operation.errors).length" role="alert" class="text-destructive">
        {{ Object.values(operation.errors).join(' ') }}
      </p>
      <template #footer
        ><Button variant="outline" :disabled="operation.processing" @click="selected = null">{{
          t('lrCancel')
        }}</Button
        ><Button :disabled="operation.processing" @click="lifecycle">{{
          t('lrConfirm')
        }}</Button></template
      >
    </PreviewOverlay>
    <PreviewOverlay
      :open="!!deleting"
      :title="t('lrDelete')"
      :description="t('lrDeleteCopy')"
      @update:open="if (!$event) deleting = null;"
    >
      <p class="font-semibold">{{ deleting?.title }}</p>
      <p v-if="Object.keys(removal.errors).length" role="alert" class="text-destructive">
        {{ Object.values(removal.errors).join(' ') }}
      </p>
      <template #footer
        ><Button variant="outline" :disabled="removal.processing" @click="deleting = null">{{
          t('lrCancel')
        }}</Button
        ><Button variant="destructive" :disabled="removal.processing" @click="destroy">{{
          t('lrDelete')
        }}</Button></template
      >
    </PreviewOverlay>
  </component>
</template>
