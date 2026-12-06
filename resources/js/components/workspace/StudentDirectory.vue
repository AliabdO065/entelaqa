<script setup lang="ts">
import { ref } from 'vue';
import { Plus } from '@lucide/vue';
import StudentTable from '@/components/StudentTable.vue';
import StudentDrawer from './StudentDrawer.vue';
import CredentialReset from './CredentialReset.vue';
import StateBoundary from './StateBoundary.vue';
import StateSelect from './StateSelect.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { StudentRecord, ViewState } from '@/types/workspace';
withDefaults(defineProps<{ admin?: boolean }>(), { admin: false });
const { t, locale } = usePreferences();
const editing = ref<StudentRecord | null>(null);
const drawer = ref(false);
const resetOpen = ref(false);
const selected = ref<StudentRecord | null>(null);
const state = ref<ViewState>('ready');
function edit(student: StudentRecord) {
  editing.value = student;
  drawer.value = true;
}
function reset(student: StudentRecord) {
  selected.value = student;
  resetOpen.value = true;
}
</script>
<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <StateSelect v-model="state" /><Button
        @click="
          editing = null;
          drawer = true;
        "
        ><Plus class="size-4" aria-hidden="true" />{{ t('wsAddStudent') }}</Button
      >
    </div>
    <StateBoundary v-model="state"
      ><div class="panel overflow-hidden">
        <StudentTable :admin="admin" management @edit="edit" @reset="reset" /></div></StateBoundary
    ><StudentDrawer v-model:open="drawer" :student="editing" :admin="admin" /><CredentialReset
      v-model:open="resetOpen"
      :name="selected?.name[locale] ?? ''"
    />
  </div>
</template>
