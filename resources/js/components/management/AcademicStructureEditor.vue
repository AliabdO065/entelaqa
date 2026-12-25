<script setup lang="ts">
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Layers } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { AcademicStructure, AcademicStructureLayer } from '@/types/academics';

// Owner/admin settings: which academic layers the workspace uses and what each is called.
const props = defineProps<{
  base: string;
  structure: AcademicStructure;
  presets: Record<string, AcademicStructure>;
  canManage: boolean;
}>();
const { t } = usePreferences();
const layers = ['school_years', 'terms', 'grade_levels', 'subjects', 'groups'] as const;
type Layer = (typeof layers)[number];
const layerKeys: Record<Layer, TranslationKey> = {
  school_years: 'asLayerYears',
  terms: 'asLayerTerms',
  grade_levels: 'asLayerLevels',
  subjects: 'asLayerSubjects',
  groups: 'asLayerGroups',
};
const presetKeys: Record<string, TranslationKey> = {
  school: 'asPresetSchool',
  levels: 'asPresetLevels',
  courses: 'asPresetCourses',
  private: 'asPresetPrivate',
};
const clone = (value: AcademicStructure) => JSON.parse(JSON.stringify(value)) as AcademicStructure;
const form = reactive(clone(props.structure));
const busy = ref(false),
  error = ref(''),
  saved = ref(false);
function choosePreset(name: string) {
  const preset = props.presets[name];
  if (!preset) return;
  form.preset = name;
  for (const layer of layers) form.layers[layer] = clone(preset).layers[layer];
}
function toggle(layer: Layer, row: AcademicStructureLayer, value: boolean) {
  row.on = value;
  // Terms live inside academic years.
  if (layer === 'school_years' && !value) form.layers.terms.on = false;
}
async function save() {
  busy.value = true;
  error.value = '';
  saved.value = false;
  const body = new FormData();
  body.append('preset', form.preset);
  for (const layer of layers) {
    const row = form.layers[layer];
    body.append(`layers[${layer}][on]`, row.on ? '1' : '0');
    for (const kind of ['one', 'many'] as const)
      for (const locale of ['ar', 'en'] as const)
        body.append(`layers[${layer}][${kind}][${locale}]`, row[kind][locale]);
  }
  const result = await submitManagement(`${props.base}/academics/structure`, body);
  busy.value = false;
  if (!result.ok) {
    error.value = Object.values(result.errors ?? {}).flat()[0] ?? t('acError');
    return;
  }
  saved.value = true;
  router.reload();
}
</script>
<template>
  <details class="panel space-y-4 p-5" :open="!structure.preset || structure.preset === 'school'">
    <summary class="cursor-pointer text-sm font-semibold">
      <Layers class="me-2 inline size-4 text-primary" />{{ t('asTitle') }} ·
      {{ t(presetKeys[structure.preset] ?? 'asPresetSchool') }}
    </summary>
    <p class="text-sm leading-7 text-muted-foreground">{{ t('asCopy') }}</p>
    <fieldset :disabled="!canManage || busy" class="space-y-4">
      <label class="block space-y-2 text-sm font-medium"
        ><span>{{ t('asPreset') }}</span
        ><select
          class="field-input"
          :value="form.preset"
          @change="choosePreset(($event.target as HTMLSelectElement).value)"
        >
          <option v-for="(key, name) in presetKeys" :key="name" :value="name">
            {{ t(key) }}
          </option>
        </select></label
      >
      <div class="grid gap-3">
        <div
          v-for="layer in layers"
          :key="layer"
          class="grid gap-3 rounded-xl border border-border p-3 md:grid-cols-[10rem_1fr]"
        >
          <label class="flex items-center gap-2 text-sm font-semibold"
            ><input
              v-if="layer !== 'groups'"
              type="checkbox"
              :checked="form.layers[layer].on"
              :disabled="layer === 'terms' && !form.layers.school_years.on"
              @change="
                toggle(layer, form.layers[layer], ($event.target as HTMLInputElement).checked)
              "
            />{{ t(layerKeys[layer]) }}</label
          >
          <div v-if="form.layers[layer].on" class="grid gap-2 sm:grid-cols-2">
            <label class="text-xs"
              >{{ t('asOneAr')
              }}<input v-model="form.layers[layer].one.ar" maxlength="40" class="field-input mt-1"
            /></label>
            <label class="text-xs"
              >{{ t('asManyAr')
              }}<input v-model="form.layers[layer].many.ar" maxlength="40" class="field-input mt-1"
            /></label>
            <label class="text-xs"
              >{{ t('asOneEn')
              }}<input
                v-model="form.layers[layer].one.en"
                maxlength="40"
                dir="ltr"
                class="field-input mt-1"
            /></label>
            <label class="text-xs"
              >{{ t('asManyEn')
              }}<input
                v-model="form.layers[layer].many.en"
                maxlength="40"
                dir="ltr"
                class="field-input mt-1"
            /></label>
          </div>
          <p v-else class="text-xs text-muted-foreground">{{ t('asOff') }}</p>
        </div>
      </div>
      <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
      <p v-if="saved" role="status" class="text-sm text-primary-ink">{{ t('acSaved') }}</p>
      <Button v-if="canManage" :disabled="busy" @click="save">{{ t('acSave') }}</Button>
    </fieldset>
  </details>
</template>
