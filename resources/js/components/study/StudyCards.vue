<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Shuffle, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import ActionButton from '@/components/ActionButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { StudyCard } from '@/types/study';
const props = defineProps<{
  base: string;
  decks: { deck: string; total: number; due: number }[];
  deck: string | null;
  due: StudyCard[];
  cards: StudyCard[];
}>();
const { t, number } = usePreferences();
const form = useForm<{ id: number | null; deck: string; front: string; back: string }>({
  id: null,
  deck: props.deck ?? props.decks[0]?.deck ?? '',
  front: '',
  back: '',
});
function openDeck(deck: string | null) {
  router.get(`${props.base}/cards`, deck ? { deck } : {}, { preserveScroll: true, replace: true });
}
function save() {
  form
    .transform((data) => ({ ...data, id: data.id ?? undefined }))
    .post(`${props.base}/card-save`, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => form.reset('id', 'front', 'back'),
    });
}
function edit(card: StudyCard) {
  form.clearErrors();
  Object.assign(form, { id: card.id, deck: card.deck, front: card.front, back: card.back });
}
const removing = ref<StudyCard | null>(null);
const confirmOpen = computed({
  get: () => removing.value !== null,
  set: (value) => {
    if (!value) removing.value = null;
  },
});
function remove() {
  if (!removing.value) return;
  router.post(
    `${props.base}/card-delete`,
    { id: removing.value.id },
    { preserveScroll: true, preserveState: true, onFinish: () => (removing.value = null) },
  );
}
function review(card: StudyCard, known: boolean) {
  router.post(
    `${props.base}/card-review`,
    { id: card.id, known },
    { preserveScroll: true, preserveState: true },
  );
}
// Review session: a local snapshot so the queue does not jump while answers are saved.
const mode = ref<'none' | 'review' | 'quiz'>('none');
const queue = ref<StudyCard[]>([]);
const index = ref(0);
const revealed = ref(false);
const current = computed(() => queue.value[index.value] ?? null);
function startReview() {
  queue.value = [...props.due];
  index.value = 0;
  revealed.value = false;
  mode.value = 'review';
}
function answer(known: boolean) {
  if (!current.value) return;
  review(current.value, known);
  index.value++;
  revealed.value = false;
}
// Quick quiz: questions from this deck with four answer choices from the student's own cards.
const questions = ref<{ card: StudyCard; options: string[] }[]>([]);
const picked = ref<string | null>(null);
const right = ref(0);
const shuffle = <T,>(rows: T[]) =>
  rows
    .map((row) => ({ row, key: Math.random() }))
    .sort((a, b) => a.key - b.key)
    .map((entry) => entry.row);
