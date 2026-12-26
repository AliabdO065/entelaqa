<script setup lang="ts">
import { calendarDate, dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import {
  Pencil,
  Archive,
  ArchiveRestore,
  BookOpen,
  CalendarDays,
  GraduationCap,
  Library,
  Users,
  Clock3,
  Trash2,
  Layers,
  ChevronLeft,
} from '@lucide/vue';
import StatusBadge from '@/components/StatusBadge.vue';
import ActionButton from '@/components/ActionButton.vue';
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import AcademicEditor from '@/components/management/AcademicEditor.vue';
import AcademicCalendar from '@/components/management/AcademicCalendar.vue';
import AcademicLessons from '@/components/management/AcademicLessons.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type {
  AcademicDefinition,
  AcademicGroup,
  AcademicKind,
  AcademicLesson,
  AcademicOptions,
  AcademicStructure,
} from '@/types/academics';
import AcademicStructureEditor from '@/components/management/AcademicStructureEditor.vue';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  section: 'catalog' | 'groups' | 'sessions' | 'builder';
  kind: AcademicKind;
  records: ServerPage<AcademicDefinition | AcademicGroup | AcademicLesson>;
  calendar: { date: string; count: number }[];
  filters: { search?: string; archived?: string; month: string; view?: string; day?: string };
  options: AcademicOptions | null;
  staff: boolean;
  canManage: boolean;
  canSchedule: boolean;
  timezone: string;
  kinds: AcademicKind[];
  structure: AcademicStructure;
  presets: Record<string, AcademicStructure> | null;
  base: string;
  management: ManagementContext;
}>();
const { t, locale, number } = usePreferences();
const kindIcons = {
  school_years: CalendarDays,
  terms: BookOpen,
  grade_levels: GraduationCap,
  subjects: Library,
};
const kindCopy = {
  school_years: 'unYearsCopy',
  terms: 'unTermsCopy',
  grade_levels: 'unLevelsCopy',
  subjects: 'unSubjectsCopy',
} as const;
function recordMeta(row: AcademicDefinition) {
  if (row.code) return row.code;
  if (!row.starts_on || !row.ends_on) return t('unDefinition');
  const formatter = dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  });
  return `${formatter.format(new Date(row.starts_on + 'T12:00:00Z'))} — ${formatter.format(new Date(row.ends_on + 'T12:00:00Z'))}`;
}
const kindLabels: Record<AcademicKind, TranslationKey> = {
  school_years: 'acYears',
  terms: 'acTerms',
  grade_levels: 'acLevels',
  subjects: 'acSubjects',
};
const structureOrder = ['school_years', 'terms', 'grade_levels', 'subjects', 'groups'] as const;
const builtLayers = computed(() =>
  structureOrder.filter((layer) => props.structure.layers[layer]?.on),
);
const title = computed(() =>
  props.section === 'builder'
    ? t(props.kinds.length ? 'asEdit' : 'asBuild')
    : props.section === 'catalog'
      ? t('acCatalog')
      : props.section === 'groups'
        ? t('groups')
        : t('acLessons'),
);
const search = ref(props.filters.search ?? ''),
  archived = ref(props.filters.archived === '1');
const open = ref(false),
  mode = ref<AcademicKind | 'group' | 'session' | 'timezone' | 'confirm'>('group'),
  editing = ref<object | null>(null),
  url = ref(''),
  method = ref<'PATCH' | 'POST' | 'DELETE'>('POST'),
  editorTitle = ref(''),
  description = ref(''),
  notice = ref('');
