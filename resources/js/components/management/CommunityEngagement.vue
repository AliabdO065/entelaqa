<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import { usePreferences } from '@/composables/usePreferences';
import { examPost } from '@/lib/exams';
import type { CommunityPost } from '@/types/community';
import type { Bilingual } from '@/types';
import type { ServerPage } from '@/types/management';
const props = defineProps<{
  post: CommunityPost;
  staff: boolean;
  canManage: boolean;
  base: string;
  clock: number;
}>();
const { t, locale, number } = usePreferences();
const choice = ref(props.post.poll?.vote?.poll_option_id ?? null);
const busy = ref(false),
  error = ref(''),
  open = ref(false),
  answer = ref(''),
  confirmed = ref(false);
type Review = {
  id: number;
  name: Bilingual;
  answer_text: string;
  status: 'submitted' | 'completed' | 'needs_work';
  feedback: string | null;
  revision: number;
};
const reviews = ref<ServerPage<Review> | null>(null);
const closed = computed(
  () =>
    !props.post.closes_at ||
    new Date(props.post.closes_at).getTime() <= props.clock ||
    props.post.status !== 'published',
);
const total = computed(
  () => props.post.poll?.options.reduce((sum, o) => sum + (o.count ?? 0), 0) ?? 0,
);
const labels = {
  submitted: 'engSubmitted',
  completed: 'engCompleted',
  needs_work: 'engNeedsWork',
} as const;
let request: AbortController | null = null;
watch(
  () => props.post.poll?.vote?.poll_option_id,
  (v) => (choice.value = v ?? null),
);
function clear() {
  request?.abort();
  answer.value = '';
  reviews.value = null;
  confirmed.value = false;
  error.value = '';
  open.value = false;
}
watch(open, (v) => {
  if (!v) clear();
});
const removeRouter = router.on('start', clear);
onMounted(() => window.addEventListener('pagehide', clear));
onBeforeUnmount(() => {
  clear();
  removeRouter();
  window.removeEventListener('pagehide', clear);
});
async function save(operation: string, data: unknown) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    await examPost(`${props.base}/community/${props.post.id}/${operation}`, data);
    clear();
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('communityFailure');
  } finally {
    busy.value = false;
  }
}
async function load(page = 1) {
  open.value = true;
  busy.value = true;
  error.value = '';
  request?.abort();
  request = new AbortController();
  const current = request;
  try {
    const response = await fetch(
      `${props.base}/community/${props.post.id}/${props.staff ? `submissions?page=${page}` : 'answer'}`,
      { headers: { Accept: 'application/json' }, cache: 'no-store', signal: current.signal },
    );
    if (!response.ok) throw new Error();
    const data = await response.json();
    if (current.signal.aborted) return;
    if (props.staff) reviews.value = data.submissions;
    else answer.value = data.answer_text;
  } catch {
    if (!current.signal.aborted) error.value = t('communityFailure');
  } finally {
    if (!current.signal.aborted) busy.value = false;
  }
}
</script>
<template>
  <section class="space-y-3 rounded-xl border bg-background/50 p-4">
    <p class="text-xs text-muted-foreground">
      {{ t('engDeadline') }} ·
      <time :datetime="post.closes_at ?? undefined">{{
        post.closes_at
          ? dateFormatter(locale === 'ar' ? 'ar-EG' : 'en-GB', {
              dateStyle: 'medium',
              timeStyle: 'short',
            }).format(new Date(post.closes_at))
          : ''
      }}</time>
    </p>
    <template v-if="post.poll">
      <fieldset class="space-y-2" :disabled="staff || closed || busy">
        <legend class="mb-2 text-sm font-medium">{{ t('engChoose') }}</legend>
        <label
          v-for="option in post.poll.options"
          :key="option.id"
          class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary-soft/40"
        >
          <input
            v-if="!staff"
            v-model="choice"
            type="radio"
            :name="`poll-${post.id}`"
            :value="option.id"
            class="size-4 accent-primary"
          />
          <span class="min-w-0 flex-1 break-words">{{ option.label[locale] }}</span>
          <span v-if="post.poll.results_visible" class="numeric-value shrink-0">{{
            number(total ? (option.count ?? 0) / total : 0, {
              style: 'percent',
              maximumFractionDigits: 0,
            })
          }}</span>
        </label>
      </fieldset>
      <p class="text-xs text-muted-foreground">
        {{ t(post.poll.results_visible ? 'engResults' : 'engHidden') }}
      </p>
      <Button
        v-if="!staff && !closed"
        size="sm"
        :disabled="busy || choice === null || choice === post.poll.vote?.poll_option_id"
        @click="
          save('vote', { poll_option_id: choice, expected_revision: post.poll.vote?.revision ?? 0 })
        "
        >{{ t(post.poll.vote ? 'engChangeVote' : 'engVote') }}</Button
      >
    </template>
    <template v-if="post.challenge">
      <p class="text-sm text-muted-foreground">{{ t('engChallengeCopy') }}</p>
      <template v-if="!staff">
        <p
          v-if="post.challenge.submission"
          role="status"
          class="text-sm font-semibold text-primary-ink"
        >
          {{ t(labels[post.challenge.submission.status]) }}
        </p>
        <p
          v-if="post.challenge.submission?.feedback"
          class="whitespace-pre-wrap rounded-xl bg-primary-soft/40 p-3 text-sm break-words"
        >
          {{ post.challenge.submission.feedback }}
        </p>
        <Button v-if="post.challenge.submission" size="sm" variant="outline" @click="load()">{{
          t('engViewAnswer')
        }}</Button>
        <Button v-else-if="!closed" size="sm" @click="open = true">{{
          t('engParticipate')
        }}</Button>
      </template>
      <Button v-else variant="outline" size="sm" @click="load()"
        >{{ t('engReview') }} · {{ number(post.challenge.submission_count ?? 0) }}</Button
      >
    </template>
    <p v-if="closed" class="text-xs text-muted-foreground">{{ t('communityEnded') }}</p>
    <p v-if="error && !open" role="alert" class="text-sm text-destructive">{{ error }}</p>
  </section>
  <PreviewOverlay
    v-model:open="open"
    :title="post.title[locale]"
    :description="t(staff ? 'engPrivateReviews' : 'engFinalCopy')"
    wide
  >
    <p v-if="error" role="alert" class="mb-4 text-sm text-destructive">{{ error }}</p>
    <p v-if="busy" role="status" class="animate-pulse p-4">{{ t('engLoading') }}</p>
    <template v-if="staff && reviews">
      <div class="space-y-5">
        <p v-if="!reviews.data.length" class="py-8 text-center text-muted-foreground">
          {{ t('engNoAnswers') }}
        </p>
        <form
          v-for="row in reviews.data"
          :key="row.id"
          class="space-y-3 rounded-xl border p-4"
          @submit.prevent="
            save(`submissions/${row.id}/review`, {
              status: row.status,
              feedback: row.feedback,
              expected_revision: row.revision,
            })
          "
        >
          <h3 class="font-semibold">{{ row.name[locale] }}</h3>
          <p class="whitespace-pre-wrap text-sm leading-relaxed break-words">
            {{ row.answer_text }}
          </p>
          <label class="block space-y-1 text-sm"
            ><span>{{ t('engReviewStatus') }}</span
            ><select v-model="row.status" class="field-input" :disabled="!canManage || busy">
              <option disabled value="submitted">{{ t('engSubmitted') }}</option>
              <option value="completed">{{ t('engCompleted') }}</option>
              <option value="needs_work">{{ t('engNeedsWork') }}</option>
            </select></label
          >
          <label class="block space-y-1 text-sm"
            ><span>{{ t('engFeedback') }}</span
            ><textarea
              v-model="row.feedback"
              maxlength="1000"
              class="field-input min-h-24"
              :disabled="!canManage || busy"
            />
          </label>
          <Button
            v-if="canManage"
            type="submit"
            size="sm"
            :disabled="busy || row.status === 'submitted'"
            >{{ t('engSaveReview') }}</Button
          >
        </form>
        <div class="flex justify-between gap-3">
          <Button
            variant="outline"
            :disabled="busy || reviews.current_page <= 1"
            @click="load(reviews.current_page - 1)"
            >{{ t('engPrevious') }}</Button
          ><span class="text-sm"
            >{{ number(reviews.current_page) }} / {{ number(reviews.last_page) }}</span
          ><Button
            variant="outline"
            :disabled="busy || reviews.current_page >= reviews.last_page"
            @click="load(reviews.current_page + 1)"
            >{{ t('engNext') }}</Button
          >
        </div>
      </div>
    </template>
    <p
      v-else-if="post.challenge?.submission"
      class="whitespace-pre-wrap text-sm leading-relaxed break-words"
    >
      {{ answer }}
    </p>
    <form
      v-else-if="!staff"
      :id="`challenge-${post.id}`"
      class="space-y-4"
      @submit.prevent="
        save('submit-challenge', { answer_text: answer, confirmed, expected_revision: 0 })
      "
    >
      <label class="block space-y-2 text-sm"
        ><span>{{ t('engAnswer') }}</span
        ><textarea
          v-model="answer"
          required
          maxlength="2000"
          class="field-input min-h-44"
          :disabled="busy"
        />
      </label>
      <label class="flex items-start gap-3 text-sm"
        ><input
          v-model="confirmed"
          type="checkbox"
          required
          class="mt-1 size-4 accent-primary"
          :disabled="busy"
        /><span>{{ t('engConfirm') }}</span></label
      >
    </form>
    <template #footer>
      <Button
        v-if="!staff && !post.challenge?.submission"
        :form="`challenge-${post.id}`"
        type="submit"
        :disabled="busy || closed || !confirmed || !answer.trim()"
        >{{ t('engSubmit') }}</Button
      >
      <Button variant="outline" @click="open = false">{{ t('engClose') }}</Button>
    </template>
  </PreviewOverlay>
</template>
