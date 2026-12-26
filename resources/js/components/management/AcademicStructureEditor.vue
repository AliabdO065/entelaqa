<script setup lang="ts">
import { reactive, ref, type Component } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { BookOpen, CalendarDays, Check, GraduationCap, Library, Users } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { AcademicStructure } from '@/types/academics';

// Structure builder (2026-12-26): the workspace starts empty; the owner switches on only the layers they use,
// names them, and saves. The academic page then shows what was built.
const props = defineProps<{
  base: string;
  structure: AcademicStructure;
  presets: Record<string, AcademicStructure>;
  canManage: boolean;
}>();
const { t } = usePreferences();
const layers = ['school_years', 'terms', 'grade_levels', 'subjects', 'groups'] as const;
type Layer = (typeof layers)[number];
const meta: Record<Layer, { label: TranslationKey; hint: TranslationKey; icon: Component }> = {
  school_years: { label: 'asLayerYears', hint: 'asHintYears', icon: CalendarDays },
  terms: { label: 'asLayerTerms', hint: 'asHintTerms', icon: BookOpen },
  grade_levels: { label: 'asLayerLevels', hint: 'asHintLevels', icon: GraduationCap },
  subjects: { label: 'asLayerSubjects', hint: 'asHintSubjects', icon: Library },
  groups: { label: 'asLayerGroups', hint: 'asHintGroups', icon: Users },
};
const presetKeys: Record<string, TranslationKey> = {
  custom: 'asPresetCustom',
  school: 'asPresetSchool',
  levels: 'asPresetLevels',
  courses: 'asPresetCourses',
  private: 'asPresetPrivate',
};
const clone = (value: AcademicStructure) => JSON.parse(JSON.stringify(value)) as AcademicStructure;
const form = reactive(clone(props.structure));
const busy = ref(false),
  error = ref('');
function choosePreset(name: string) {
  const preset = props.presets[name];
  if (!preset) return;
  form.preset = name;
  for (const layer of layers) form.layers[layer] = clone(preset).layers[layer];
}
function toggle(layer: Layer, value: boolean) {
  form.layers[layer].on = value;
  // Terms live inside academic years.
  if (layer === 'school_years' && !value) form.layers.terms.on = false;
  if (layer === 'terms' && value) form.layers.school_years.on = true;
}
async function save() {
  busy.value = true;
  error.value = '';
  const body = new FormData();
  body.append('preset', form.preset in props.presets ? form.preset : 'custom');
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
  router.visit(`${props.base}/academics`);
}
</script>
<template>
  <div class="space-y-6">
    <section class="panel space-y-4 p-5">
      <div>
        <h2 class="font-semibold">{{ t('asStep1') }}</h2>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('asStep1Copy') }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          v-for="(key, name) in presetKeys"
          :key="name"
          type="button"
          :disabled="!canManage || busy"
          class="inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm transition-colors hover:border-primary/40 focus-visible:outline-2 focus-visible:outline-primary"
          :class="form.preset === name ? 'border-primary bg-primary/10 text-primary-ink' : ''"
          :aria-pressed="form.preset === name"
          @click="choosePreset(name)"
        >
          <Check v-if="form.preset === name" class="size-4" />{{ t(key) }}
        </button>
      </div>
    </section>
    <section class="panel space-y-4 p-5">
      <div>
        <h2 class="font-semibold">{{ t('asStep2') }}</h2>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('asStep2Copy') }}</p>
      </div>
      <fieldset :disabled="!canManage || busy" class="grid gap-3">
        <div
          v-for="layer in layers"
          :key="layer"
          class="rounded-2xl border p-4 transition-colors"
          :class="form.layers[layer].on ? 'border-primary/40 bg-primary/5' : 'border-border'"
        >
          <label class="flex cursor-pointer items-start gap-3">
            <input
              v-if="layer !== 'groups'"
              type="checkbox"
              class="mt-1 size-5 accent-primary"
              :checked="form.layers[layer].on"
              @change="toggle(layer, ($event.target as HTMLInputElement).checked)"
            />
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-card text-primary"
              ><component :is="meta[layer].icon" class="size-5"
            /></span>
            <span class="min-w-0">
              <span class="block font-semibold">{{ t(meta[layer].label) }}</span>
              <span class="mt-1 block text-xs leading-relaxed text-muted-foreground">{{
                t(meta[layer].hint)
              }}</span>
            </span>
          </label>
          <div v-if="form.layers[layer].on" class="mt-4 grid gap-3 sm:grid-cols-2">
            <label class="text-xs font-medium"
              >{{ t('asOneAr')
              }}<input v-model="form.layers[layer].one.ar" maxlength="40" class="field-input mt-1"
            /></label>
            <label class="text-xs font-medium"
              >{{ t('asManyAr')
              }}<input v-model="form.layers[layer].many.ar" maxlength="40" class="field-input mt-1"
            /></label>
            <details class="sm:col-span-2">
              <summary class="cursor-pointer text-xs text-muted-foreground">
                {{ t('asEnglishNames') }}
              </summary>
              <div class="mt-3 grid gap-3 sm:grid-cols-2">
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
            </details>
          </div>
        </div>
      </fieldset>
    </section>
    <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
    <div v-if="canManage" class="flex flex-wrap gap-2">
      <Button :disabled="busy" @click="save">{{ t(busy ? 'loading' : 'asSaveStructure') }}</Button>
      <Button as-child variant="outline"
        ><Link :href="`${base}/academics`">{{ t('cancel') }}</Link></Button
      >
    </div>
  </div>
</template>
