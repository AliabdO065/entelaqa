<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StateBoundary from '@/components/workspace/StateBoundary.vue';
import StateSelect from '@/components/workspace/StateSelect.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import StudentTable from '@/components/StudentTable.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { ViewState } from '@/types/workspace';
const props = withDefaults(defineProps<{ initialState?: ViewState }>(), { initialState: 'ready' });
const state = ref<ViewState>(props.initialState);
const { t } = usePreferences();
</script>
<template>
  <Head :title="t('wsStateGallery')" /><DashboardLayout :title="t('wsStateGallery')" active="states"
    ><div class="space-y-7">
      <DemoBanner /><PageHeader
        :title="t('wsStateGallery')"
        :description="t('wsStateCopy')"
      /><StateSelect v-model="state" /><StateBoundary v-model="state"
        ><div class="panel overflow-hidden">
          <p class="p-5 text-sm text-muted-foreground">{{ t('wsReadyCopy') }}</p>
          <StudentTable /></div
      ></StateBoundary></div
  ></DashboardLayout>
</template>
