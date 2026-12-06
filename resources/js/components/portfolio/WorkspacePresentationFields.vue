<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { WorkspacePresentation } from '@/types/workspace-presentation';
const model = defineModel<WorkspacePresentation>({ required: true });
const { t } = usePreferences();
</script>
<template>
  <section id="pf-workspace" class="scroll-mt-24 space-y-6 border-t pt-6">
    <div>
      <h3 class="font-semibold">{{ t('unContact') }}</h3>
      <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ t('unContactCopy') }}</p>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField
        v-model="model.public_contact_phone"
        type="tel"
        :label="t('mgPublicPhone')"
      /><FormField
        v-model="model.public_contact_email"
        type="email"
        :label="t('ctPublicEmail')"
      /><FormField
        v-model="model.public_address_ar"
        :label="t('ctAddressAr')"
        :maxlength="255"
      /><FormField
        v-model="model.public_address_en"
        :label="t('ctAddressEn')"
        input-dir="ltr"
        :maxlength="255"
      />
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      <label class="space-y-2 text-sm"
        ><span>{{ t('ctBrand') }}</span
        ><select v-model="model.brand_color" class="field-input">
          <option value="indigo">{{ t('ctIndigo') }}</option>
          <option value="emerald">{{ t('ctEmerald') }}</option>
        </select></label
      ><label class="space-y-2 text-sm"
        ><span>{{ t('ctDefault') }}</span
        ><select v-model="model.default_appearance" class="field-input">
          <option value="light">{{ t('ctLight') }}</option>
          <option value="dark">{{ t('ctDark') }}</option>
        </select></label
      >
    </div>
    <p class="text-xs leading-6 text-muted-foreground">{{ t('ctThemeCopy') }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
      <label class="space-y-2 text-sm"
        ><span>{{ t('mgExperienceAr') }}</span
        ><textarea
          v-model="model.experience_ar"
          class="field-input min-h-24"
          maxlength="3000"
          dir="rtl"
        /></label
      ><label class="space-y-2 text-sm"
        ><span>{{ t('mgExperienceEn') }}</span
        ><textarea
          v-model="model.experience_en"
          class="field-input min-h-24"
          maxlength="3000"
          dir="ltr"
        />
      </label>
    </div>
    <section
      v-for="key in ['specializations', 'public_grade_levels'] as const"
      :key="key"
      class="space-y-4 rounded-2xl border p-4"
    >
      <div class="flex items-center justify-between gap-3">
        <h4 class="text-sm font-semibold">
          {{ t(key === 'specializations' ? 'mgSubjects' : 'mgLevels') }}
        </h4>
        <Button
          type="button"
          variant="outline"
          :disabled="model[key].length >= 20"
          @click="model[key].push({ ar: '', en: '' })"
          >{{ t('mgAdd') }}</Button
        >
      </div>
      <div
        v-for="(entry, i) in model[key]"
        :key="i"
        class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]"
      >
        <FormField
          v-model="entry.ar"
          :label="t('wsArabicName')"
          :maxlength="120"
          required
        /><FormField
          v-model="entry.en"
          :label="t('wsEnglishName')"
          :maxlength="120"
          input-dir="ltr"
          required
        /><Button type="button" variant="ghost" @click="model[key].splice(i, 1)">{{
          t('mgRemove')
        }}</Button>
      </div>
    </section>
    <p class="rounded-xl bg-primary/5 p-4 text-xs leading-7 text-muted-foreground">
      {{ t('unAvailabilityCopy') }}
    </p>
  </section>
</template>
