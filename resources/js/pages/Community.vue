<script setup lang="ts">
import DateField from '@/components/DateField.vue';
import { dateFormatter } from '@/lib/datePresentation';
import FilterBar from '@/components/FilterBar.vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CalendarDays, MapPin, Megaphone, Plus, Users } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import FormField from '@/components/FormField.vue';
import CommunityRsvp from '@/components/management/CommunityRsvp.vue';
import CommunityEngagement from '@/components/management/CommunityEngagement.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { examPost } from '@/lib/exams';
import { usePreferences } from '@/composables/usePreferences';
import type { CommunityPost, CommunityParticipant, CommunityStatus } from '@/types/community';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  posts: ServerPage<CommunityPost>;
  staff: boolean;
  canManage: boolean;
  base: string;
  management: ManagementContext;
  contact: { mobile: string | null; email: string | null };
  filters: { kind?: string; status?: string };
}>();
const { t, locale, number } = usePreferences();
const kind = ref(props.filters.kind ?? ''),
  status = ref(props.filters.status ?? '');
const editorOpen = ref(false),
  readerOpen = ref(false),
  peopleOpen = ref(false),
  confirmOpen = ref(false);
const selected = ref<CommunityPost | null>(null),
  reading = ref<CommunityPost | null>(null),
  participantPost = ref<CommunityPost | null>(null);
const error = ref(''),
  notice = ref(''),
  busy = ref(false),
  busyId = ref<number | null>(null),
  peopleError = ref(''),
  peopleBusy = ref(false);
const people = ref<ServerPage<CommunityParticipant> | null>(null);
const blank = () => ({
  kind: 'announcement' as CommunityPost['kind'],
  closes_at: '',
  poll_options: [
    { label_ar: '', label_en: '' },
    { label_ar: '', label_en: '' },
  ],
  title_ar: '',
  title_en: '',
  body_ar: '',
  body_en: '',
  location_ar: '',
  location_en: '',
  starts_at: '',
  capacity: '',
  published: false,
});
const form = ref(blank());
const formError = ref<HTMLElement | null>(null);
const formId = useId();
const clock = ref(Date.now());
const postStates = {
  draft: 'communityDraft',
  published: 'communityPublished',
  archived: 'communityArchived',
} as const;
const kindLabels = {
  announcement: 'communityAnnouncement',
  activity: 'communityActivity',
  poll: 'engPoll',
  challenge: 'engChallenge',
} as const;
const localDate = (value: string | null) =>
  value
    ? new Date(new Date(value).getTime() - new Date(value).getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 16)
    : '';
const responseStates = {
  going: 'communityGoing',
  interested: 'communityInterested',
  declined: 'communityDeclined',
} as const;
const canRespond = (post: CommunityPost) =>
  post.status === 'published' &&
  !!post.starts_at &&
  new Date(post.starts_at).getTime() > clock.value;
const date = (value: string | null) =>
  value
    ? dateFormatter(locale.value === 'ar' ? 'ar-EG' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
      }).format(new Date(value))
    : '';
