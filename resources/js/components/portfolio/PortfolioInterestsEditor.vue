<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import ActionButton from '@/components/ActionButton.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { PortfolioInterest } from '@/types/portfolio';
const interests = defineModel<PortfolioInterest[]>({ required: true });
const { t } = usePreferences();
const labels = { hobby: 'uxHobby', sport: 'uxSport', game: 'uxGame', talent: 'uxTalent' } as const;
</script>
<template>
  <section id="pf-interests" class="scroll-mt-24 space-y-5 border-t pt-6">
    <div>
      <h3 class="font-semibold">{{ t('uxInterests') }}</h3>
      <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ t('uxInterestsCopy') }}</p>
    </div>
    <article
      v-for="(interest, index) in interests"
      :key="index"
      class="space-y-4 rounded-2xl border bg-muted/20 p-4"
    >
      <div class="flex items-end gap-3">
        <label class="min-w-0 flex-1 space-y-2 text-sm"
          ><span>{{ t('uxInterestCategory') }}</span
          ><select v-model="interest.category" class="field-input">
            <option v-for="(key, value) in labels" :key="value" :value="value">{{ t(key) }}</option>
          </select></label
        ><ActionButton :icon="Trash2" :label="t('pfRemove')" @click="interests.splice(index, 1)" />
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField
          v-model="interest.name.ar"
          :label="t('uxInterestName')"
          :maxlength="80"
          required
        /><FormField
          v-model="interest.name.en"
          :label="t('uxInterestEnglish')"
          :maxlength="80"
          input-dir="ltr"
        />
      </div>
    </article>
    <Button
      v-if="interests.length < 12"
      type="button"
      variant="outline"
      @click="interests.push({ category: 'hobby', name: { ar: '', en: '' } })"
      ><Plus class="size-4" />{{ t('uxInterestAdd') }}</Button
    >
  </section>
</template>