function edit(record: AcademicDefinition | AcademicGroup | AcademicLesson | null = null) {
  editing.value = record;
  mode.value =
    props.section === 'catalog' ? props.kind : props.section === 'groups' ? 'group' : 'session';
  url.value = `${props.base}/${props.section === 'catalog' ? `academics/${props.kind}` : props.section}${record ? `/${record.id}` : ''}`;
  method.value = record ? 'PATCH' : 'POST';
  editorTitle.value = t(
    record
      ? 'acEdit'
      : props.section === 'groups'
        ? 'acCreateGroup'
        : props.section === 'sessions'
          ? 'acAddLesson'
          : 'acAdd',
  );
  description.value = t('acCopy');
  open.value = true;
}
function lifecycle(record: AcademicDefinition) {
  editing.value = null;
  mode.value = 'confirm';
  method.value = 'POST';
  url.value = `${props.base}/${props.section === 'catalog' ? `academics/${props.kind}` : 'groups'}/${record.id}/${record.archived ? 'restore' : 'archive'}`;
  editorTitle.value = t(record.archived ? 'acRestore' : 'acArchive');
  description.value = t(record.archived ? 'acRestoreCopy' : 'acConfirmCopy');
  open.value = true;
}
function remove(kind: 'groups' | 'sessions' | 'definition', id: number) {
  editing.value = null;
  mode.value = 'confirm';
  method.value = kind === 'definition' ? 'POST' : 'DELETE';
  url.value =
    kind === 'definition'
      ? `${props.base}/academics/${props.kind}/${id}/delete`
      : `${props.base}/${kind}/${id}`;
  editorTitle.value = t('acDelete');
  description.value = t(
    kind === 'groups'
      ? 'acDeleteGroupCopy'
      : kind === 'sessions'
        ? 'acDeleteLessonCopy'
        : 'acDeleteDefinitionCopy',
  );
  open.value = true;
}
function groupMeta(row: AcademicGroup) {
  return [
    row.subject?.[locale.value],
    row.grade_level?.[locale.value],
    `${t('acSeats')} ${row.count} / ${row.capacity ?? t('acUnlimited')}`,
  ]
    .filter(Boolean)
    .join(' · ');
}
function editTimezone() {
  mode.value = 'timezone';
  editing.value = null;
  method.value = 'POST';
  url.value = `${props.base}/academics/timezone`;
  editorTitle.value = t('acTimezone');
  description.value = t('acTimezoneCopy');
  open.value = true;
}
function filter() {
  router.get(
    location.pathname,
    { search: search.value, kind: props.kind, archived: archived.value ? '1' : '' },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function month(offset: number) {
  const date = new Date(`${props.filters.month}-01T12:00:00Z`);
  date.setUTCMonth(date.getUTCMonth() + offset);
  return date.toISOString().slice(0, 7);
}
function saved() {
  notice.value = t('acSaved');
  router.reload();
}
const monthTitle = computed(() =>
  dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(`${props.filters.month}-01T12:00:00Z`)),
);
</script>
<template>
  <Head :title="title" /><component
    :is="staff ? DashboardLayout : StudentLayout"
    :title="title"
    :active="staff ? 'academics' : section"
    :admin="management.admin"
    ><div class="space-y-6">
      <section
        class="relative overflow-hidden rounded-[1.75rem] border border-primary/10 bg-card p-5 shadow-sm sm:p-7"
      >
        <PageHeader
          :title="title"
          :description="t(section === 'groups' ? 'acGroupCopy' : 'unAcademicCopy')"
          :eyebrow="management.name[locale]"
          ><Button
            v-if="
              canManage &&
              section !== 'builder' &&
              (section !== 'catalog' || kinds.length) &&
              (section !== 'sessions' || canSchedule)
            "
            @click="edit()"
            >{{
              t(
                section === 'catalog'
                  ? 'acAdd'
                  : section === 'groups'
                    ? 'acCreateGroup'
                    : 'acAddLesson',
              )
            }}</Button
          ></PageHeader
        >
        <div
          class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-border/60 pt-4 text-xs text-muted-foreground"
        >
          <span class="inline-flex items-center gap-2"
            ><Library class="size-4 text-primary" />{{ t('unResults')
            }}<strong class="text-foreground">{{ number(records.total) }}</strong></span
          ><span class="inline-flex items-center gap-2"
            ><Clock3 class="size-4 text-primary" /><bdi>{{ timezone }}</bdi></span
          >
        </div>
      </section>
      <p v-if="management.admin" class="rounded-xl bg-primary-soft p-4 text-sm text-primary-ink">
        {{ t('mgAdminContext') }}
      </p>
      <p
        v-if="notice"
        role="status"
        class="rounded-xl bg-primary-soft p-3 text-sm text-primary-ink"
      >
        {{ notice }}
      </p>
      <nav
        class="smooth-tabs"
        :class="staff ? 'grid-cols-3' : 'grid-cols-2'"
        :aria-label="t('navigation')"
      >
        <Button
          v-if="staff"
          as-child
          class="px-2 text-xs sm:text-sm"
          :variant="section === 'catalog' || section === 'builder' ? 'default' : 'outline'"
          ><Link view-transition preserve-scroll :href="`${base}/academics`"
            ><Library class="size-4" />{{ t('academicDefinitions') }}</Link
          ></Button
        ><Button
          as-child
          class="px-2 text-xs sm:text-sm"
          :variant="section === 'groups' ? 'default' : 'outline'"
          ><Link view-transition preserve-scroll :href="`${base}/groups`"
            ><Users class="size-4" />{{ t('groups') }}</Link
          ></Button
        ><Button
          as-child
          class="px-2 text-xs sm:text-sm"
          :variant="section === 'sessions' ? 'default' : 'outline'"
          ><Link view-transition preserve-scroll :href="`${base}/sessions`"
            ><CalendarDays class="size-4" />{{ t('acLessons') }}</Link
          ></Button
        >
      </nav>
      <template v-if="section === 'sessions'">
        <div class="panel flex flex-wrap items-center justify-between gap-3 p-4">
          <div class="flex items-center gap-2">
            <Button as-child variant="outline" size="icon"
              ><Link
                :href="`${base}/sessions?month=${month(-1)}&view=${filters.view ?? 'calendar'}`"
                :aria-label="t('acPrevious')"
                ><span aria-hidden="true">‹</span></Link
              ></Button
            >
            <h2 class="text-base font-semibold">{{ monthTitle }}</h2>
            <Button as-child variant="outline" size="icon"
              ><Link
                :href="`${base}/sessions?month=${month(1)}&view=${filters.view ?? 'calendar'}`"
                :aria-label="t('acNext')"
                ><span aria-hidden="true">›</span></Link
              ></Button
            >
          </div>
          <div class="flex gap-2">
            <Button as-child variant="outline"
              ><Link :href="`${base}/sessions?month=${filters.month}&view=calendar`">{{
                t('acCalendar')
              }}</Link></Button
            ><Button as-child variant="outline"
              ><Link :href="`${base}/sessions?month=${filters.month}&view=list`">{{
                t('acList')
              }}</Link></Button
            >
          </div>
          <p class="w-full text-xs text-muted-foreground">{{ t('acTimezone') }}: {{ timezone }}</p>
        </div>
        <AcademicCalendar
          v-if="filters.view !== 'list'"
          :month="filters.month"
          :days="calendar"
          :base="base"
          :selected="filters.day"
          :timezone="timezone"
        />
        <div v-if="filters.day" class="flex items-center justify-between text-sm">
          <span>{{ calendarDate(filters.day, locale) }}</span
          ><Link
            :href="`${base}/sessions?month=${filters.month}&view=${filters.view ?? 'calendar'}`"
            class="text-primary-ink"
            >{{ t('acAllDays') }}</Link
          >
        </div>
        <AcademicLessons
          :records="records as ServerPage<AcademicLesson>"
          :editable="canManage"
          :deletable="canSchedule"
          :timezone="timezone"
          @edit="edit"
          @remove="remove('sessions', $event.id)"
        />
      </template>
      <template v-else-if="section === 'builder'">
        <AcademicStructureEditor
          v-if="presets"
          :base="base"
          :structure="structure"
          :presets="presets"
          :can-manage="canManage"
        />
        <details class="panel space-y-3 p-5">
          <summary class="cursor-pointer text-sm font-semibold">
            <Clock3 class="me-2 inline size-4 text-primary" />{{ t('acTimezone') }} ·
            <bdi>{{ timezone }}</bdi>
          </summary>
          <p class="text-sm text-muted-foreground">{{ t('acTimezoneCopy') }}</p>
          <Button v-if="canManage" variant="outline" @click="editTimezone()">{{
            t('acEdit')
          }}</Button>
        </details>
      </template>
      <section
        v-else-if="section === 'catalog' && !kinds.length"
        class="panel flex flex-col items-center gap-4 p-8 text-center"
      >
        <span class="grid size-14 place-items-center rounded-2xl bg-primary/10 text-primary"
          ><Layers class="size-7"
        /></span>
        <h2 class="text-lg font-semibold">{{ t('asEmptyTitle') }}</h2>
        <p class="max-w-xl text-sm leading-7 text-muted-foreground">{{ t('asEmptyCopy') }}</p>
        <div class="flex flex-wrap justify-center gap-2">
          <Button v-if="canManage" as-child
            ><Link :href="`${base}/academics/builder`">{{ t('asBuild') }}</Link></Button
          ><Button as-child variant="outline"
            ><Link :href="`${base}/groups`">{{ t('groups') }}</Link></Button
          >
        </div>
      </section>
      <template v-else>
        <section
          v-if="section === 'catalog'"
          class="panel flex flex-wrap items-center justify-between gap-3 p-4"
        >
          <div class="min-w-0">
            <p class="text-xs text-muted-foreground">{{ t('asYourStructure') }}</p>
            <ol class="mt-2 flex flex-wrap items-center gap-1.5 text-sm">
              <li
                v-for="(layer, index) in builtLayers"
                :key="layer"
                class="flex items-center gap-1.5"
              >
                <span class="rounded-full bg-primary/10 px-3 py-1 font-medium text-primary-ink">{{
                  structure.layers[layer].many[locale]
                }}</span
                ><ChevronLeft
                  v-if="index < builtLayers.length - 1"
                  class="size-4 text-muted-foreground ltr:rotate-180"
                  aria-hidden="true"
                />
              </li>
            </ol>
          </div>
          <Button v-if="canManage" as-child variant="outline"
            ><Link :href="`${base}/academics/builder`"
              ><Layers class="size-4" />{{ t('asEdit') }}</Link
            ></Button
          >
        </section>
        <nav
          v-if="section === 'catalog' && kinds.length"
          class="grid grid-cols-2 gap-2 rounded-2xl border bg-card p-2 xl:grid-cols-4"
          :aria-label="t('acCatalog')"
        >
          <Link
            v-for="key in kinds"
            :key="key"
            view-transition
            preserve-scroll
            :href="`${base}/academics?kind=${key}`"
            :aria-current="kind === key ? 'page' : undefined"
            class="flex min-h-11 min-w-0 items-center justify-center gap-2 rounded-xl px-3 py-2 transition-colors focus-visible:outline-2 focus-visible:outline-primary"
            :class="
              kind === key
                ? 'border-primary/35 bg-primary/5 shadow-sm'
                : 'border-border bg-card hover:border-primary/25'
            "
            ><span class="text-primary"><component :is="kindIcons[key]" class="size-4" /></span
            ><span class="block text-sm font-semibold">{{ t(kindLabels[key]) }}</span
            ><span class="sr-only">{{ t(kindCopy[key]) }}</span></Link
          >
        </nav>
        <p v-if="section === 'catalog' && kinds.length" class="px-1 text-sm text-muted-foreground">
          {{ t(kindCopy[kind]) }}
        </p>
        <FilterBar @apply="filter">
          <label class="min-w-0 flex-1"
            ><span class="sr-only">{{ t('stSearchAction') }}</span
            ><input
              v-model="search"
              type="search"
              class="field-input"
              :placeholder="t('stSearchAction')" /></label
          ><label v-if="staff" class="flex min-h-11 items-center gap-2 text-sm"
            ><input v-model="archived" type="checkbox" />{{ t('acArchived') }}</label
          >
        </FilterBar>
        <section :class="section === 'groups' ? 'space-y-4' : 'panel overflow-hidden'">
          <EmptyState
            v-if="!records.data.length"
            :title="t('mgEmpty')"
            :description="t('acEmptyCopy')"
          />
          <div v-else :class="section === 'groups' ? 'grid gap-4 md:grid-cols-2' : 'data-list'">
            <article
              v-for="row in records.data as (AcademicDefinition | AcademicGroup)[]"
              :key="row.id"
              class="flex flex-wrap items-center justify-between gap-4"
              :class="
                section === 'groups'
                  ? 'rounded-2xl border border-border bg-card p-5 shadow-sm transition-colors hover:border-primary/30'
                  : 'data-row'
              "
            >
              <div class="flex min-w-0 items-start gap-3">
                <span
                  class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/5 text-primary"
                  ><Users v-if="section === 'groups'" class="size-5" /><component
                    :is="kindIcons[kind]"
                    v-else
                    class="size-5"
                /></span>
                <div class="min-w-0">
                  <Link
                    v-if="section === 'groups'"
                    :href="(row as AcademicGroup).url"
                    class="font-semibold text-primary-ink"
                    >{{ locale === 'ar' ? row.name_ar : row.name_en }}</Link
                  >
                  <h2 v-else class="font-semibold">
                    {{ locale === 'ar' ? row.name_ar : row.name_en }}
                  </h2>
                  <p v-if="section === 'groups'" class="mt-2 text-xs text-muted-foreground">
                    {{ groupMeta(row as AcademicGroup) }}
                  </p>
                  <StatusBadge
                    v-if="section === 'groups' && (row as AcademicGroup).private"
                    class="mt-3"
                    :label="t('asPrivate')"
                  />
                  <p v-else class="mt-2 text-xs text-muted-foreground">
                    {{ recordMeta(row) }}
                  </p>
                  <StatusBadge v-if="row.archived" class="mt-3" :label="t('acArchived')" />
                </div>
              </div>
              <div v-if="canManage" class="flex flex-wrap gap-2">
                <ActionButton
                  v-if="!row.archived"
                  :icon="Pencil"
                  :label="t('acEdit')"
                  @click="edit(row)"
                />
                <ActionButton
                  :icon="row.archived ? ArchiveRestore : Archive"
                  :label="t(row.archived ? 'acRestore' : 'acArchive')"
                  :destructive="!row.archived"
                  @click="lifecycle(row)"
                />
                <ActionButton
                  v-if="canSchedule"
                  :icon="Trash2"
                  :label="t('acDelete')"
                  destructive
                  @click="remove(section === 'groups' ? 'groups' : 'definition', row.id)"
                />
              </div>
            </article>
          </div>
          <ServerPagination :page="records" />
        </section>
      </template>
      <AcademicEditor
        v-if="canManage && options"
        v-model:open="open"
        :mode="mode"
        :url="url"
        :title="editorTitle"
        :description="description"
        :method="method"
        :record="editing"
        :options="options"
        :timezone="timezone"
        @saved="saved"
      /></div
  ></component>
</template>
