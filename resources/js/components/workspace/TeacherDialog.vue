<script setup lang="ts">
import { nextTick, reactive, ref, watch } from 'vue';
import PreviewOverlay from './PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import { Button } from '@/components/ui/button';
import { isPreviewPhone } from '@/lib/publicForms';
import { usePreferences } from '@/composables/usePreferences';
import WorkspaceEditor from '@/components/management/WorkspaceEditor.vue';
import type { ManagedWorkspace } from '@/types/management';
defineProps<{ live?: boolean; workspace?: ManagedWorkspace | null }>();
const open = defineModel<boolean>('open', { default: false });
const { t } = usePreferences();
const form = reactive({
  ownerEn: '',
  ownerAr: '',
  workspaceEn: '',
  workspaceAr: '',
  mobile: '',
  slug: '',
});
const error = ref('');
const reviewed = ref(false);
watch(open, () => {
  for (const key of Object.keys(form) as (keyof typeof form)[]) form[key] = '';
  error.value = '';
  reviewed.value = false;
});
async function review() {
  error.value = [form.ownerAr, form.workspaceAr, form.mobile, form.slug].some((v) => !v.trim())
    ? 'wsRequired'
    : !isPreviewPhone(form.mobile)
      ? 'wsInvalidPhone'
      : !(
            /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(form.slug) &&
            form.slug.length >= 3 &&
            form.slug.length <= 64
          )
        ? 'wsInvalidSlug'
        : '';
  if (!error.value) reviewed.value = true;
  await nextTick();
  document.getElementById(error.value ? 'teacher-error' : 'teacher-result')?.focus();
}
</script>
<template>
  <WorkspaceEditor v-if="live" v-model:open="open" :workspace="workspace" />
  <PreviewOverlay v-else v-model:open="open" :title="t('wsAddTeacher')"
    ><FormStatePanel
      v-if="reviewed"
      id="teacher-result"
      kind="success"
      :title="t('wsPreviewChanges')"
      :description="t('wsNothingSaved')"
    />
    <form v-else class="space-y-5" novalidate @submit.prevent="review">
      <p class="text-xs text-muted-foreground">{{ t('wsNameHint') }}</p>
      <p
        v-if="error"
        id="teacher-error"
        tabindex="-1"
        role="alert"
        class="rounded-xl bg-danger-soft p-3 text-sm text-destructive"
      >
        {{ t(error as 'wsRequired') }}
      </p>
      <div class="grid gap-5 sm:grid-cols-2">
        <FormField v-model="form.ownerEn" input-dir="ltr" :label="t('wsEnglishName')" /><FormField
          v-model="form.ownerAr"
          input-dir="rtl"
          :label="t('wsArabicName')"
          required
        />
      </div>
      <FormField
        v-model="form.workspaceEn"
        input-dir="ltr"
        :label="t('wsWorkspaceEnglish')"
      /><FormField
        v-model="form.workspaceAr"
        input-dir="rtl"
        :label="t('wsWorkspaceArabic')"
        required
      /><FormField v-model="form.mobile" type="tel" :label="t('wsPhone')" required /><FormField
        v-model="form.slug"
        input-dir="ltr"
        :label="t('wsSlug')"
        :hint="t('wsSlugHint')"
        required
      /><Button class="w-full" type="submit">{{ t('wsReviewDemo') }}</Button>
    </form>
    <template #footer
      ><Button variant="outline" @click="open = false">{{ t('wsClose') }}</Button></template
    ></PreviewOverlay
  >
</template>