const editorTitle = computed(() => t(selected.value ? 'communityEdit' : 'communityCreate'));
let peopleRequest: AbortController | null = null;
watch(editorOpen, (open) => {
  if (!open) {
    form.value = blank();
    error.value = '';
    selected.value = null;
  }
});
watch(peopleOpen, (open) => {
  if (!open) {
    peopleRequest?.abort();
    people.value = null;
    participantPost.value = null;
  }
});
const removeRouter = router.on('start', () => {
  editorOpen.value = false;
  readerOpen.value = false;
  peopleOpen.value = false;
  confirmOpen.value = false;
});
let clockTimer: ReturnType<typeof setInterval> | undefined;
function discardPrivateViews() {
  editorOpen.value = false;
  readerOpen.value = false;
  peopleOpen.value = false;
  peopleRequest?.abort();
  people.value = null;
}
onMounted(() => {
  clockTimer = setInterval(() => {
    clock.value = Date.now();
  }, 30000);
  window.addEventListener('pagehide', discardPrivateViews);
});
onBeforeUnmount(() => {
  peopleRequest?.abort();
  removeRouter();
  clearInterval(clockTimer);
  window.removeEventListener('pagehide', discardPrivateViews);
});
function filter() {
  router.get(
    `${props.base}/community`,
    { kind: kind.value, ...(props.staff ? { status: status.value } : {}) },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}
function edit(post: CommunityPost | null) {
  selected.value = post;
  error.value = '';
  form.value = post
    ? {
        kind: post.kind,
        closes_at: localDate(post.closes_at),
        poll_options: post.poll?.options.map((o) => ({
          label_ar: o.label.ar,
          label_en: o.label.en,
        })) ?? [
          { label_ar: '', label_en: '' },
          { label_ar: '', label_en: '' },
        ],
        title_ar: post.title.ar,
        title_en: post.title.en,
        body_ar: post.body.ar,
        body_en: post.body.en,
        location_ar: post.location.ar,
        location_en: post.location.en,
        starts_at: post.starts_at
          ? new Date(
              new Date(post.starts_at).getTime() -
                new Date(post.starts_at).getTimezoneOffset() * 60000,
            )
              .toISOString()
              .slice(0, 16)
          : '',
        capacity: post.capacity?.toString() ?? '',
        published: post.status === 'published',
      }
    : blank();
  editorOpen.value = true;
}
async function save() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    await examPost(
      `${props.base}/community${selected.value ? `/${selected.value.id}/update` : ''}`,
      {
        ...form.value,
        status: form.value.published ? 'published' : 'draft',
        expected_revision: selected.value?.revision ?? 0,
        closes_at:
          ['poll', 'challenge'].includes(form.value.kind) && form.value.closes_at
            ? new Date(form.value.closes_at).toISOString()
            : null,
        starts_at:
          form.value.kind === 'activity' && form.value.starts_at
            ? new Date(form.value.starts_at).toISOString()
            : null,
        capacity:
          form.value.kind === 'activity' && form.value.capacity
            ? Number(form.value.capacity)
            : null,
      },
    );
    editorOpen.value = false;
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('communityFailure');
    await nextTick();
    formError.value?.focus();
  } finally {
    busy.value = false;
  }
}
async function respond(post: CommunityPost, choice: CommunityStatus) {
  if (busyId.value !== null) return;
  busyId.value = post.id;
  error.value = '';
  notice.value = '';
  try {
    await examPost(`${props.base}/community/${post.id}/respond`, {
      status: choice,
      expected_revision: post.response?.revision ?? 0,
    });
    notice.value = t('communitySaved');
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('communityFailure');
  } finally {
    busyId.value = null;
  }
}
async function archive() {
  if (!selected.value || busy.value) return;
  busy.value = true;
  try {
    await examPost(`${props.base}/community/${selected.value.id}/archive`, {
      confirmed: true,
      expected_revision: selected.value.revision,
    });
    router.reload();
  } catch (e) {
    error.value = e instanceof Error && e.message ? e.message : t('communityFailure');
  } finally {
    busy.value = false;
  }
}
async function loadPeople(post: CommunityPost, page = 1) {
  peopleRequest?.abort();
  const request = new AbortController();
  peopleRequest = request;
  participantPost.value = post;
  peopleOpen.value = true;
  peopleBusy.value = true;
  peopleError.value = '';
  try {
    const response = await fetch(`${props.base}/community/${post.id}/participants?page=${page}`, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal: request.signal,
    });
    if (!response.ok) throw new Error();
    const payload = await response.json();
    if (!request.signal.aborted) people.value = payload.participants;
  } catch {
    if (!request.signal.aborted) peopleError.value = t('communityFailure');
  } finally {
    if (!request.signal.aborted) peopleBusy.value = false;
  }
}
</script>
<template>
  <Head :title="t('community')" />
  <component
    :is="staff ? DashboardLayout : StudentLayout"
    active="community"
    :admin="management.admin"
    :title="t('community')"
  >
    <div class="space-y-6">
      <PageHeader
        :title="t('community')"
        :description="t('communityCopy')"
        :eyebrow="management.name[locale]"
      >
        <Button v-if="canManage" @click="edit(null)"
          ><Plus class="size-4" />{{ t('communityCreate') }}</Button
        >
      </PageHeader>
      <section
        v-if="!staff"
        class="panel space-y-3 border-primary/20 bg-primary-soft/30 p-5 sm:p-7"
      >
        <h2 class="font-semibold">{{ t('communityContact') }}</h2>
        <p class="text-sm leading-relaxed text-muted-foreground">{{ t('communityContactCopy') }}</p>
        <div class="flex flex-wrap gap-3">
          <Button v-if="contact.mobile" as-child size="sm" variant="outline"
            ><a :href="`tel:${contact.mobile}`">{{ t('communityPhone') }}</a></Button
          >
          <Button v-if="contact.email" as-child size="sm" variant="outline"
            ><a :href="`mailto:${encodeURIComponent(contact.email)}`">{{
              t('communityEmail')
            }}</a></Button
          >
          <p v-if="!contact.mobile && !contact.email" class="text-xs text-muted-foreground">
            {{ t('communityNoContact') }}
          </p>
        </div>
        <p class="text-xs text-muted-foreground">{{ t('communityPrivacy') }}</p>
      </section>
      <p v-if="staff && !canManage" class="panel p-4 text-sm">{{ t('communityReadOnly') }}</p>
      <p v-if="notice" role="status" class="rounded-xl bg-success-soft p-4 text-sm text-success">
        {{ notice }}
      </p>
      <p
        v-if="error && !editorOpen"
        role="alert"
        class="rounded-xl border border-destructive p-4 text-sm text-destructive"
      >
        {{ error }}
      </p>
      <FilterBar @apply="filter">
        <label
          ><span class="sr-only">{{ t('communityKind') }}</span
          ><select v-model="kind" class="field-input" :aria-label="t('communityKind')">
            <option value="">{{ t('communityAll') }}</option>
            <option value="announcement">{{ t('communityAnnouncement') }}</option>
            <option value="activity">{{ t('communityActivity') }}</option>
            <option value="poll">{{ t('engPoll') }}</option>
            <option value="challenge">{{ t('engChallenge') }}</option>
          </select></label
        >
        <label v-if="staff"
          ><span class="sr-only">{{ t('filterStatus') }}</span
          ><select v-model="status" class="field-input" :aria-label="t('filterStatus')">
            <option value="">{{ t('all') }}</option>
            <option v-for="(label, value) in postStates" :key="value" :value="value">
              {{ t(label) }}
            </option>
          </select></label
        >
      </FilterBar>
      <EmptyState
        v-if="!posts.data.length"
        :title="t('communityEmpty')"
        :description="t('communityEmptyCopy')"
      />
      <div v-else class="grid items-start gap-5 md:grid-cols-2">
        <article
          v-for="post in posts.data"
          :key="post.id"
          class="panel min-w-0 overflow-hidden"
          :data-post-id="post.id"
        >
          <div
            class="flex items-center justify-between gap-3 border-b bg-primary-soft/30 px-5 py-4"
          >
            <span class="flex items-center gap-2 text-xs font-medium text-primary-ink"
              ><component :is="post.kind === 'activity' ? Users : Megaphone" class="size-4" />{{
                t(kindLabels[post.kind])
              }}</span
            ><span v-if="staff" class="rounded-lg bg-card px-2 py-1 text-xs">{{
              t(postStates[post.status])
            }}</span>
          </div>
          <div class="space-y-4 p-5 sm:p-6">
            <h2 class="text-xl font-semibold">
              <button
                class="text-start hover:text-primary-ink focus-visible:underline"
                @click="
                  reading = post;
                  readerOpen = true;
                "
              >
                {{ post.title[locale] }}
              </button>
            </h2>
            <p
              class="line-clamp-4 whitespace-pre-wrap text-sm leading-relaxed break-words text-muted-foreground"
            >
              {{ post.body[locale] }}
            </p>
            <template v-if="post.kind === 'activity'"
              ><p class="flex items-start gap-2 text-sm">
                <CalendarDays class="mt-0.5 size-4 shrink-0 text-primary" /><time
                  :datetime="post.starts_at ?? undefined"
                  >{{ date(post.starts_at) }}</time
                >
              </p>
              <p v-if="post.location[locale]" class="flex items-start gap-2 text-sm">
                <MapPin class="mt-0.5 size-4 shrink-0 text-primary" /><span class="break-words">{{
                  post.location[locale]
                }}</span>
              </p>
              <div class="rounded-xl border bg-background/60 p-3">
                <p class="numeric-value text-sm font-medium">
                  {{ number(post.going_count)
                  }}<span v-if="post.capacity !== null"> / {{ number(post.capacity) }}</span> ·
                  {{ t(post.capacity === null ? 'communityUnlimited' : 'communityPlaces') }}
                </p>
                <div v-if="post.capacity" class="mt-3 h-1.5 overflow-hidden rounded-full bg-muted">
                  <div
                    class="h-full rounded-full bg-primary"
                    :style="{
                      width: `${Math.min(100, (post.going_count / post.capacity) * 100)}%`,
                    }"
                  />
                </div>
              </div>
              <CommunityRsvp
                v-if="!staff && canRespond(post)"
                :post="post"
                :busy="busyId !== null"
                @respond="respond(post, $event)"
              />
              <p v-else-if="!staff" class="text-sm text-muted-foreground">
                {{ t('communityEnded') }}
              </p>
            </template>
            <CommunityEngagement
              v-if="post.poll || post.challenge"
              :post="post"
              :staff="staff"
              :can-manage="canManage"
              :base="base"
              :clock="clock"
            />
            <p
              v-if="
                staff && ['poll', 'challenge'].includes(post.kind) && post.status === 'published'
              "
              class="text-xs text-muted-foreground"
            >
              {{ t('engImmutable') }}
            </p>
            <div v-if="staff" class="flex flex-wrap gap-2">
              <Button
                v-if="
                  canManage &&
                  post.status !== 'archived' &&
                  !(post.status === 'published' && ['poll', 'challenge'].includes(post.kind))
                "
                size="sm"
                variant="outline"
                @click="edit(post)"
                >{{ t('communityEdit') }}</Button
              ><Button
                v-if="post.kind === 'activity'"
                size="sm"
                variant="outline"
                @click="loadPeople(post)"
                >{{ t('communityParticipants') }}</Button
              ><Button
                v-if="canManage && post.status !== 'archived'"
                size="sm"
                variant="ghost"
                :disabled="busy"
                @click="
                  selected = post;
                  confirmOpen = true;
                "
                >{{ t('communityArchive') }}</Button
              >
            </div>
          </div>
        </article>
      </div>
      <ServerPagination :page="posts" />
    </div>
    <PreviewOverlay
      v-model:open="editorOpen"
      :title="editorTitle"
      :description="t('communityFormCopy')"
      wide
    >
      <form v-if="editorOpen" :id="formId" class="space-y-5" @submit.prevent="save">
        <p class="rounded-xl bg-primary-soft/40 p-3 text-xs leading-relaxed text-muted-foreground">
          {{ t('communityEnglishHelp') }}
        </p>
        <p v-if="error" ref="formError" tabindex="-1" role="alert" class="text-sm text-destructive">
          {{ error }}
        </p>
        <fieldset :disabled="busy" class="space-y-5">
          <label class="block space-y-2 text-sm"
            ><span>{{ t('communityKind') }}</span
            ><select v-model="form.kind" class="field-input">
              <option value="announcement">{{ t('communityAnnouncement') }}</option>
              <option value="activity">{{ t('communityActivity') }}</option>
              <option value="poll">{{ t('engPoll') }}</option>
              <option value="challenge">{{ t('engChallenge') }}</option>
            </select></label
          >
          <div class="grid gap-4 sm:grid-cols-2">
            <FormField
              v-model="form.title_ar"
              :label="t('communityTitleAr')"
              required
              input-dir="rtl"
              :maxlength="160"
            /><FormField
              v-model="form.title_en"
              :label="`${t('communityTitleEn')} · ${t('communityOptional')}`"
              input-dir="ltr"
              :maxlength="160"
            />
          </div>
          <label class="block space-y-2 text-sm"
            ><span>{{ t('communityBodyAr') }}</span
            ><textarea
              v-model="form.body_ar"
              required
              maxlength="5000"
              dir="rtl"
              class="field-input min-h-28"
            /></label
          ><label class="block space-y-2 text-sm"
            ><span>{{ t('communityBodyEn') }} · {{ t('communityOptional') }}</span
            ><textarea
              v-model="form.body_en"
              maxlength="5000"
              dir="ltr"
              class="field-input min-h-28"
            />
          </label>
          <div
            v-if="['poll', 'challenge'].includes(form.kind)"
            class="space-y-4 rounded-xl border p-4"
          >
            <label class="block space-y-2 text-sm"
              ><span>{{ t('engDeadline') }}</span
              ><DateField
                v-model="form.closes_at"
                type="datetime-local"
                required
                class="field-input"
            /></label>
            <p class="text-xs text-muted-foreground">{{ t('engDeadlineHelp') }}</p>
            <template v-if="form.kind === 'poll'">
              <div
                v-for="(option, index) in form.poll_options"
                :key="index"
                class="space-y-2 rounded-xl border p-3"
              >
                <FormField
                  v-model="option.label_ar"
                  :label="`${t('engOptionAr')} ${number(index + 1)}`"
                  required
                  :maxlength="200"
                  input-dir="rtl"
                />
                <FormField
                  v-model="option.label_en"
                  :label="`${t('engOptionEn')} ${number(index + 1)} · ${t('communityOptional')}`"
                  :maxlength="200"
                  input-dir="ltr"
                />
                <Button
                  v-if="form.poll_options.length > 2"
                  type="button"
                  variant="ghost"
                  size="sm"
                  @click="form.poll_options.splice(index, 1)"
                  >{{ t('engRemoveOption') }}</Button
                >
              </div>
              <Button
                v-if="form.poll_options.length < 6"
                type="button"
                variant="outline"
                @click="form.poll_options.push({ label_ar: '', label_en: '' })"
                >{{ t('engAddOption') }}</Button
              >
            </template>
          </div>
          <div
            v-if="form.kind === 'activity'"
            class="space-y-4 rounded-xl border bg-background/50 p-4"
          >
            <div class="grid gap-4 sm:grid-cols-2">
              <FormField
                v-model="form.location_ar"
                :label="t('communityLocationAr')"
                :maxlength="200"
                input-dir="rtl"
              /><FormField
                v-model="form.location_en"
                :label="t('communityLocationEn')"
                :maxlength="200"
                input-dir="ltr"
              />
            </div>
            <label class="block space-y-2 text-sm"
              ><span>{{ t('communityDate') }}</span
              ><DateField
                v-model="form.starts_at"
                type="datetime-local"
                required
                class="field-input"
            /></label>
            <p class="text-xs text-muted-foreground">{{ t('communityWhen') }}</p>
            <label class="block space-y-2 text-sm"
              ><span>{{ t('communityCapacity') }}</span
              ><input
                v-model="form.capacity"
                type="number"
                min="1"
                max="1000"
                dir="ltr"
                class="field-input"
            /></label>
            <p class="text-xs leading-relaxed text-muted-foreground">
              {{ t('communityCapacityHelp') }}
            </p>
          </div>
          <label class="flex min-h-11 items-center gap-3 text-sm"
            ><input v-model="form.published" type="checkbox" class="size-4" />{{
              t('communityPublish')
            }}</label
          >
        </fieldset>
      </form>
      <template #footer
        ><Button variant="outline" :disabled="busy" @click="editorOpen = false">{{
          t('close')
        }}</Button
        ><Button type="submit" :form="formId" :disabled="busy">{{
          t(busy ? 'loading' : 'communitySave')
        }}</Button></template
      >
    </PreviewOverlay>
    <PreviewOverlay
      v-model:open="readerOpen"
      :title="reading?.title[locale] ?? t('community')"
      :description="reading?.starts_at ? date(reading.starts_at) : t('communityCopy')"
      wide
      ><div v-if="reading" class="space-y-5">
        <p class="whitespace-pre-wrap text-sm leading-loose break-words">
          {{ reading.body[locale] }}
        </p>
        <p v-if="reading.location[locale]" class="text-sm">{{ reading.location[locale] }}</p>
        <p class="text-xs text-muted-foreground">{{ t('communityResponseNotAttendance') }}</p>
      </div></PreviewOverlay
    >
    <PreviewOverlay
      v-model:open="peopleOpen"
      :title="t('communityParticipants')"
      :description="t('communityParticipantsCopy')"
      wide
    >
      <p
        v-if="peopleBusy"
        aria-busy="true"
        role="status"
        class="animate-pulse p-5 text-sm text-muted-foreground"
      >
        {{ t('communityLoading') }}
      </p>
      <p v-else-if="peopleError" role="alert" class="text-sm text-destructive">{{ peopleError }}</p>
      <template v-else-if="people"
        ><p v-if="!people.data.length" class="text-sm text-muted-foreground">
          {{ t('communityNoParticipants') }}
        </p>
        <ul v-else class="divide-y">
          <li
            v-for="person in people.data"
            :key="person.id"
            class="flex flex-wrap justify-between gap-3 py-4"
          >
            <span class="text-sm font-medium"
              >{{ person.name[locale]
              }}<span v-if="person.inactive" class="ms-2 text-xs text-muted-foreground">{{
                t('communityInactive')
              }}</span></span
            ><span class="rounded-lg bg-primary-soft px-3 py-1 text-xs text-primary-ink">{{
              t(responseStates[person.status])
            }}</span>
          </li>
        </ul>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
          <span class="text-xs text-muted-foreground"
            >{{ number(people.current_page) }} / {{ number(people.last_page) }}</span
          >
          <div class="flex gap-2">
            <Button
              v-if="people.prev_page_url"
              variant="outline"
              @click="loadPeople(participantPost!, people.current_page - 1)"
              >{{ t('previous') }}</Button
            ><Button
              v-if="people.next_page_url"
              variant="outline"
              @click="loadPeople(participantPost!, people.current_page + 1)"
              >{{ t('next') }}</Button
            >
          </div>
        </div></template
      >
    </PreviewOverlay>
    <ConfirmDialog
      v-model:open="confirmOpen"
      :title="t('communityArchive')"
      :description="t('communityArchiveCopy')"
      destructive
      @confirm="archive"
    />
  </component>
</template>
