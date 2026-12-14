<script setup lang="ts">
import { computed, ref, watch, reactive } from 'vue';
import FilterBar from '@/components/FilterBar.vue';
import { ArrowUpDown, ArrowUp, ArrowDown, ChevronLeft, ChevronRight, Search } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { TableColumn, TableRow } from '@/types';
import type { TableFilter } from '@/types/workspace';
const props = withDefaults(
  defineProps<{
    columns: TableColumn[];
    rows: TableRow[];
    caption: string;
    searchPlaceholder?: string;
    filterKey?: string;
    filterLabel?: string;
    pageSize?: number;
    filters?: TableFilter[];
  }>(),
  { searchPlaceholder: '', filterKey: '', filterLabel: '', pageSize: 5, filters: () => [] },
);
const { t, number } = usePreferences();
const query = ref('');
const sortKey = ref('');
const ascending = ref(true);
function sortBy(key: string) {
  ascending.value = sortKey.value === key ? !ascending.value : true;
  sortKey.value = key;
  page.value = 1;
}
const selections = reactive<Record<string, string>>({});
const page = ref(1);
const normalize = (s: string) =>
  s
    .normalize('NFKD')
    .replace(/[\u064B-\u065F]/g, '')
    .toLocaleLowerCase();
const effectiveFilters = computed(() =>
  props.filters.length
    ? props.filters
    : props.filterKey
      ? [{ key: props.filterKey, label: props.filterLabel || t('allGroups') }]
      : [],
);
const options = (key: string) =>
  [...new Set(props.rows.map((row) => String(row[key] ?? '')))].filter(Boolean);
watch(
  [effectiveFilters, () => props.rows],
  () => {
    for (const item of effectiveFilters.value)
      if (!selections[item.key] || !options(item.key).includes(selections[item.key]!))
        selections[item.key] = '';
  },
  { immediate: true },
);
const filtered = computed(() =>
  props.rows.filter(
    (row) =>
      effectiveFilters.value.every(
        (item) => !selections[item.key] || String(row[item.key]) === selections[item.key],
      ) &&
      Object.values(row).some((value) => normalize(String(value)).includes(normalize(query.value))),
  ),
);
const sorted = computed(() => {
  if (!sortKey.value) return filtered.value;
  return [...filtered.value].sort((a, b) => {
    const x = a[sortKey.value] ?? '',
      y = b[sortKey.value] ?? '';
    const result =
      typeof x === 'number' && typeof y === 'number'
        ? x - y
        : String(x).localeCompare(String(y), undefined, { numeric: true, sensitivity: 'base' });
    return ascending.value ? result : -result;
  });
});
const pageCount = computed(() => Math.max(1, Math.ceil(filtered.value.length / props.pageSize)));
const visible = computed(() =>
  sorted.value.slice((page.value - 1) * props.pageSize, page.value * props.pageSize),
);
watch([query, () => props.rows], () => {
  page.value = 1;
});
watch(
  selections,
  () => {
    page.value = 1;
  },
  { deep: true },
);
function reset() {
  query.value = '';
  for (const key of Object.keys(selections)) selections[key] = '';
}
</script>
<template>
  <div>
    <FilterBar>
      <label class="relative block min-w-0 flex-1 sm:min-w-40"
        ><Search
          class="pointer-events-none absolute start-3 top-3.5 size-4 text-muted-foreground"
          aria-hidden="true" /><input
          v-model="query"
          type="search"
          :aria-label="searchPlaceholder || t('searchStudents')"
          :placeholder="searchPlaceholder || t('searchStudents')"
          class="field-input bg-muted/35 ps-10"
          data-testid="table-search" /></label
      ><select
        v-for="item in effectiveFilters"
        :key="item.key"
        v-model="selections[item.key]"
        class="field-input sm:w-52"
        :aria-label="item.label"
      >
        <option value="">{{ item.label }}</option>
        <option v-for="option in options(item.key)" :key="option" :value="option">
          {{ option }}
        </option>
      </select>
    </FilterBar>
    <template v-if="visible.length">
      <div class="hidden overflow-x-auto md:block">
        <table class="data-table">
          <caption class="sr-only">
            {{
              caption
            }}
          </caption>
          <thead class="bg-muted/35 text-xs text-muted-foreground">
            <tr>
              <th
                v-for="col in columns"
                :key="col.key"
                :class="['px-6 py-3 font-medium', col.align === 'end' ? 'text-end' : 'text-start']"
                scope="col"
                :aria-sort="
                  sortKey === col.key ? (ascending ? 'ascending' : 'descending') : undefined
                "
              >
                <button
                  v-if="col.key !== 'actions'"
                  type="button"
                  class="sort-heading"
                  @click="sortBy(col.key)"
                >
                  {{ col.label
                  }}<component
                    :is="sortKey === col.key ? (ascending ? ArrowUp : ArrowDown) : ArrowUpDown"
                    class="size-3.5"
                    aria-hidden="true"
                  /></button
                ><template v-else>{{ col.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in visible"
              :key="row.id"
              class="border-t transition-colors hover:bg-muted/35"
            >
              <td
                v-for="col in columns"
                :key="col.key"
                :aria-label="col.key === 'actions' ? col.label : undefined"
                :class="['px-5 py-3', col.align === 'end' && 'text-end']"
              >
                <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">{{
                  row[col.key]
                }}</slot>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <ul class="divide-y md:hidden" :aria-label="caption">
        <li v-for="row in visible" :key="row.id" class="data-row space-y-3">
          <div
            v-for="(col, index) in columns"
            :key="col.key"
            :class="['flex items-center justify-between gap-3', index === 0 && 'mb-4']"
          >
            <span v-if="index !== 0" class="text-xs text-muted-foreground">{{ col.label }}</span
            ><span
              :class="
                index === 0
                  ? 'min-w-0 break-words font-medium'
                  : 'min-w-0 max-w-[70%] text-end text-sm [overflow-wrap:anywhere]'
              "
              ><slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">{{
                row[col.key]
              }}</slot></span
            >
          </div>
        </li>
      </ul>
    </template>
    <EmptyState v-else :title="t('noResults')" :description="t('noResultsCopy')"
      ><Button variant="outline" @click="reset">{{ t('resetFilters') }}</Button></EmptyState
    >
    <div
      class="flex items-center justify-between gap-3 border-t px-5 py-3 text-xs text-muted-foreground sm:px-6"
    >
      <p aria-live="polite">
        {{ t('showing') }} {{ number(filtered.length ? (page - 1) * pageSize + 1 : 0) }}–{{
          number(Math.min(page * pageSize, filtered.length))
        }}
        {{ t('of') }} {{ number(filtered.length) }}
      </p>
      <div class="flex items-center gap-1">
        <button
          class="icon-button disabled:cursor-default disabled:opacity-30"
          :disabled="page <= 1"
          :aria-label="t('previous')"
          @click="page--"
        >
          <ChevronLeft class="size-4 rtl:rotate-180" /></button
        ><span class="px-1 tabular-nums">{{ number(page) }} / {{ number(pageCount) }}</span
        ><button
          class="icon-button disabled:cursor-default disabled:opacity-30"
          :disabled="page >= pageCount"
          :aria-label="t('next')"
          @click="page++"
        >
          <ChevronRight class="size-4 rtl:rotate-180" />
        </button>
      </div>
    </div>
  </div>
</template>
