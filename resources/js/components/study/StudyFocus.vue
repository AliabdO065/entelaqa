<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Pause, Play, RotateCcw, Square } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import StudyWeek from '@/components/study/StudyWeek.vue';
import { usePreferences } from '@/composables/usePreferences';
import { calendarDate } from '@/lib/datePresentation';
import type { StudyDayMinutes } from '@/types/study';
const props = defineProps<{
  base: string;
  week: StudyDayMinutes[];
  subjects: { subject: string; minutes: number }[];
  recent: { id: number; subject: string | null; minutes: number; day: string }[];
}>();
const { t, number, locale } = usePreferences();
const length = ref(25);
const subject = ref('');
const phase = ref<'idle' | 'focus' | 'paused' | 'break'>('idle');
const remaining = ref(length.value * 60);
const saved = ref(false);
const error = ref('');
let endsAt = 0;
let timer: number | undefined;
let started = 0;
let elapsedBeforePause = 0;
const clock = computed(() => {
  const seconds = Math.max(0, remaining.value);
  return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
});
const total = computed(() => (phase.value === 'break' ? 5 * 60 : length.value * 60));
const ratio = computed(() => 1 - remaining.value / total.value);
function tick() {
  remaining.value = Math.round((endsAt - Date.now()) / 1000);
  if (remaining.value > 0) return;
  stopTimer();
  if (phase.value === 'focus') {
    record(length.value);
    begin('break', 5 * 60);
  } else {
    phase.value = 'idle';
    remaining.value = length.value * 60;
  }
}
function stopTimer() {
  if (timer) window.clearInterval(timer);
  timer = undefined;
}
function begin(next: 'focus' | 'break', seconds: number) {
  phase.value = next;
  remaining.value = seconds;
  endsAt = Date.now() + seconds * 1000;
  started = Date.now();
  stopTimer();
  timer = window.setInterval(tick, 500);
}
function start() {
  saved.value = false;
  error.value = '';
  elapsedBeforePause = 0;
  begin('focus', length.value * 60);
}
function pause() {
  elapsedBeforePause += Date.now() - started;
  stopTimer();
  phase.value = 'paused';
}
function resume() {
  begin('focus', remaining.value);
}
function finish() {
  const elapsed = elapsedBeforePause + (phase.value === 'focus' ? Date.now() - started : 0);
  stopTimer();
  const minutes = Math.floor(elapsed / 60000);
  if (minutes >= 1) record(Math.min(180, minutes));
  reset();
}
function reset() {
  stopTimer();
  phase.value = 'idle';
  remaining.value = length.value * 60;
}
function record(minutes: number) {
  router.post(
    `${props.base}/session-log`,
    { client_key: crypto.randomUUID(), minutes, subject: subject.value || null },
    {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => (saved.value = true),
      onError: (errors) => (error.value = Object.values(errors)[0] ?? ''),
    },
  );
}
function choose(minutes: number) {
  length.value = minutes;
  if (phase.value === 'idle') remaining.value = minutes * 60;
}
onBeforeUnmount(stopTimer);
</script>
<template>
  <div class="grid gap-6 lg:grid-cols-2">
    <section class="panel flex flex-col items-center gap-5 p-6 text-center">
      <p class="text-sm font-medium text-muted-foreground">
        {{ phase === 'break' ? t('sdBreakTime') : t('sdFocusing') }}
      </p>
      <div
        class="relative flex size-56 items-center justify-center rounded-full"
        :style="{
          background: `conic-gradient(var(--color-primary) ${ratio * 360}deg, var(--color-muted) 0deg)`,
        }"
      >
        <div class="flex size-48 items-center justify-center rounded-full bg-card">
          <span class="font-mono text-5xl font-semibold tabular-nums" role="timer" dir="ltr">{{
            clock
          }}</span>
        </div>
      </div>
      <div v-if="phase === 'idle'" class="w-full max-w-xs space-y-3">
        <fieldset>
          <legend class="mb-2 text-sm">{{ t('sdFocusMinutes') }}</legend>
          <div class="grid grid-cols-4 gap-2">
            <Button
              v-for="minutes in [15, 25, 45, 60]"
              :key="minutes"
              type="button"
              :variant="length === minutes ? 'default' : 'outline'"
              :aria-pressed="length === minutes"
              @click="choose(minutes)"
              ><bdi>{{ number(minutes) }}</bdi></Button
            >
          </div>
        </fieldset>
        <label class="block space-y-2 text-start text-sm"
          ><span>{{ t('sdSubject') }}</span
          ><input v-model="subject" class="field-input" maxlength="80"
        /></label>
      </div>
      <div class="flex flex-wrap justify-center gap-2">
        <Button v-if="phase === 'idle'" size="lg" @click="start"
          ><Play class="size-4" />{{ t('sdStart') }}</Button
        >
        <Button v-if="phase === 'focus'" size="lg" variant="outline" @click="pause"
          ><Pause class="size-4" />{{ t('sdPause') }}</Button
        >
        <Button v-if="phase === 'paused'" size="lg" @click="resume"
          ><Play class="size-4" />{{ t('sdResume') }}</Button
        >
        <Button
          v-if="phase === 'focus' || phase === 'paused'"
          size="lg"
          variant="outline"
          @click="finish"
          ><Square class="size-4" />{{ t('sdStop') }}</Button
        >
        <Button v-if="phase === 'break'" size="lg" variant="outline" @click="reset"
          ><RotateCcw class="size-4" />{{ t('sdReset') }}</Button
        >
      </div>
      <p
        v-if="saved"
        role="status"
        class="rounded-2xl bg-emerald-500/10 px-4 py-2 text-sm text-emerald-700 dark:text-emerald-300"
      >
        {{ t('sdSaved') }}
      </p>
      <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
    </section>
    <div class="space-y-6">
      <StudyWeek :week="week" />
      <section v-if="subjects.length" class="panel p-5">
        <h2 class="mb-3 font-semibold">{{ t('sdBySubject') }}</h2>
        <ul class="space-y-2">
          <li v-for="row in subjects" :key="row.subject" class="flex justify-between gap-3 text-sm">
            <span class="truncate">{{ row.subject }}</span
            ><span class="text-muted-foreground">{{
              t('sdMinutes').replace(':count', number(row.minutes))
            }}</span>
          </li>
        </ul>
      </section>
      <section class="panel p-5">
        <h2 class="mb-3 font-semibold">{{ t('sdRecent') }}</h2>
        <ul v-if="recent.length" class="space-y-2">
          <li v-for="row in recent" :key="row.id" class="flex justify-between gap-3 text-sm">
            <span class="truncate">{{ row.subject || t('sdFocusing') }}</span
            ><span class="text-muted-foreground"
              >{{ t('sdMinutes').replace(':count', number(row.minutes)) }} ·
              {{ calendarDate(row.day, locale) }}</span
            >
          </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">{{ t('sdNoSessions') }}</p>
      </section>
    </div>
  </div>
</template>
