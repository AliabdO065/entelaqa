<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { Bilingual } from '@/types';
const model = defineModel<Bilingual[]>({ required: true });
const { t } = usePreferences();
</script>
<template>
  <section class="panel space-y-4 p-5">
    <div class="flex items-center justify-between gap-3">
      <h2 class="font-semibold">{{ t('ctSubjects') }}</h2>
      <Button
        variant="outline"
        :disabled="model.length >= 20"
        @click="model.push({ ar: '', en: '' })"
        >{{ t('mgAdd') }}</Button
      >
    </div>
    <div
      v-for="(item, index) in model"
      :key="index"
      class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]"
    >
      <FormField
        v-model="item.ar"
        :label="t('wsArabicName')"
        input-dir="rtl"
        required
        :maxlength="120"
      /><FormField
        v-model="item.en"
        :label="t('wsEnglishName')"
        input-dir="ltr"
        required
        :maxlength="120"
      /><Button variant="outline" @click="model.splice(index, 1)">{{ t('mgRemove') }}</Button>
    </div>
  </section>
</template>