const canQuiz = computed(() => new Set(props.cards.map((card) => card.back)).size >= 4);
function startQuiz() {
  const backs = [...new Set(props.cards.map((card) => card.back))];
  questions.value = shuffle(props.cards)
    .slice(0, 10)
    .map((card) => ({
      card,
      options: shuffle([
        card.back,
        ...shuffle(backs.filter((back) => back !== card.back)).slice(0, 3),
      ]),
    }));
  index.value = 0;
  right.value = 0;
  picked.value = null;
  mode.value = 'quiz';
}
const question = computed(() => questions.value[index.value] ?? null);
function choose(option: string) {
  if (!question.value || picked.value) return;
  picked.value = option;
  const correct = option === question.value.card.back;
  if (correct) right.value++;
  review(question.value.card, correct);
}
function next() {
  index.value++;
  picked.value = null;
}
</script>
<template>
  <div class="space-y-6">
    <nav class="flex flex-wrap gap-2" :aria-label="t('sdDeck')">
      <Button :variant="deck ? 'outline' : 'default'" size="sm" @click="openDeck(null)">{{
        t('sdAllDecks')
      }}</Button>
      <Button
        v-for="row in decks"
        :key="row.deck"
        size="sm"
        :variant="deck === row.deck ? 'default' : 'outline'"
        :aria-pressed="deck === row.deck"
        @click="openDeck(row.deck)"
        >{{ row.deck }}
        <span class="text-xs opacity-80"
          >({{ number(row.due) }}/{{ number(row.total) }})</span
        ></Button
      >
    </nav>
    <section v-if="mode === 'review'" class="panel mx-auto max-w-xl p-6 text-center">
      <template v-if="current">
        <p class="mb-2 text-xs text-muted-foreground">
          <bdi>{{ number(index + 1) }} / {{ number(queue.length) }}</bdi> · {{ current.deck }} ·
          {{ t('sdBox').replace(':count', number(current.box)) }}
        </p>
        <p class="my-6 text-2xl font-semibold whitespace-pre-line" dir="auto">
          {{ current.front }}
        </p>
        <p
          v-if="revealed"
          class="mb-6 rounded-2xl bg-muted p-4 text-lg whitespace-pre-line"
          dir="auto"
        >
          {{ current.back }}
        </p>
        <Button v-if="!revealed" size="lg" @click="revealed = true">{{ t('sdShowAnswer') }}</Button>
        <div v-else class="flex justify-center gap-3">
          <Button size="lg" variant="outline" @click="answer(false)">{{ t('sdForgot') }}</Button>
          <Button size="lg" @click="answer(true)">{{ t('sdKnew') }}</Button>
        </div>
      </template>
      <template v-else>
        <p class="my-6 text-lg font-semibold" role="status">{{ t('sdReviewDone') }}</p>
        <Button variant="outline" @click="mode = 'none'">{{ t('sdCancel') }}</Button>
      </template>
    </section>
    <section v-else-if="mode === 'quiz'" class="panel mx-auto max-w-xl p-6">
      <template v-if="question">
        <p class="mb-2 text-center text-xs text-muted-foreground">
          <bdi>{{ number(index + 1) }} / {{ number(questions.length) }}</bdi>
        </p>
        <p class="my-5 text-center text-2xl font-semibold whitespace-pre-line" dir="auto">
          {{ question.card.front }}
        </p>
        <div class="grid gap-2">
          <Button
            v-for="option in question.options"
            :key="option"
            variant="outline"
            :class="[
              'h-auto min-h-11 justify-start py-3 text-start whitespace-normal',
              picked &&
                option === question.card.back &&
                'border-success bg-success-soft text-success',
              picked === option &&
                option !== question.card.back &&
                'border-destructive text-destructive',
            ]"
            :disabled="!!picked"
            dir="auto"
            @click="choose(option)"
            >{{ option }}</Button
          >
        </div>
        <p v-if="picked" class="mt-4 text-center text-sm" role="status">
          {{
            picked === question.card.back
              ? t('sdCorrect')
              : t('sdWrong').replace(':answer', question.card.back)
          }}
        </p>
        <div v-if="picked" class="mt-4 flex justify-center">
          <Button @click="next">{{ t('sdNext') }}</Button>
        </div>
      </template>
      <div v-else class="text-center">
        <p class="my-6 text-2xl font-semibold" role="status">
          {{
            t('sdQuizScore')
              .replace(':right', number(right))
              .replace(':total', number(questions.length))
          }}
        </p>
        <div class="flex justify-center gap-3">
          <Button @click="startQuiz">{{ t('sdQuizAgain') }}</Button>
          <Button variant="outline" @click="mode = 'none'">{{ t('sdCancel') }}</Button>
        </div>
      </div>
    </section>
    <div v-else class="grid gap-6 lg:grid-cols-[minmax(0,22rem)_1fr]">
      <form class="panel h-fit space-y-4 p-5" @submit.prevent="save">
        <h2 class="font-semibold">{{ form.id ? t('sdEdit') : t('sdAddCard') }}</h2>
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdDeck') }}</span
          ><input
            v-model="form.deck"
            class="field-input"
            maxlength="80"
            list="study-decks"
            required
          /><datalist id="study-decks">
            <option v-for="row in decks" :key="row.deck" :value="row.deck" /></datalist
          ><span v-if="form.errors.deck" class="block text-xs text-destructive">{{
            form.errors.deck
          }}</span></label
        >
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdFront') }}</span
          ><textarea
            v-model="form.front"
            class="field-input min-h-20"
            maxlength="500"
            dir="auto"
            required
          /><span v-if="form.errors.front" class="block text-xs text-destructive">{{
            form.errors.front
          }}</span></label
        >
        <label class="block space-y-2 text-sm"
          ><span>{{ t('sdBack') }}</span
          ><textarea
            v-model="form.back"
            class="field-input min-h-20"
            maxlength="1000"
            dir="auto"
            required
          /><span v-if="form.errors.back" class="block text-xs text-destructive">{{
            form.errors.back
          }}</span></label
        >
        <div class="flex gap-2">
          <Button type="submit" class="flex-1" :disabled="form.processing"
            ><Plus v-if="!form.id" class="size-4" />{{
              form.id ? t('sdSave') : t('sdAddCard')
            }}</Button
          ><Button
            v-if="form.id"
            type="button"
            variant="outline"
            @click="form.reset('id', 'front', 'back')"
            >{{ t('sdCancel') }}</Button
          >
        </div>
      </form>
      <div class="space-y-6">
        <section class="panel flex flex-wrap items-center justify-between gap-4 p-5">
          <div>
            <h2 class="font-semibold">{{ t('sdDueCards') }}</h2>
            <p class="text-sm text-muted-foreground">
              {{ due.length ? number(due.length) : t('sdNothingDue') }}
            </p>
          </div>
          <div class="flex flex-wrap gap-2">
            <Button :disabled="!due.length" @click="startReview">{{ t('sdReviewNow') }}</Button>
            <Button
              v-if="deck"
              variant="outline"
              :disabled="!canQuiz"
              :title="canQuiz ? '' : t('sdQuizNeed')"
              @click="startQuiz"
              ><Shuffle class="size-4" />{{ t('sdQuiz') }}</Button
            >
          </div>
          <p v-if="deck && !canQuiz" class="w-full text-xs text-muted-foreground">
            {{ t('sdQuizNeed') }}
          </p>
        </section>
        <EmptyState v-if="!decks.length" :title="t('sdCards')" :description="t('sdNoCards')" />
        <section v-if="deck && cards.length" class="panel p-5">
          <h2 class="mb-3 font-semibold">{{ t('sdManageCards') }}</h2>
          <ul class="space-y-2">
            <li
              v-for="card in cards"
              :key="card.id"
              class="flex min-h-11 items-center gap-3 rounded-xl border px-3 py-2"
            >
              <div class="min-w-0 flex-1" dir="auto">
                <p class="truncate font-medium">{{ card.front }}</p>
                <p class="truncate text-sm text-muted-foreground">{{ card.back }}</p>
              </div>
              <span class="text-xs text-muted-foreground">{{
                t('sdBox').replace(':count', number(card.box))
              }}</span>
              <ActionButton :icon="Pencil" :label="t('sdEdit')" @click="edit(card)" />
              <ActionButton
                :icon="Trash2"
                :label="t('sdDelete')"
                destructive
                @click="removing = card"
              />
            </li>
          </ul>
        </section>
      </div>
    </div>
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
