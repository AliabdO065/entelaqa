<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Users } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FormField from '@/components/FormField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
const { t, number } = usePreferences();
const name = ref('');
const touched = ref(false);
const valid = ref(false);
const confirmOpen = ref(false);
function validate() {
  touched.value = true;
  valid.value = !!name.value.trim();
  if (!valid.value) document.getElementById('example-name')?.focus();
}
function clear() {
  name.value = '';
  touched.value = false;
  valid.value = false;
}
const colors = [
  { key: 'navy', color: '#0C1427' },
  { key: 'indigo', color: '#655CF6' },
  { key: 'emerald', color: '#10B981' },
] as const;
</script>
<template>
  <Head :title="t('components')" /><DashboardLayout active="components" :title="t('components')"
    ><div class="space-y-7">
      <PageHeader :title="t('libraryTitle')" :description="t('libraryCopy')"
        ><StatusBadge :label="t('demo')" tone="primary"
      /></PageHeader>
      <section class="panel p-6">
        <p class="eyebrow">{{ t('foundations') }}</p>
        <h2 class="mt-3 text-3xl font-semibold">{{ t('typography') }}</h2>
        <p class="mt-3 max-w-2xl text-sm text-muted-foreground">{{ t('typographyCopy') }}</p>
        <div class="mt-7 grid gap-3 sm:grid-cols-3">
          <div v-for="color in colors" :key="color.key" class="overflow-hidden rounded-xl border">
            <div class="h-16" :style="{ background: color.color }" />
            <div class="flex items-center justify-between gap-2 bg-card px-4 py-3 text-xs">
              <span class="font-medium">{{ t(color.key) }}</span
              ><span class="text-muted-foreground" dir="ltr">{{ color.color }}</span>
            </div>
          </div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
          <StatusBadge :label="t('active')" tone="success" /><StatusBadge
            :label="t('needsAttention')"
            tone="warning"
          /><StatusBadge :label="t('upcoming')" tone="primary" /><StatusBadge :label="t('draft')" />
        </div>
      </section>
      <div class="grid gap-5 xl:grid-cols-2">
        <section class="panel p-6">
          <h2 class="mb-6 font-semibold">{{ t('formExample') }}</h2>
          <form class="space-y-5" novalidate @submit.prevent="validate">
            <FormField
              id="example-name"
              v-model="name"
              :label="t('fullName')"
              :hint="t('fullNameHint')"
              :placeholder="t('namePlaceholder')"
              :error="touched && !name.trim() ? t('nameRequired') : ''"
              required
              @update:model-value="valid = false"
            />
            <p v-if="valid" role="status" class="text-sm text-success">{{ t('validExample') }}</p>
            <div class="flex flex-wrap gap-3">
              <Button type="submit">{{ t('showValidation') }}</Button
              ><Button type="button" variant="outline" @click="confirmOpen = true">{{
                t('clearForm')
              }}</Button>
            </div>
          </form>
        </section>
        <section class="panel">
          <EmptyState :title="t('emptyTitle')" :description="t('emptyCopy')" />
        </section>
        <section class="panel p-6">
          <h2 class="mb-6 font-semibold">{{ t('loading') }}</h2>
          <LoadingSkeleton />
        </section>
        <StatCard
          :label="t('activeStudents')"
          :value="number(128)"
          :hint="t('studentsChange')"
          :icon="Users"
          trend
        />
      </div>
      <ConfirmDialog
        v-model:open="confirmOpen"
        :title="t('confirmTitle')"
        :description="t('confirmCopy')"
        @confirm="clear"
      /></div
  ></DashboardLayout>
</template>
