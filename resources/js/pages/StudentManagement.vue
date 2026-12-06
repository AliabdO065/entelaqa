<script setup lang="ts">
import FilterBar from '@/components/FilterBar.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Archive, ArchiveRestore, Plus, Upload } from '@lucide/vue';
import ActionButton from '@/components/ActionButton.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import StudentEditor from '@/components/management/StudentEditor.vue';
import StudentOperations from '@/components/management/StudentOperations.vue';
import StudentImport from '@/components/management/StudentImport.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagedStudent, StudentOptions, StudentOption } from '@/types/students';
import type { ServerPage, ManagementContext } from '@/types/management';
const props = defineProps<{
  students: ServerPage<ManagedStudent>;
  filters: {
    search?: string;
    search_by?: string;
    workspace_search?: string;
    status?: string;
    workspace?: number;
    group?: number;
    grade_level?: number;
  };
  options: StudentOptions;
  workspaces: StudentOption[];
  workspacePagination: ServerPage<StudentOption> | null;
  workspace: StudentOption | null;
  canManage: boolean;
  base: string | null;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const search = ref(props.filters.search ?? ''),
  searchBy = ref(props.filters.search_by ?? 'all'),
  workspaceSearch = ref(props.filters.workspace_search ?? ''),
  status = ref(props.filters.status ?? ''),
  workspaceFilter = ref(props.filters.workspace?.toString() ?? ''),
  group = ref(props.filters.group?.toString() ?? ''),
  grade = ref(props.filters.grade_level?.toString() ?? '');
const selected = ref<number[]>([]),
  editing = ref<ManagedStudent | null>(null),
  editorOpen = ref(false),
  importOpen = ref(false),
  operationOpen = ref(false),
  action = ref<'archive' | 'restore' | 'groups' | 'reset'>('archive');
const operationIds = ref<number[]>([]);
const allSelected = computed(
  () => props.students.data.length > 0 && selected.value.length === props.students.data.length,
);
watch(
  () => props.students,
  () => {
    selected.value = [];
  },
);
function filter() {
  selected.value = [];
  router.get(
    location.pathname,
    {
      search: search.value,
      search_by: searchBy.value,
      status: status.value,
      ...(props.workspacePagination
        ? { workspace: workspaceFilter.value, workspace_search: workspaceSearch.value }
        : {}),
      group: group.value,
      grade_level: grade.value,
    },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function edit(student: ManagedStudent | null) {
  editing.value = student;
  editorOpen.value = true;
}
function operate(value: typeof action.value, student?: ManagedStudent) {
  operationIds.value = student ? [student.id] : [...selected.value];
  action.value = value;
  operationOpen.value = true;
}
</script>
<template>
  <Head :title="t('students')" />
  <DashboardLayout active="students" :admin="management.admin" :title="t('students')">
    <div class="space-y-6">
      <PageHeader
        :title="t('stDirectory')"
        :description="t('stDirectoryCopy')"
        :eyebrow="workspace?.name[locale]"
      >
        <div v-if="canManage" class="flex flex-wrap gap-2">
          <Button variant="outline" @click="importOpen = true"
            ><Upload class="size-4" />{{ t('stImport') }}</Button
          ><Button @click="edit(null)"><Plus class="size-4" />{{ t('stQuickAdd') }}</Button>
        </div>
      </PageHeader>
      <section class="panel min-w-0 overflow-hidden">
        <FilterBar @apply="filter">
          <label
            ><span class="sr-only">{{ t('directorySearchBy') }}</span
            ><select v-model="searchBy" class="field-input" :aria-label="t('directorySearchBy')">
              <option value="all">{{ t('directorySearchAll') }}</option>
              <option value="mobile">{{ t('directorySearchMobile') }}</option>
              <option value="username">{{ t('directorySearchUsername') }}</option>
              <option value="slug">{{ t('directorySearchSlug') }}</option>
            </select></label
          >
          <label class="sm:col-span-2 lg:col-span-2"
            ><span class="sr-only">{{ t('stSearch') }}</span
            ><input
              v-model="search"
              type="search"
              :dir="searchBy === 'all' ? undefined : 'ltr'"
              class="field-input"
              :placeholder="t('stSearch')"
          /></label>
          <label
            ><span class="sr-only">{{ t('filterStatus') }}</span
            ><select v-model="status" class="field-input">
              <option value="">{{ t('all') }} · {{ t('filterStatus') }}</option>
              <option value="active">{{ t('stActive') }}</option>
              <option value="suspended">{{ t('stSuspended') }}</option>
              <option value="archived">{{ t('stArchived') }}</option>
            </select></label
          >
          <label v-if="workspacePagination"
            ><span class="sr-only">{{ t('mgTeachers') }}</span
            ><select
              v-model="workspaceFilter"
              class="field-input"
              @change="
                group = '';
                grade = '';
              "
            >
              <option value="">{{ t('auditAllWorkspaces') }}</option>
              <option v-for="w in workspaces" :key="w.id" :value="w.id">
                {{ w.name[locale] }}
              </option>
            </select></label
          >
          <label v-if="workspacePagination" class="space-y-2 text-sm"
            ><span>{{ t('directoryWorkspaceSearch') }}</span
            ><input v-model="workspaceSearch" maxlength="100" class="field-input" type="search"
          /></label>
          <label
            ><span class="sr-only">{{ t('stGroups') }}</span
            ><select v-model="group" class="field-input">
              <option value="">{{ t('all') }} · {{ t('stGroups') }}</option>
              <option v-for="g in options.groups" :key="g.id" :value="g.id">
                {{ g.name[locale] }}
              </option>
            </select></label
          >
          <label
            ><span class="sr-only">{{ t('stGrade') }}</span
            ><select v-model="grade" class="field-input">
              <option value="">{{ t('all') }} · {{ t('stGrade') }}</option>
              <option v-for="g in options.grade_levels" :key="g.id" :value="g.id">
                {{ g.name[locale] }}
              </option>
            </select></label
          >
        </FilterBar>
        <div
          v-if="workspacePagination && workspacePagination.total > 20"
          data-testid="workspace-choice-pages"
          class="border-b"
        >
          <p class="px-4 pt-3 text-xs text-muted-foreground">{{ t('directoryWorkspacePages') }}</p>
          <ServerPagination :page="workspacePagination" />
        </div>
        <p v-if="!base" class="border-b p-4 text-sm text-muted-foreground">
          {{ t('stChooseWorkspace') }}
        </p>
        <div v-if="canManage" class="flex flex-wrap items-center gap-3 border-b bg-muted/40 p-4">
          <label class="flex min-h-10 items-center gap-2 text-sm"
            ><input
              type="checkbox"
              :checked="allSelected"
              class="size-4"
              @change="selected = allSelected ? [] : students.data.map((s) => s.id)"
            />{{ t('stSelectPage') }}</label
          >
          <span class="text-xs text-muted-foreground"
            >{{ selected.length }} {{ t('stSelected') }}</span
          >
          <template v-if="selected.length"
            ><Button variant="outline" size="sm" @click="operate('groups')">{{
              t('stBulkGroups')
            }}</Button
            ><Button variant="outline" size="sm" @click="operate('reset')">{{
              t('stReset')
            }}</Button
            ><Button variant="outline" size="sm" @click="operate('archive')">{{
              t('stArchive')
            }}</Button
            ><Button variant="outline" size="sm" @click="operate('restore')">{{
              t('stRestore')
            }}</Button></template
          >
        </div>
        <EmptyState
          v-if="!students.data.length"
          :title="t('stEmpty')"
          :description="t('stDirectoryCopy')"
        />
        <div v-else role="table" :aria-label="t('students')" class="data-list">
          <div
            role="row"
            :class="[
              'hidden items-center gap-4 bg-muted/45 px-5 py-3 text-xs font-medium text-muted-foreground md:grid',
              canManage
                ? 'md:grid-cols-[1rem_minmax(0,1.3fr)_minmax(0,1fr)_7rem_6rem]'
                : 'md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_7rem_6rem]',
            ]"
          >
            <span v-if="canManage" role="columnheader"
              ><span class="sr-only">{{ t('stSelect') }}</span></span
            ><span role="columnheader">{{ t('students') }}</span
            ><span role="columnheader">{{ t('groups') }}</span
            ><span role="columnheader">{{ t('stStatus') }}</span
            ><span role="columnheader" class="text-end">{{ t('stActions') }}</span>
          </div>
          <article
            v-for="student in students.data"
            :key="student.id"
            role="row"
            :class="[
              'data-row relative grid grid-cols-[minmax(0,1fr)_auto] gap-3 md:items-center md:gap-4',
              canManage
                ? 'md:grid-cols-[1rem_minmax(0,1.3fr)_minmax(0,1fr)_7rem_6rem]'
                : 'md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_7rem_6rem]',
              selected.includes(student.id) && 'bg-primary-soft/30',
            ]"
          >
            <label
              v-if="canManage"
              role="cell"
              class="absolute end-4 top-4 flex items-center gap-2 text-xs md:static"
              ><input
                v-model="selected"
                type="checkbox"
                :value="student.id"
                class="size-4 accent-primary"
                :aria-label="`${t('stSelect')} ${student.name[locale]}`"
              /><span class="sr-only">{{ t('stSelect') }}</span></label
            >
            <div
              role="cell"
              class="col-span-2 flex min-w-0 items-center gap-3 pe-7 md:col-auto md:pe-0"
            >
              <img
                v-if="student.photo_url"
                :src="student.photo_url"
                alt=""
                class="size-11 rounded-xl object-cover"
              /><span
                v-else
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-sm font-semibold text-primary-ink"
                >{{ student.name[locale].slice(0, 2) }}</span
              >
              <div class="min-w-0">
                <Link :href="student.url" class="font-semibold text-primary-ink hover:underline">{{
                  student.name[locale]
                }}</Link>
                <p class="mt-1 break-words text-xs text-muted-foreground">
                  <span dir="ltr">{{ student.mobile }}</span>
                </p>
                <p class="mt-1 break-all text-xs text-muted-foreground" dir="ltr">
                  {{ student.username }}
                </p>
              </div>
            </div>
            <div role="cell" class="col-span-2 min-w-0 text-xs text-muted-foreground md:col-auto">
              <p class="break-words font-medium text-foreground">
                {{ student.groups.map((g) => g.name[locale]).join(' · ') || '—' }}
              </p>
              <p class="mt-1">{{ student.grade_level?.[locale] ?? student.workspace[locale] }}</p>
            </div>
            <div role="cell">
              <StatusBadge
                :tone="
                  student.status === 'active'
                    ? 'success'
                    : student.status === 'archived'
                      ? 'neutral'
                      : 'warning'
                "
                :label="
                  t(
                    student.status === 'active'
                      ? 'stActive'
                      : student.status === 'archived'
                        ? 'stArchived'
                        : 'stSuspended',
                  )
                "
              />
            </div>
            <div role="cell" class="flex items-center justify-end gap-1">
              <ActionButton
                v-if="canManage && !student.archived"
                :icon="Pencil"
                :label="`${t('stEdit')}: ${student.name[locale]}`"
                @click="edit(student)"
              />
              <ActionButton
                v-if="canManage"
                :icon="student.archived ? ArchiveRestore : Archive"
                :destructive="!student.archived"
                :label="`${t(student.archived ? 'stRestore' : 'stArchive')}: ${student.name[locale]}`"
                @click="operate(student.archived ? 'restore' : 'archive', student)"
              />
            </div>
          </article>
        </div>
        <ServerPagination :page="students" />
      </section>
      <template v-if="canManage && base && workspace"
        ><StudentEditor
          v-model:open="editorOpen"
          :student="editing"
          :base="base"
          :options="options" /><StudentOperations
          v-model:open="operationOpen"
          :base="base"
          :ids="operationIds"
          :action="action"
          :options="options" /><StudentImport
          v-model:open="importOpen"
          :base="base"
          :workspace="workspace.name"
          :options="options"
      /></template>
    </div>
  </DashboardLayout>
</template>
