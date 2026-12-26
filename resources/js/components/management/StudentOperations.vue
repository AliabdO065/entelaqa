<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import StudentCredentials from './StudentCredentials.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { StudentOptions, StudentCredentials as Credentials } from '@/types/students';
const props = defineProps<{
  base: string;
  ids: number[];
  action: 'archive' | 'restore' | 'groups' | 'reset' | 'delete';
  options: StudentOptions;
  /** Where to go after a permanent delete removes the current page's student. */
  afterDelete?: string;
}>();
const open = defineModel<boolean>('open', { default: false });
const { t, locale } = usePreferences();
const password = ref(''),
  groups = ref<number[]>([]),
  busy = ref(false),
  understood = ref(false),
  error = ref(''),
  changed = ref(false),
  credentials = ref<Credentials[]>([]);
let version = 0;
watch(open, (value) => {
  version++;
  password.value = '';
  error.value = '';
  credentials.value = [];
  groups.value = [];
  understood.value = false;
  if (!value && changed.value) {
    changed.value = false;
    router.reload();
  }
});
const remove = router.on('start', () => {
  changed.value = false;
  open.value = false;
  password.value = '';
  credentials.value = [];
  version++;
});
onBeforeUnmount(() => {
  version++;
  password.value = '';
  credentials.value = [];
  remove();
  window.removeEventListener('pagehide', discardOnPageHide);
});
function discardOnPageHide() {
  version++;
  password.value = '';
  credentials.value = [];
  changed.value = false;
  open.value = false;
}
window.addEventListener('pagehide', discardOnPageHide);
async function confirm() {
  busy.value = true;
  error.value = '';
  const current = version;
  const body = new FormData();
  body.append('ids', JSON.stringify(props.ids));
  body.append('action', props.action);
  body.append('confirmed', '1');
  if (props.action === 'reset') body.append('current_password', password.value);
  if (props.action === 'groups') body.append('group_ids', JSON.stringify(groups.value));
  password.value = '';
  try {
    const result = await submitManagement(`${props.base}/bulk`, body);
    if (current !== version) {
      if (result.ok) router.reload();
      return;
    }
    if (result.ok && props.action === 'delete' && props.afterDelete) {
      changed.value = false;
      open.value = false;
      router.visit(props.afterDelete, { replace: true });
      return;
    }
    if (result.ok) {
      changed.value = true;
      credentials.value = result.payload.credentials ?? [];
      if (!credentials.value.length) open.value = false;
    } else
      error.value =
        Object.values(result.errors ?? {})
          .flat()
          .join(' ') || t('stFailure');
  } catch {
    if (current === version) error.value = t('stFailure');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <PreviewOverlay
    v-model:open="open"
    :title="
      t(
        action === 'reset'
          ? 'stReset'
          : action === 'groups'
            ? 'stBulkGroups'
            : action === 'restore'
              ? 'stRestore'
              : action === 'delete'
                ? 'stDelete'
                : 'stArchive',
      )
    "
    :description="
      t(action === 'reset' ? 'stResetCopy' : action === 'delete' ? 'stDeleteCopy' : 'stConfirmCopy')
    "
  >
    <StudentCredentials v-if="credentials.length" :credentials="credentials" />
    <form v-else class="space-y-5" @submit.prevent="confirm">
      <p class="text-sm">{{ ids.length }} {{ t('stSelected') }}</p>
      <p
        v-if="error"
        role="alert"
        class="rounded-xl border border-destructive p-3 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <fieldset :disabled="busy" class="space-y-5">
        <FormField
          v-if="action === 'reset'"
          v-model="password"
          :label="t('stCurrentPassword')"
          type="password"
          required
          autocomplete="current-password"
        />
        <fieldset v-if="action === 'groups'" class="rounded-xl border p-3">
          <legend class="text-sm">{{ t('stGroups') }}</legend>
          <label
            v-for="group in options.groups"
            :key="group.id"
            class="flex min-h-10 items-center gap-2 text-sm"
            ><input v-model="groups" type="checkbox" :value="group.id" />{{
              group.name[locale]
            }}</label
          >
        </fieldset>
        <label v-if="action === 'delete'" class="flex items-start gap-2 text-sm leading-relaxed"
          ><input v-model="understood" type="checkbox" required class="mt-1" />{{
            t('stDeleteConfirm')
          }}</label
        >
        <Button
          type="submit"
          :disabled="action === 'delete' && !understood"
          :variant="action === 'archive' || action === 'delete' ? 'destructive' : 'default'"
          >{{ t(busy ? 'loading' : 'stConfirm') }}</Button
        >
      </fieldset>
    </form>
  </PreviewOverlay>
</template>
