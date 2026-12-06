<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';
import type QrScanner from 'qr-scanner';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
const emit = defineEmits<{ scan: [payload: string] }>();
const { t } = usePreferences();
const video = ref<HTMLVideoElement | null>(null),
  running = ref(false),
  starting = ref(false),
  error = ref('');
let scanner: QrScanner | null = null,
  stream: MediaStream | null = null,
  version = 0;
function stop() {
  version++;
  scanner?.destroy();
  scanner = null;
  stream?.getTracks().forEach((track) => track.stop());
  stream = null;
  if (video.value) video.value.srcObject = null;
  running.value = false;
  starting.value = false;
}
async function start() {
  if (starting.value) return;
  error.value = '';
  if (!window.isSecureContext) {
    error.value = t('atHttps');
    return;
  }
  if (!navigator.mediaDevices?.getUserMedia) {
    error.value = t('atUnsupported');
    return;
  }
  starting.value = true;
  const current = ++version;
  try {
    const { default: Scanner } = await import('qr-scanner');
    if (current !== version) return;
    running.value = true;
    await nextTick();
    if (!video.value || current !== version) return;
    const camera = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' } },
      audio: false,
    });
    if (current !== version) {
      camera.getTracks().forEach((track) => track.stop());
      return;
    }
    stream = camera;
    video.value.srcObject = camera;
    scanner = new Scanner(
      video.value,
      (result) => {
        const data = result.data;
        stop();
        emit('scan', data);
      },
      {
        preferredCamera: 'environment',
        maxScansPerSecond: 5,
        returnDetailedScanResult: true,
        onDecodeError: () => {},
      },
    );
    await scanner.start();
  } catch (exception) {
    if (current !== version) return;
    stop();
    const name = exception instanceof Error ? exception.name : '';
    error.value = t(
      name === 'NotAllowedError' || name === 'PermissionDeniedError' ? 'atDenied' : 'atUnsupported',
    );
  } finally {
    if (current === version) starting.value = false;
  }
}
window.addEventListener('pagehide', stop);
onBeforeUnmount(() => {
  stop();
  window.removeEventListener('pagehide', stop);
});
</script>
<template>
  <div class="space-y-3">
    <Button v-if="!running" :disabled="starting" variant="outline" @click="start">{{
      t(starting ? 'loading' : 'atCamera')
    }}</Button
    ><Button v-else variant="outline" @click="stop">{{ t('atStopCamera') }}</Button
    ><video
      v-show="running"
      ref="video"
      class="aspect-video w-full max-w-xl rounded-2xl bg-navy object-cover"
      muted
      playsinline
      :aria-label="t('atCamera')"
    />
    <p v-if="error" role="alert" class="rounded-xl border bg-muted p-3 text-sm">{{ error }}</p>
  </div>
</template>
