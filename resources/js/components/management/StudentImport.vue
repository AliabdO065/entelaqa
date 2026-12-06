<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import StudentCredentials from './StudentCredentials.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { Bilingual } from '@/types';
import type {
  ImportPreview,
  StudentOptions,
  StudentCredentials as Credentials,
} from '@/types/students';
const props = defineProps<{ base: string; workspace: Bilingual; options: StudentOptions }>();
const open = defineModel<boolean>('open', { default: false });
const { t, locale } = usePreferences();
const file = ref<File | null>(null),
  preview = ref<ImportPreview | null>(null),
  credentials = ref<Credentials[]>([]),
  busy = ref(false),
  error = ref(''),
  changed = ref(false);
let version = 0;
watch(open, (value) => {
  version++;
  file.value = null;
  preview.value = null;
  credentials.value = [];
  error.value = '';
  if (!value && changed.value) {
    changed.value = false;
    router.reload();
  }
});
const remove = router.on('start', () => {
  version++;
  changed.value = false;
  open.value = false;
  preview.value = null;
  credentials.value = [];
  file.value = null;
});
onBeforeUnmount(() => {
  version++;
  preview.value = null;
  credentials.value = [];
  file.value = null;
  remove();
  window.removeEventListener('pagehide', discardOnPageHide);
});
function discardOnPageHide() {
  version++;
  credentials.value = [];
  file.value = null;
  preview.value = null;
  changed.value = false;
  open.value = false;
}
window.addEventListener('pagehide', discardOnPageHide);
async function submit(confirm = false) {
  if (!file.value) return;
  const current = version;
  busy.value = true;
  error.value = '';
  const body = new FormData();
  body.append('file', file.value);
  if (confirm && preview.value) {
    body.append('preview_token', preview.value.preview_token);
    body.append('confirmed', '1');
  }
  try {
    const result = await submitManagement(
      `${props.base}/import/${confirm ? 'confirm' : 'preview'}`,
      body,
    );
    if (current !== version) {
      if (confirm && result.ok) router.reload();
      return;
    }
    if (!result.ok) {
      error.value =
        Object.values(result.errors ?? {})
          .flat()
          .join(' ') || t('stFailure');
      if (confirm) preview.value = null;
    } else if (confirm) {
      changed.value = true;
      credentials.value = result.payload.credentials;
      preview.value = null;
      file.value = null;
    } else preview.value = result.payload;
  } catch {
    if (current === version) error.value = t('stFailure');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <PreviewOverlay v-model:open="open" :title="t('stImport')" :description="t('stCsvCopy')" wide>
    <StudentCredentials v-if="credentials.length" :credentials="credentials" />
    <div v-else class="space-y-5">
      <p class="rounded-xl bg-primary-soft p-3 text-sm text-primary-ink">
        {{ t('stImportWorkspace') }}: {{ workspace[locale] }}
      </p>
      <p class="break-words text-sm leading-relaxed text-muted-foreground">
        {{ t('stCsvHeaders') }}
      </p>
      <details class="text-sm">
        <summary class="cursor-pointer text-primary-ink">
          {{ t('stGroupIds') }} / {{ t('stGradeIds') }}
        </summary>
        <p class="mt-2">
          {{ t('stGroupIds') }}:
          {{ options.groups.map((g) => `${g.id} = ${g.name[locale]}`).join(' · ') || '—' }}
        </p>
        <p>
          {{ t('stGradeIds') }}:
          {{ options.grade_levels.map((g) => `${g.id} = ${g.name[locale]}`).join(' · ') || '—' }}
        </p>
      </details>
      <p
        v-if="error"
        role="alert"
        class="rounded-xl border border-destructive p-3 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <label class="block space-y-2 text-sm"
        ><span>{{ t('stCsvFile') }}</span
        ><input
          :disabled="busy"
          type="file"
          accept=".csv,text/csv"
          class="field-input"
          @change="
            file = ($event.target as HTMLInputElement).files?.[0] ?? null;
            preview = null;
          "
      /></label>
      <Button :disabled="busy || !file" @click="submit()">{{
        t(busy ? 'loading' : 'stPreview')
      }}</Button>
      <div v-if="preview" class="space-y-4">
        <div class="max-h-80 overflow-auto rounded-xl border">
          <table class="data-table">
            <thead class="bg-muted">
              <tr>
                <th class="p-3 text-start">{{ t('stRow') }}</th>
                <th class="p-3 text-start">{{ t('students') }}</th>
                <th class="p-3 text-start">{{ t('filterStatus') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in preview.rows" :key="row.line" class="border-t">
                <td class="p-3">{{ row.line }}</td>
                <td class="p-3">
                  {{ row.data.name_ar }}<span class="block" dir="ltr">{{ row.data.mobile }}</span>
                </td>
                <td
                  class="p-3"
                  :class="row.errors.length ? 'text-destructive' : 'text-emerald-ink'"
                >
                  {{ row.errors.join(' ') || t('stValid') }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <Button :disabled="busy || !preview.valid" @click="submit(true)">{{
          t('stConfirmImport')
        }}</Button>
      </div>
    </div>
    <template #footer
      ><Button variant="outline" @click="open = false">{{ t('mgDone') }}</Button></template
    >
  </PreviewOverlay>
</template>
