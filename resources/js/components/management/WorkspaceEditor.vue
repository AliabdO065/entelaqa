<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import WorkspaceForm from './WorkspaceForm.vue';
import WorkspaceDelegateEditor from './WorkspaceDelegateEditor.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { ManagedWorkspace, NewCredentials } from '@/types/management';
defineProps<{ workspace?: ManagedWorkspace | null }>();
const open = defineModel<boolean>('open', { default: false });
const { t } = usePreferences();
const credentials = ref<NewCredentials | null>(null),
  copied = ref(false),
  changed = ref(false);
function saved(value: NewCredentials | null) {
  changed.value = true;
  credentials.value = value;
  if (!value) open.value = false;
}
watch(open, (value) => {
  if (!value) {
    credentials.value = null;
    copied.value = false;
    if (changed.value) {
      changed.value = false;
      router.reload();
    }
  }
});
const removeListener = router.on('start', () => {
  credentials.value = null;
  changed.value = false;
  open.value = false;
});
onBeforeUnmount(() => {
  credentials.value = null;
  removeListener();
});
async function copy() {
  if (!credentials.value) return;
  try {
    await navigator.clipboard.writeText(credentials.value.password);
    copied.value = true;
  } catch {
    copied.value = false;
  }
}
</script>
<template>
  <PreviewOverlay
    v-model:open="open"
    :title="t(workspace ? 'mgEdit' : 'mgCreate')"
    :description="t('mgFormCopy')"
    wide
  >
    <template v-if="credentials"
      ><h2 class="text-lg font-semibold">{{ t('mgCreated') }}</h2>
      <p class="my-4 text-sm leading-relaxed text-muted-foreground">{{ t('mgCredentials') }}</p>
      <dl class="space-y-4 rounded-xl border bg-background p-4">
        <div v-if="credentials.mobile">
          <dt class="text-xs text-muted-foreground">{{ t('wsPhone') }}</dt>
          <dd dir="ltr">{{ credentials.mobile }}</dd>
        </div>
        <div>
          <dt class="text-xs text-muted-foreground">{{ t('authUsername') }}</dt>
          <dd dir="ltr" class="break-all">{{ credentials.username }}</dd>
        </div>
        <div>
          <dt class="text-xs text-muted-foreground">{{ t('mgPassword') }}</dt>
          <dd class="break-all font-mono" dir="ltr">{{ credentials.password }}</dd>
        </div>
        <div>
          <dt class="text-xs text-muted-foreground">{{ t('mgLogin') }}</dt>
          <dd class="break-all" dir="ltr">{{ credentials.login_url }}</dd>
        </div>
      </dl>
      <Button class="mt-4" @click="copy">{{
        t(copied ? 'mgCopied' : 'mgCopyPassword')
      }}</Button></template
    >
    <p v-else-if="workspace?.archived" class="text-sm">{{ t('mgArchivedCopy') }}</p>
    <WorkspaceForm
      v-else-if="open"
      :key="workspace?.id ?? 'new'"
      admin
      :workspace="workspace"
      base="/admin"
      @saved="saved"
    />
    <WorkspaceDelegateEditor
      v-if="open && workspace && !workspace.archived && !credentials"
      :tenant-id="workspace.id"
    />
  </PreviewOverlay>
</template>
