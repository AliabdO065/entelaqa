<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue';
import PreviewOverlay from './PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import FormStatePanel from '@/components/marketing/FormStatePanel.vue';
import { Button } from '@/components/ui/button';
import { demoGroups, demoTeachers } from '@/data/workspace';
import { isPreviewPhone } from '@/lib/publicForms';
import { usePreferences } from '@/composables/usePreferences';
import type { StudentRecord } from '@/types/workspace';
const props = withDefaults(defineProps<{ student?: StudentRecord | null; admin?: boolean }>(), {
  student: null,
  admin: false,
});
const open = defineModel<boolean>('open', { default: false });
const { t, locale } = usePreferences();
const form = reactive({ en: '', ar: '', mobile: '', teacherId: 't1', groupId: 'g1' });
const error = ref('');
const reviewed = ref(false);
const groups = computed(() => demoGroups.filter((g) => g.teacherId === form.teacherId));
watch(
  () => form.teacherId,
  () => {
    form.groupId = groups.value[0]?.id ?? '';
  },
  { flush: 'sync' },
);
watch(open, (value) => {
  if (value) {
    Object.assign(form, {
      en: props.student?.name.en ?? '',
      ar: props.student?.name.ar ?? '',
      mobile: props.student ? `+2010000001${props.student.id}` : '',
      teacherId: props.student?.teacherId ?? 't1',
      groupId: props.student?.groupId ?? 'g1',
    });
    error.value = '';
    reviewed.value = false;
  } else {
    Object.assign(form, { en: '', ar: '', mobile: '' });
  }
});
async function review() {
  error.value =
    !form.en.trim() || !form.ar.trim() || !form.groupId
      ? 'wsRequired'
      : !isPreviewPhone(form.mobile)
        ? 'wsInvalidPhone'
        : '';
  if (error.value) {
    await nextTick();
    document.getElementById('student-error')?.focus();
    return;
  }
  reviewed.value = true;
  await nextTick();
  document.getElementById('student-review-result')?.focus();
}
</script>
<template>
  <PreviewOverlay v-model:open="open" :title="t(student ? 'wsEditStudent' : 'wsAddStudent')"
    ><FormStatePanel
      v-if="reviewed"
      id="student-review-result"
      kind="success"
      :title="t('wsPreviewChanges')"
      :description="t('wsNothingSaved')"
      ><dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-3">
          <dt>{{ t('name') }}</dt>
          <dd>{{ locale === 'ar' ? form.ar : form.en }}</dd>
        </div>
        <div class="flex justify-between gap-3">
          <dt>{{ t('group') }}</dt>
          <dd>{{ groups.find((g) => g.id === form.groupId)?.name[locale] }}</dd>
        </div>
      </dl></FormStatePanel
    >
    <form v-else class="space-y-5" novalidate @submit.prevent="review">
      <p class="text-xs text-muted-foreground">{{ t('wsNameHint') }}</p>
      <p
        v-if="error"
        id="student-error"
        tabindex="-1"
        role="alert"
        class="rounded-xl bg-danger-soft p-3 text-sm text-destructive"
      >
        {{ t(error as 'wsRequired') }}
      </p>
      <FormField
        v-model="form.en"
        input-dir="ltr"
        :label="t('wsEnglishName')"
        required
        :maxlength="120"
      /><FormField
        v-model="form.ar"
        input-dir="rtl"
        :label="t('wsArabicName')"
        required
        :maxlength="120"
      /><FormField
        v-model="form.mobile"
        type="tel"
        :label="t('wsPhone')"
        :hint="t('publicPhoneHint')"
        required
        :maxlength="32"
      /><label v-if="admin" class="block space-y-2 text-sm font-medium"
        ><span>{{ t('wsWorkspace') }}</span
        ><select v-model="form.teacherId" class="field-input">
          <option
            v-for="teacher in demoTeachers.filter((te) => te.status === 'active')"
            :key="teacher.id"
            :value="teacher.id"
          >
            {{ teacher.workspace[locale] }}
          </option>
        </select></label
      ><label class="block space-y-2 text-sm font-medium"
        ><span>{{ t('group') }}</span
        ><select v-model="form.groupId" class="field-input">
          <option v-for="group in groups" :key="group.id" :value="group.id">
            {{ group.name[locale] }}
          </option>
        </select></label
      ><Button type="submit" class="w-full">{{ t('wsReviewDemo') }}</Button>
    </form>
    <template #footer
      ><Button variant="outline" class="w-full" @click="open = false">{{
        t('wsClose')
      }}</Button></template
    ></PreviewOverlay
  >
</template>
