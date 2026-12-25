<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import ActionButton from '@/components/ActionButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import { usePreferences } from '@/composables/usePreferences';
import { dateFormatter } from '@/lib/datePresentation';
import type { StudyNote, StudyNoteSummary } from '@/types/study';
const props = defineProps<{ base: string; notes: StudyNoteSummary[]; note: StudyNote | null }>();
const { t, locale } = usePreferences();
const search = ref('');
const visible = computed(() => {
  const needle = search.value.trim().toLowerCase();
  return props.notes.filter(
    (row) => !needle || `${row.title} ${row.subject ?? ''}`.toLowerCase().includes(needle),
  );
});
const form = useForm<{
  id: number | null;
  revision: number | null;
  subject: string;
  title: string;
  body: string;
}>({ id: null, revision: null, subject: '', title: '', body: '' });
function load(note: StudyNote | null) {
  form.clearErrors();
  form.defaults({
    id: note?.id ?? null,
    revision: note?.revision ?? null,
    subject: note?.subject ?? '',
    title: note?.title ?? '',
    body: note?.body ?? '',
  });
  form.reset();
}
watch(() => props.note, load, { immediate: true });
function open(id: number | null) {
  router.get(`${props.base}/notes`, id ? { note: id } : {}, {
    preserveScroll: true,
    preserveState: true,
    replace: true,
  });
}
function save() {
  form
    .transform((data) => ({
      ...data,
      id: data.id ?? undefined,
      revision: data.revision ?? undefined,
    }))
    .post(`${props.base}/note-save`, { preserveScroll: true, preserveState: true });
}
const confirmOpen = ref(false);
function remove() {
  if (!form.id) return;
  router.post(
    `${props.base}/note-delete`,
    { id: form.id },
    { preserveScroll: true, onSuccess: () => open(null) },
  );
}
const updated = (value: string) =>
  dateFormatter(locale.value, { day: 'numeric', month: 'short' }).format(new Date(value));
</script>
<template>
  <div class="grid gap-6 lg:grid-cols-[minmax(0,18rem)_1fr]">
    <aside class="panel h-fit space-y-3 p-4">
      <Button class="w-full" @click="open(null)"
        ><Plus class="size-4" />{{ t('sdNewNote') }}</Button
      >
      <input
        v-model="search"
        type="search"
        class="field-input"
        :placeholder="t('sdSearch')"
        :aria-label="t('sdSearch')"
      />
      <ul v-if="visible.length" class="max-h-[60vh] space-y-1 overflow-y-auto">
        <li v-for="row in visible" :key="row.id">
          <button
            type="button"
            :class="[
              'flex min-h-11 w-full flex-col rounded-xl px-3 py-2 text-start hover:bg-muted',
              form.id === row.id && 'bg-primary-soft text-primary-ink',
            ]"
            :aria-current="form.id === row.id ? 'true' : undefined"
            @click="open(row.id)"
          >
            <span class="truncate font-medium" dir="auto">{{ row.title }}</span
            ><span class="text-xs text-muted-foreground"
              >{{ row.subject ? row.subject + ' · ' : '' }}{{ updated(row.updated_at) }}</span
            >
          </button>
        </li>
      </ul>
      <p v-else class="text-sm text-muted-foreground">{{ t('sdNoNotes') }}</p>
    </aside>
    <form class="panel space-y-4 p-5" @submit.prevent="save">
      <div class="grid gap-4 sm:grid-cols-[1fr_12rem]">
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdNoteTitle') }}</span
          ><input
            v-model="form.title"
            class="field-input"
            maxlength="190"
            dir="auto"
            required
          /><span v-if="form.errors.title" class="block text-xs text-destructive">{{
            form.errors.title
          }}</span></label
        >
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdSubject') }}</span
          ><input v-model="form.subject" class="field-input" maxlength="80" dir="auto"
        /></label>
      </div>
      <label class="block space-y-2 text-sm"
        ><span>{{ t('sdNoteBody') }}</span
        ><textarea
          v-model="form.body"
          class="field-input min-h-[45vh] leading-relaxed"
          maxlength="20000"
          dir="auto"
          required
        /><span v-if="form.errors.body" class="block text-xs text-destructive">{{
          form.errors.body
        }}</span></label
      >
      <p v-if="form.errors.revision" role="alert" class="text-sm text-destructive">
        {{ form.errors.revision }}
      </p>
      <div class="flex items-center gap-2">
        <Button type="submit" :disabled="form.processing">{{ t('sdSave') }}</Button>
        <span v-if="form.recentlySuccessful" role="status" class="text-sm text-muted-foreground"
          >✓</span
        >
        <ActionButton
          v-if="form.id"
          class="ms-auto"
          :icon="Trash2"
          :label="t('sdDelete')"
          destructive
          @click="confirmOpen = true"
        />
      </div>
      <EmptyState
        v-if="!notes.length && !form.id"
        :title="t('sdNotes')"
        :description="t('sdNoNotes')"
      />
    </form>
    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="t('sdDelete')"
      :description="t('sdDeleteCopy')"
      :confirm-label="t('sdDelete')"
      destructive
      @confirm="remove"
    />
  </div>
</template>
