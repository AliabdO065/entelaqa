<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import FilterBar from '@/components/FilterBar.vue';
import EmptyState from '@/components/EmptyState.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { ManagementContext, ServerPage } from '@/types/management';

type Grant = {
  id: number;
  name: { ar: string; en: string };
  slug: string;
  owner: { ar: string; en: string } | null;
  modules: string[];
  team_enabled: boolean;
  community_enabled: boolean;
  study_tools: string[];
};
const props = defineProps<{
  workspaces: ServerPage<Grant>;
  filters: { search: string };
  catalog: { modules: string[]; study: string[] };
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const studyLabels: Record<string, TranslationKey> = {
  planner: 'sdPlanner',
  focus: 'sdFocus',
  cards: 'sdCards',
  notes: 'sdNotes',
  grades: 'sdGrades',
};
const search = ref(props.filters.search);
function filter() {
  router.get(
    '/admin/permissions',
    { search: search.value || undefined },
    { preserveState: true, preserveScroll: true, replace: true },
  );
}

type Draft = Omit<Grant, 'id' | 'name' | 'slug' | 'owner'>;
const drafts = reactive<Record<number, Draft>>({});
const state = reactive<Record<number, 'idle' | 'busy' | 'saved' | 'error'>>({});
function reset() {
  for (const w of props.workspaces.data) {
    drafts[w.id] = {
      modules: [...w.modules],
      team_enabled: w.team_enabled,
      community_enabled: w.community_enabled,
      study_tools: [...w.study_tools],
    };
    state[w.id] = 'idle';
  }
}
reset();
watch(() => props.workspaces, reset);
function toggleAll(id: number, on: boolean) {
  const draft = drafts[id]!;
  draft.modules = on ? [...props.catalog.modules] : [];
  draft.study_tools = on ? [...props.catalog.study] : [];
  draft.team_enabled = on;
  draft.community_enabled = on;
}
function save(id: number) {
  const draft = drafts[id]!;
  state[id] = 'busy';
  router.post(
    `/admin/tenants/${id}/permissions`,
    {
      modules: draft.modules,
      study_tools: draft.study_tools,
      team_enabled: draft.team_enabled,
      community_enabled: draft.community_enabled,
    },
    {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => (state[id] = 'saved'),
      onError: () => (state[id] = 'error'),
    },
  );
}
const moduleLabel = (key: string) => t(`pmModule_${key}` as TranslationKey);
const moduleHint = (key: string) => t(`pmModule_${key}_hint` as TranslationKey);
</script>
<template>
  <Head :title="t('pmTitle')" />
  <DashboardLayout admin active="permissions" :title="t('pmTitle')">
    <div class="space-y-6">
      <PageHeader :eyebrow="t('wsPlatform')" :title="t('pmTitle')" :description="t('pmCopy')" />
      <section class="panel overflow-hidden">
        <FilterBar @apply="filter">
          <label class="min-w-0 grow"
            ><span class="sr-only">{{ t('pmSearch') }}</span
            ><input
              v-model="search"
              type="search"
              class="field-input"
              maxlength="100"
              :placeholder="t('pmSearch')"
          /></label>
        </FilterBar>
      </section>
      <EmptyState
        v-if="!workspaces.data.length"
        :title="t('pmTitle')"
        :description="t('pmEmpty')"
      />
      <article
        v-for="w in workspaces.data"
        :key="w.id"
        class="panel space-y-5 p-5"
        :aria-label="w.name[locale]"
      >
        <header class="flex flex-wrap items-start justify-between gap-3">
          <div class="flex items-start gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary"
              ><KeyRound class="size-5"
            /></span>
            <div>
              <h2 class="font-semibold">{{ w.name[locale] }}</h2>
              <p class="mt-1 text-xs text-muted-foreground">
                <template v-if="w.owner">{{ w.owner[locale] }} · </template
                ><bdi dir="ltr">/{{ w.slug }}</bdi>
              </p>
            </div>
          </div>
          <label class="flex min-h-11 items-center gap-2 text-sm"
            ><input
              type="checkbox"
              class="size-4 accent-primary"
              :checked="
                drafts[w.id]!.modules.length === catalog.modules.length &&
                drafts[w.id]!.study_tools.length === catalog.study.length &&
                drafts[w.id]!.team_enabled &&
                drafts[w.id]!.community_enabled
              "
              @change="toggleAll(w.id, ($event.target as HTMLInputElement).checked)"
            />{{ t('pmAll') }}</label
          >
        </header>
        <fieldset class="space-y-3">
          <legend class="mb-2 text-sm font-semibold">{{ t('pmModules') }}</legend>
          <div class="grid gap-3 sm:grid-cols-2">
            <label
              v-for="key in catalog.modules"
              :key="key"
              class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition-colors hover:border-primary/40"
              :class="drafts[w.id]!.modules.includes(key) ? 'border-primary/40 bg-primary/5' : ''"
              ><input
                v-model="drafts[w.id]!.modules"
                type="checkbox"
                :value="key"
                class="mt-1 size-4 accent-primary"
              /><span
                ><span class="block text-sm font-medium">{{ moduleLabel(key) }}</span
                ><span class="mt-1 block text-xs text-muted-foreground">{{
                  moduleHint(key)
                }}</span></span
              ></label
            >
          </div>
        </fieldset>
        <fieldset class="space-y-3">
          <legend class="mb-2 text-sm font-semibold">{{ t('pmExtras') }}</legend>
          <div class="grid gap-3 sm:grid-cols-2">
            <label
              class="flex cursor-pointer items-start gap-3 rounded-xl border p-3"
              :class="drafts[w.id]!.team_enabled ? 'border-primary/40 bg-primary/5' : ''"
              ><input
                v-model="drafts[w.id]!.team_enabled"
                type="checkbox"
                class="mt-1 size-4 accent-primary"
              /><span
                ><span class="block text-sm font-medium">{{ t('pmTeam') }}</span
                ><span class="mt-1 block text-xs text-muted-foreground">{{
                  t('pmTeamHint')
                }}</span></span
              ></label
            ><label
              class="flex cursor-pointer items-start gap-3 rounded-xl border p-3"
              :class="drafts[w.id]!.community_enabled ? 'border-primary/40 bg-primary/5' : ''"
              ><input
                v-model="drafts[w.id]!.community_enabled"
                type="checkbox"
                class="mt-1 size-4 accent-primary"
              /><span
                ><span class="block text-sm font-medium">{{ t('pmCommunity') }}</span
                ><span class="mt-1 block text-xs text-muted-foreground">{{
                  t('pmCommunityHint')
                }}</span></span
              ></label
            >
          </div>
        </fieldset>
        <fieldset class="space-y-3">
          <legend class="mb-2 text-sm font-semibold">{{ t('pmStudy') }}</legend>
          <div class="flex flex-wrap gap-2">
            <label
              v-for="tool in catalog.study"
              :key="tool"
              class="flex min-h-11 cursor-pointer items-center gap-2 rounded-full border px-4 text-sm"
              :class="
                drafts[w.id]!.study_tools.includes(tool) ? 'border-primary/40 bg-primary/5' : ''
              "
              ><input
                v-model="drafts[w.id]!.study_tools"
                type="checkbox"
                :value="tool"
                class="size-4 accent-primary"
              />{{ t(studyLabels[tool] ?? 'sdTitle') }}</label
            >
          </div>
        </fieldset>
        <div class="flex flex-wrap items-center gap-3">
          <Button :disabled="state[w.id] === 'busy'" @click="save(w.id)">{{
            t(state[w.id] === 'busy' ? 'loading' : 'pmSave')
          }}</Button>
          <span v-if="state[w.id] === 'saved'" role="status" class="text-sm text-success">{{
            t('pmSaved')
          }}</span>
          <span v-if="state[w.id] === 'error'" role="alert" class="text-sm text-destructive">{{
            t('dgFailed')
          }}</span>
        </div>
      </article>
      <ServerPagination v-if="workspaces.last_page > 1" :page="workspaces" />
    </div>
  </DashboardLayout>
</template>
