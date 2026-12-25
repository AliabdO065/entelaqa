<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import ActionButton from '@/components/ActionButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import DateField from '@/components/DateField.vue';
import EmptyState from '@/components/EmptyState.vue';
import { usePreferences } from '@/composables/usePreferences';
import { calendarDate } from '@/lib/datePresentation';
import type { TranslationKey } from '@/i18n/dictionary';
import type { StudyItem } from '@/types/study';
const props = defineProps<{ base: string; items: StudyItem[]; today: string }>();
const { t, locale } = usePreferences();
const form = useForm<{
  id: number | null;
  kind: StudyItem['kind'];
  title: string;
  subject: string;
  due_on: string;
}>({ id: null, kind: 'goal', title: '', subject: '', due_on: '' });
const open = computed(() => props.items.filter((item) => !item.done));
const done = computed(() => props.items.filter((item) => item.done).slice(0, 50));
const removing = ref<StudyItem | null>(null);
const confirmOpen = computed({
  get: () => removing.value !== null,
  set: (value) => {
    if (!value) removing.value = null;
  },
});
function save() {
  form
    .transform((data) => ({ ...data, id: data.id ?? undefined, due_on: data.due_on || null }))
    .post(`${props.base}/item-save`, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => form.reset(),
    });
}
function edit(item: StudyItem) {
  form.clearErrors();
  Object.assign(form, {
    id: item.id,
    kind: item.kind,
    title: item.title,
    subject: item.subject ?? '',
    due_on: item.due_on ?? '',
  });
}
function act(operation: string, item: StudyItem) {
  router.post(
    `${props.base}/${operation}`,
    { id: item.id },
    { preserveScroll: true, preserveState: true, onFinish: () => (removing.value = null) },
  );
}
</script>
<template>
  <div class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_1fr]">
    <form class="panel h-fit space-y-4 p-5" @submit.prevent="save">
      <h2 class="font-semibold">{{ form.id ? t('sdEdit') : t('sdAdd') }}</h2>
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdKind') }}</span
        ><select v-model="form.kind" class="field-input">
          <option v-for="kind in ['goal', 'task', 'exam'] as const" :key="kind" :value="kind">
            {{ t(('sdKind_' + kind) as TranslationKey) }}
          </option>
        </select></label
      >
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdItemTitle') }}</span
        ><input v-model="form.title" class="field-input" maxlength="190" required /><span
          v-if="form.errors.title"
          class="block text-xs text-destructive"
          >{{ form.errors.title }}</span
        ></label
      >
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdSubject') }}</span
        ><input v-model="form.subject" class="field-input" maxlength="80"
      /></label>
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdDueOn') }}</span
        ><DateField v-model="form.due_on" /><span
          v-if="form.errors.due_on"
          class="block text-xs text-destructive"
          >{{ form.errors.due_on }}</span
        ></label
      >
      <div class="flex gap-2">
        <Button type="submit" class="flex-1" :disabled="form.processing"
          ><Plus v-if="!form.id" class="size-4" />{{ form.id ? t('sdSave') : t('sdAdd') }}</Button
        ><Button v-if="form.id" type="button" variant="outline" @click="form.reset()">{{
          t('sdCancel')
        }}</Button>
      </div>
    </form>
    <div class="space-y-6">
      <EmptyState v-if="!items.length" :title="t('sdPlanner')" :description="t('sdPlannerEmpty')" />
      <section
        v-for="list in [
          { key: 'sdOpenItems', rows: open },
          { key: 'sdDoneItems', rows: done },
        ] as const"
        v-show="list.rows.length"
        :key="list.key"
        class="panel p-5"
      >
        <h2 class="mb-3 font-semibold">{{ t(list.key) }}</h2>
        <ul class="space-y-2">
          <li
            v-for="item in list.rows"
            :key="item.id"
            class="flex min-h-11 items-center gap-3 rounded-xl border px-3 py-2"
          >
            <input
              type="checkbox"
              class="size-4 shrink-0 accent-primary"
              :checked="item.done"
              :aria-label="item.done ? t('sdMarkOpen') : t('sdMarkDone')"
              @change="act('item-toggle', item)"
            />
            <div class="min-w-0 flex-1">
              <p :class="['truncate', item.done && 'text-muted-foreground line-through']">
                {{ item.title }}
              </p>
              <p class="text-xs text-muted-foreground">
                {{ t(('sdKind_' + item.kind) as TranslationKey) }}
                <template v-if="item.subject"> · {{ item.subject }}</template>
                <template v-if="item.due_on"> · {{ calendarDate(item.due_on, locale) }}</template>
                <span
                  v-if="!item.done && item.due_on && item.due_on < today"
                  class="ms-1 font-medium text-destructive"
                  >{{ t('sdOverdue') }}</span
                >
              </p>
            </div>
            <ActionButton :icon="Pencil" :label="t('sdEdit')" @click="edit(item)" />
            <ActionButton
              :icon="Trash2"
              :label="t('sdDelete')"
              destructive
              @click="removing = item"
            />
          </li>
        </ul>
      </section>
    </div>
    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="t('sdDelete')"
      :description="t('sdDeleteCopy')"
      :confirm-label="t('sdDelete')"
      destructive
      @confirm="removing && act('item-delete', removing)"
    />
  </div>
</template>
