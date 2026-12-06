<script setup lang="ts">
import DateField from '@/components/DateField.vue';
import { nextTick, ref, useId } from 'vue';
import { Head, router, Link } from '@inertiajs/vue3';
import TaskShell from '@/components/management/TaskShell.vue';
import StudentTargetPicker from '@/components/management/StudentTargetPicker.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import RouteFormModal from '@/components/management/RouteFormModal.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { TaskData, TaskPerson } from '@/types/tasks';
import type { ManagementContext } from '@/types/management';
const props = defineProps<{
  task: (TaskData & { group_ids: number[]; students: TaskPerson[] }) | null;
  groups: TaskPerson[];
  base: string;
  management: ManagementContext;
}>();
const { t } = usePreferences();
const formId = useId();
function local(value: string | null) {
  if (!value) return '';
  const d = new Date(value);
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}
const form = ref({
  title_ar: props.task?.title.ar ?? '',
  title_en: props.task?.title.en ?? '',
  description_ar: props.task?.description.ar ?? '',
  description_en: props.task?.description.en ?? '',
  instructions_ar: props.task?.instructions.ar ?? '',
  instructions_en: props.task?.instructions.en ?? '',
  priority: props.task?.priority ?? 'normal',
  due_at: local(props.task?.due_at ?? null),
  group_ids: [...(props.task?.group_ids ?? [])],
});
const students = ref<TaskPerson[]>(JSON.parse(JSON.stringify(props.task?.students ?? []))),
  busy = ref(false),
  error = ref(''),
  summary = ref<HTMLElement | null>(null);
async function save() {
  busy.value = true;
  error.value = '';
  try {
    const result = await examPost(props.task ? `${props.task.url}/update` : `${props.base}/tasks`, {
      ...form.value,
      student_ids: students.value.map((s) => s.id),
      edit_revision: props.task?.revision,
      due_at: form.value.due_at ? new Date(form.value.due_at).toISOString() : null,
    });
    router.visit(result.url);
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('tkSaveError');
    await nextTick();
    summary.value?.focus();
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <Head :title="t(task ? 'tkEdit' : 'tkCreate')" /><TaskShell
    staff
    :management="management"
    :title="t('tkTitle')"
    ><PageHeader :title="t('tkTitle')" :description="t('tkAssignmentCopy')" />
    <RouteFormModal
      :title="t(task ? 'tkEdit' : 'tkCreate')"
      :description="t('tkAssignmentCopy')"
      :return-to="task?.url ?? `${base}/tasks`"
      :busy="busy"
    >
      <p
        v-if="error"
        ref="summary"
        role="alert"
        tabindex="-1"
        class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <p v-if="task && task.status !== 'draft'" class="panel p-5">
        {{ t('tkLocked') }} <Link :href="task.url" class="text-primary-ink">{{ t('tkView') }}</Link>
      </p>
      <form v-else :id="formId" class="space-y-5" @submit.prevent="save">
        <section class="panel grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
          <FormField
            v-model="form.title_ar"
            :label="t('tkTitleAr')"
            input-dir="rtl"
            required
            :maxlength="160"
          /><FormField
            v-model="form.title_en"
            :label="t('tkTitleEn')"
            input-dir="ltr"
            required
            :maxlength="160"
          /><label class="space-y-2 text-sm"
            ><span>{{ t('tkDescriptionAr') }}</span
            ><textarea
              v-model="form.description_ar"
              required
              maxlength="5000"
              dir="rtl"
              class="field-input min-h-32"
            /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('tkDescriptionEn') }}</span
            ><textarea
              v-model="form.description_en"
              required
              maxlength="5000"
              dir="ltr"
              class="field-input min-h-32"
            /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('tkInstructionsAr') }}</span
            ><textarea
              v-model="form.instructions_ar"
              maxlength="5000"
              dir="rtl"
              class="field-input min-h-24"
            /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('tkInstructionsEn') }}</span
            ><textarea
              v-model="form.instructions_en"
              maxlength="5000"
              dir="ltr"
              class="field-input min-h-24"
            /></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('tkPriority') }}</span
            ><select v-model="form.priority" class="field-input" :aria-label="t('tkPriority')">
              <option value="low">{{ t('tkLow') }}</option>
              <option value="normal">{{ t('tkNormal') }}</option>
              <option value="high">{{ t('tkHigh') }}</option>
            </select></label
          ><label class="space-y-2 text-sm"
            ><span>{{ t('tkDue') }}</span
            ><DateField v-model="form.due_at" type="datetime-local" class="field-input"
          /></label>
          <p class="text-xs text-muted-foreground sm:col-span-2">{{ t('axTimezone') }}</p>
        </section>
        <StudentTargetPicker
          v-model:group-ids="form.group_ids"
          v-model:students="students"
          :groups="groups"
          :base="base"
        />
      </form>
      <template #actions
        ><Button
          v-if="!task || task.status === 'draft'"
          type="submit"
          :form="formId"
          :disabled="busy"
          >{{ t(busy ? 'loading' : 'tkSave') }}</Button
        ></template
      >
    </RouteFormModal></TaskShell
  >
</template>
