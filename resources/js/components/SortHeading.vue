<script setup lang="ts">
import { ArrowUpDown, ArrowUp, ArrowDown } from '@lucide/vue';
import { useTableSort } from '@/composables/useTableSort';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ column: string; label: string }>();
const { sort, direction, toggle } = useTableSort();
const { t } = usePreferences();
</script>
<template>
  <button
    type="button"
    class="sort-heading"
    :aria-label="
      label + ': ' + t(sort === column && direction === 'asc' ? 'sortDescending' : 'sortAscending')
    "
    @click="toggle(column)"
  >
    {{ label
    }}<component
      :is="sort === column ? (direction === 'asc' ? ArrowUp : ArrowDown) : ArrowUpDown"
      class="size-3.5 shrink-0"
      :class="sort !== column && 'opacity-40'"
      aria-hidden="true"
    />
  </button>
</template>
