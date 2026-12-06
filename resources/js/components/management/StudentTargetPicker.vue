<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { TaskPerson } from '@/types/tasks';
import type { ServerPage } from '@/types/management';
const props = defineProps<{ groups: TaskPerson[]; base: string }>();
const ids = defineModel<number[]>('groupIds', { required: true }),
  selected = defineModel<TaskPerson[]>('students', { required: true });
const { t, locale } = usePreferences();
const search = ref(''),
  loading = ref(false),
  error = ref(false),
  page = ref<ServerPage<TaskPerson> | null>(null);
let version = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(
    () => void find(`${props.base}/exams/candidates?search=${encodeURIComponent(search.value)}`),
    320,
  );
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  controller?.abort();
  version++;
  page.value = null;
});
async function find(url: string) {
  clearTimeout(timer);
  controller?.abort();
  controller = new AbortController();
  const current = ++version;
  loading.value = true;
  error.value = false;
  try {
    const r = await fetch(url, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal: controller.signal,
    });
    if (!r.ok) throw new Error();
    const data = await r.json();
    if (current === version) page.value = data.students;
  } catch {
    if (current === version) error.value = true;
  } finally {
    if (current === version) loading.value = false;
  }
}
</script>
<template>
  <section class="panel space-y-5 p-5 sm:p-7">
    <h2 class="text-lg font-semibold">{{ t('axAssignment') }}</h2>
    <p class="text-sm leading-relaxed text-muted-foreground">{{ t('tkAssignmentCopy') }}</p>
    <fieldset class="grid gap-3 sm:grid-cols-2">
      <legend class="mb-3 text-sm font-medium">{{ t('axGroups') }}</legend>
      <label v-for="group in groups" :key="group.id" class="flex items-start gap-3 text-sm"
        ><input v-model="ids" type="checkbox" :value="group.id" class="mt-1 size-4 shrink-0" />{{
          group.name[locale]
        }}</label
      >
    </fieldset>
    <div class="flex flex-wrap items-end gap-3">
      <label class="min-w-0 flex-1 space-y-2 text-sm"
        ><span>{{ t('axFind') }}</span
        ><input
          v-model="search"
          maxlength="100"
          class="field-input"
          @keydown.enter.prevent="
            find(`${base}/exams/candidates?search=${encodeURIComponent(search)}`)
          "
      /></label>
    </div>
    <LoadingSkeleton v-if="loading" />
    <p v-else-if="error" role="alert" class="text-sm text-destructive">{{ t('tkSaveError') }}</p>
    <div v-else-if="page" class="max-h-64 space-y-3 overflow-y-auto rounded-xl border p-4">
      <p v-if="!page.data.length" class="text-sm text-muted-foreground">{{ t('stEmpty') }}</p>
      <label v-for="person in page.data" :key="person.id" class="flex items-start gap-3 text-sm"
        ><input
          type="checkbox"
          :checked="selected.some((s) => s.id === person.id)"
          class="mt-1 size-4"
          @change="
            selected.some((s) => s.id === person.id)
              ? (selected = selected.filter((s) => s.id !== person.id))
              : selected.push(person)
          "
        />{{ person.name[locale] }}</label
      >
      <div class="flex flex-wrap gap-2">
        <Button v-if="page.prev_page_url" variant="outline" @click="find(page.prev_page_url)">{{
          t('previous')
        }}</Button
        ><Button v-if="page.next_page_url" variant="outline" @click="find(page.next_page_url)">{{
          t('next')
        }}</Button>
      </div>
    </div>
    <p class="text-xs text-muted-foreground">{{ t('axSelected') }}: {{ selected.length }}</p>
    <div class="flex flex-wrap gap-2">
      <button
        v-for="person in selected"
        :key="person.id"
        type="button"
        class="min-h-11 rounded-lg bg-primary-soft px-3 py-2 text-xs text-primary-ink"
        @click="selected = selected.filter((s) => s.id !== person.id)"
      >
        {{ person.name[locale] }} · {{ t('axRemove') }}
      </button>
    </div>
  </section>
</template>
