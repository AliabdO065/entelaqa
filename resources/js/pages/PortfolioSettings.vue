<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { ArrowUpRight, Save, Sparkles } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import ProfileAvatar from '@/components/ProfileAvatar.vue';
import PageHeader from '@/components/PageHeader.vue';
import CopyButton from '@/components/CopyButton.vue';
import PortfolioInterestsEditor from '@/components/portfolio/PortfolioInterestsEditor.vue';
import FormField from '@/components/FormField.vue';
import WorkspacePresentationFields from '@/components/portfolio/WorkspacePresentationFields.vue';
import type { WorkspacePresentation } from '@/types/workspace-presentation';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { Bilingual } from '@/types';
import type { ManagementContext } from '@/types/management';
interface TeamMember {
  id: string;
  name: string;
  role: string;
  imageUrl?: string | null;
  remove_image?: boolean;
}
interface Settings {
  interests: import('@/types/portfolio').PortfolioInterest[];
  team: TeamMember[];
  handle: string;
  name_ar: string;
  name_en: string;
  headline_ar: string;
  headline_en: string;
  bio_ar: string;
  bio_en: string;
  skills: Bilingual[];
  services: { title: Bilingual; description: Bilingual }[];
  brand_mode: 'photo' | 'logo' | 'text';
  brand_label: string;
  published: boolean;
  revision: number;
}
const props = defineProps<{
  portfolio: Settings;
  imageUrl: string | null;
  imageInherited?: boolean;
  publicUrl?: string;
  base: string;
  management: ManagementContext;
  workspaceSettings?: WorkspacePresentation | null;
}>();
const { t, locale } = usePreferences();
const live = computed(
  () =>
    props.portfolio.published &&
    (!props.workspaceSettings || props.workspaceSettings.public_enabled),
);
const busy = ref(false),
  error = ref(''),
  saved = ref(false),
  image = ref<File | null>(null),
  removeImage = ref(false);
function initialForm(): Settings {
  const result = JSON.parse(JSON.stringify(props.portfolio)) as Settings;
  result.interests ??= [];
  if (props.workspaceSettings && !props.workspaceSettings.public_enabled) result.published = false;
  return result;
}
const form = ref<Settings>(initialForm());
const previewImage = ref<string | null>(null);
watch(image, (file) => {
  if (previewImage.value) URL.revokeObjectURL(previewImage.value);
  previewImage.value = file ? URL.createObjectURL(file) : null;
});
onBeforeUnmount(() => {
  if (previewImage.value) URL.revokeObjectURL(previewImage.value);
});
const formId = useId();
const teamFiles = ref<Record<string, File>>({});
const workspaceSettings = ref<WorkspacePresentation | null>(
  props.workspaceSettings ? JSON.parse(JSON.stringify(props.workspaceSettings)) : null,
);
function addMember() {
  form.value.team.push({ id: crypto.randomUUID(), name: '', role: '' });
}
function removeMember(index: number) {
  const member = form.value.team[index];
  if (member) delete teamFiles.value[member.id];
  form.value.team.splice(index, 1);
}
function reset() {
  form.value = initialForm();
  image.value = null;
  removeImage.value = false;
  error.value = '';
  teamFiles.value = {};
  workspaceSettings.value = props.workspaceSettings
    ? JSON.parse(JSON.stringify(props.workspaceSettings))
    : null;
}
watch(() => props.portfolio, reset);
function clear() {
  reset();
}
const removeRouter = router.on('start', clear);
onMounted(() => window.addEventListener('pagehide', clear));
onBeforeUnmount(() => {
  removeRouter();
  window.removeEventListener('pagehide', clear);
});
async function save() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  const data = new FormData();
  for (const [key, value] of Object.entries(form.value))
    if (key !== 'revision')
      data.append(
        key,
        typeof value === 'boolean'
          ? value
            ? '1'
            : '0'
          : Array.isArray(value)
            ? JSON.stringify(value)
            : String(value ?? ''),
      );
  data.append('expected_revision', String(props.portfolio.revision));
  if (workspaceSettings.value)
    data.append(
      'workspace_settings',
      JSON.stringify({ ...workspaceSettings.value, public_enabled: form.value.published }),
    );
  data.append('remove_image', removeImage.value ? '1' : '0');
  if (image.value) data.append('image', image.value);
  data.set(
    'team',
    JSON.stringify(
      form.value.team.map((member) => ({
        id: member.id,
        name: member.name,
        role: member.role,
        remove_image: !!member.remove_image,
      })),
    ),
  );
  form.value.team.forEach((member, i) => {
    if (teamFiles.value[member.id]) data.append(`team_images[${i}]`, teamFiles.value[member.id]!);
  });
  try {
    const token = decodeURIComponent(
      document.cookie
        .split('; ')
        .find((s) => s.startsWith('XSRF-TOKEN='))
        ?.slice(11) ?? '',
    );
    const response = await fetch(`${props.base}/portfolio/settings`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
      body: data,
    });
    const payload = response.headers.get('content-type')?.includes('application/json')
      ? await response.json()
      : null;
    if (!response.ok || !payload?.saved)
      throw new Error(
        Object.values(payload?.errors ?? {})
          .flat()
          .join(' ') ||
          (response.status === 409 ? payload?.message : '') ||
          t('pfFailure'),
      );
    saved.value = true;
    router.reload();
  } catch (e) {
    error.value = e instanceof Error ? e.message : t('pfFailure');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <Head :title="t('profileLabel')" />
  <component
    :is="management.student_base ? StudentLayout : DashboardLayout"
    :title="t('profileLabel')"
    active="portfolio"
  >
    <div class="space-y-6 pb-8">
      <PageHeader :title="t('profileLabel')" :description="t('xpEditorCopy')"
        ><Button v-if="live" as-child variant="outline"
          ><a :href="publicUrl || '/' + portfolio.handle" target="_blank" rel="noopener"
            >{{ t('pfPreview') }}<ArrowUpRight class="size-4" /></a></Button
      ></PageHeader>
      <section
        class="relative overflow-hidden rounded-[2rem] border border-primary/15 bg-primary/5 p-6 sm:p-9"
      >
        <div class="mb-6 flex flex-wrap items-center gap-5">
          <ProfileAvatar
            large
            :name="(locale === 'ar' ? form.name_ar : form.name_en) || form.name_ar"
            :src="removeImage ? null : previewImage || imageUrl"
          />
          <div class="min-w-0 flex-1">
            <p class="break-words text-xl font-semibold sm:text-2xl">
              {{ (locale === 'ar' ? form.name_ar : form.name_en) || form.name_ar }}
            </p>
            <p class="mt-1 break-words text-sm leading-relaxed text-muted-foreground">
              {{ (locale === 'ar' ? form.headline_ar : form.headline_en) || form.headline_ar }}
            </p>
            <a
              href="#pf-brand"
              class="mt-3 inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary-ink"
              ><Sparkles class="size-4" />{{ t('xpBrand') }}</a
            >
          </div>
        </div>
        <p class="mb-2 text-xs font-semibold text-primary-ink">
          {{ t(live ? 'pfLive' : 'pfDraft') }}
        </p>
        <h2 class="text-2xl font-semibold leading-relaxed sm:text-3xl">{{ t('xpEditor') }}</h2>
        <div
          v-if="portfolio.revision"
          class="mt-4 flex items-center gap-2 text-sm text-muted-foreground"
          dir="ltr"
        >
          <span class="break-all">/{{ portfolio.handle }}</span
          ><CopyButton :value="'/' + portfolio.handle" absolute />
        </div>
      </section>
      <p v-if="saved" role="status" class="rounded-xl bg-success-soft p-4 text-success">
        {{ t('pfSaved') }}
      </p>
      <div class="space-y-5">
        <nav
          class="profile-section-nav sticky top-[76px] z-10 flex flex-wrap gap-1 rounded-2xl border bg-card/95 p-2 backdrop-blur-xl"
          :aria-label="t('pfTitle')"
        >
          <a
            v-if="management.student_base"
            href="#pf-interests"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('uxInterests') }}</a
          >
          <a
            href="#pf-identity"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('xpDetails') }}</a
          ><a
            href="#pf-brand"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('xpBrand') }}</a
          ><a
            href="#pf-skills"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('pfSkills') }}</a
          ><a
            href="#pf-services"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t(management.student_base ? 'uxStudentWork' : 'pfServices') }}</a
          ><a
            v-if="!management.student_base"
            href="#pf-team"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('xpTeam') }}</a
          >
          <a
            v-if="workspaceSettings"
            href="#pf-workspace"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('unContact') }}</a
          >
          <Button class="ms-auto" type="submit" :form="formId" :disabled="busy"
            ><Save class="size-4" />{{ t(busy ? 'loading' : 'pfSave') }}</Button
          >
        </nav>
        <form :id="formId" class="panel min-w-0 space-y-7 p-5 sm:p-8" @submit.prevent="save">
          <p
            v-if="error"
            role="alert"
            class="rounded-xl border border-destructive p-3 text-sm text-destructive"
          >
            {{ error }}
          </p>
          <fieldset :disabled="busy" class="space-y-7">
            <p class="rounded-xl bg-primary/5 p-3 text-xs text-muted-foreground">
              {{ t('optionalEnglish') }}
            </p>
            <section id="pf-identity" class="scroll-mt-56 space-y-4">
              <h3 class="font-semibold">{{ t('pfIdentity') }}</h3>
              <label class="block space-y-2 text-sm"
                ><span>{{ t('dashShort') }}</span>
                <div class="flex items-center rounded-xl border px-3" dir="ltr">
                  <span class="text-muted-foreground">/</span
                  ><input
                    v-model="form.handle"
                    class="field-input border-0"
                    minlength="3"
                    maxlength="40"
                    pattern="[a-z0-9]+(-[a-z0-9]+)*"
                    required
                  /></div
              ></label>
              <p class="text-xs text-muted-foreground">{{ t('dashShortHelp') }}</p>
              <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                  v-model="form.name_ar"
                  :label="t('pfNameAr')"
                  required
                  input-dir="rtl"
                  :maxlength="workspaceSettings ? 120 : 160"
                /><FormField
                  v-model="form.name_en"
                  :label="t('pfNameEn')"
                  input-dir="ltr"
                  :maxlength="workspaceSettings ? 120 : 160"
                /><FormField
                  v-model="form.headline_ar"
                  :label="t('pfHeadlineAr')"
                  required
                  input-dir="rtl"
                  :maxlength="160"
                /><FormField
                  v-model="form.headline_en"
                  :label="t('pfHeadlineEn')"
                  input-dir="ltr"
                  :maxlength="160"
                />
              </div>
              <label class="block space-y-2 text-sm"
                ><span>{{ t('pfBioAr') }}</span
                ><textarea
                  v-model="form.bio_ar"
                  required
                  maxlength="3000"
                  dir="rtl"
                  class="field-input min-h-28"
                /></label
              ><label class="block space-y-2 text-sm"
                ><span>{{ t('pfBioEn') }}</span
                ><textarea
                  v-model="form.bio_en"
                  maxlength="3000"
                  dir="ltr"
                  class="field-input min-h-28"
                />
              </label>
            </section>
            <section id="pf-brand" class="scroll-mt-56 space-y-4 border-t pt-6">
              <h3 class="font-semibold">{{ t('pfBrand') }}</h3>
              <label class="block space-y-2 text-sm"
                ><span>{{ t('pfBrandMode') }}</span
                ><select v-model="form.brand_mode" class="field-input">
                  <option value="text">{{ t('pfText') }}</option>
                  <option value="photo">{{ t('pfPhoto') }}</option>
                  <option value="logo">{{ t('pfLogo') }}</option>
                </select></label
              ><FormField
                v-model="form.brand_label"
                :label="t('pfBrandLabel')"
                :maxlength="12"
              /><label class="block space-y-2 text-sm"
                ><span>{{ t('pfUpload') }}</span
                ><input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  class="field-input"
                  @change="image = ($event.target as HTMLInputElement).files?.[0] ?? null"
              /></label>
              <div
                v-if="!removeImage && (previewImage || imageUrl)"
                class="flex items-center gap-4 rounded-xl border bg-muted/30 p-4"
              >
                <img
                  :src="previewImage || imageUrl || undefined"
                  :alt="t('pfBrand')"
                  class="size-20 rounded-2xl border bg-card object-contain p-1"
                />
                <span class="text-sm text-muted-foreground"
                  >{{ t('pfBrandMode') }}:
                  {{
                    t(
                      form.brand_mode === 'logo'
                        ? 'pfLogo'
                        : form.brand_mode === 'photo'
                          ? 'pfPhoto'
                          : 'pfText',
                    )
                  }}</span
                >
              </div>
              <p class="text-xs text-muted-foreground">{{ t('pfUploadHelp') }}</p>
              <label v-if="imageUrl && !imageInherited" class="flex items-center gap-3 text-sm"
                ><input v-model="removeImage" type="checkbox" class="size-4 accent-primary" />{{
                  t('pfRemoveImage')
                }}</label
              >
            </section>
            <section id="pf-skills" class="scroll-mt-56 space-y-4 border-t pt-6">
              <h3 class="font-semibold">{{ t('pfSkills') }}</h3>
              <div
                v-for="(skill, i) in form.skills"
                :key="i"
                class="space-y-3 rounded-xl border p-4"
              >
                <div class="grid gap-4 sm:grid-cols-2">
                  <FormField
                    v-model="skill.ar"
                    :label="`${t('pfSkillAr')} ${i + 1}`"
                    required
                    input-dir="rtl"
                    :maxlength="80"
                  /><FormField
                    v-model="skill.en"
                    :label="`${t('pfSkillEn')} ${i + 1}`"
                    input-dir="ltr"
                    :maxlength="80"
                  />
                </div>
                <Button type="button" variant="ghost" size="sm" @click="form.skills.splice(i, 1)">{{
                  t('pfRemove')
                }}</Button>
              </div>
              <Button
                v-if="form.skills.length < 12"
                type="button"
                variant="outline"
                @click="form.skills.push({ ar: '', en: '' })"
                >{{ t('pfAddSkill') }}</Button
              >
            </section>
            <PortfolioInterestsEditor v-if="management.student_base" v-model="form.interests" />
            <section id="pf-services" class="scroll-mt-56 space-y-4 border-t pt-6">
              <h3 class="font-semibold">
                {{ t(management.student_base ? 'uxStudentWork' : 'pfServices') }}
              </h3>
              <div
                v-for="(service, i) in form.services"
                :key="i"
                class="space-y-4 rounded-xl border p-4"
              >
                <div class="grid gap-4 sm:grid-cols-2">
                  <FormField
                    v-model="service.title.ar"
                    :label="`${t('pfServiceTitleAr')} ${i + 1}`"
                    required
                    input-dir="rtl"
                    :maxlength="120"
                  /><FormField
                    v-model="service.title.en"
                    :label="`${t('pfServiceTitleEn')} ${i + 1}`"
                    input-dir="ltr"
                    :maxlength="120"
                  />
                </div>
                <label class="block space-y-2 text-sm"
                  ><span>{{ t('pfDescriptionAr') }}</span
                  ><textarea
                    v-model="service.description.ar"
                    required
                    dir="rtl"
                    maxlength="500"
                    class="field-input min-h-24"
                  /></label
                ><label class="block space-y-2 text-sm"
                  ><span>{{ t('pfDescriptionEn') }}</span
                  ><textarea
                    v-model="service.description.en"
                    dir="ltr"
                    maxlength="500"
                    class="field-input min-h-24"
                  /></label
                ><Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  @click="form.services.splice(i, 1)"
                  >{{ t('pfRemove') }}</Button
                >
              </div>
              <Button
                v-if="form.services.length < 6"
                type="button"
                variant="outline"
                @click="
                  form.services.push({ title: { ar: '', en: '' }, description: { ar: '', en: '' } })
                "
                >{{ t('pfAddService') }}</Button
              >
            </section>
            <section
              v-if="!management.student_base"
              id="pf-team"
              class="scroll-mt-56 space-y-5 border-t pt-6"
            >
              <h3 class="font-semibold">{{ t('xpTeam') }}</h3>
              <p class="rounded-xl bg-primary/5 p-4 text-sm leading-7 text-muted-foreground">
                {{ t('xpTeamNotice') }}
              </p>
              <p v-if="!form.team.length" class="text-sm text-muted-foreground">
                {{ t('xpTeamEmpty') }}
              </p>
              <article
                v-for="(member, i) in form.team"
                :key="member.id"
                class="space-y-4 rounded-2xl border bg-background/40 p-4 sm:p-5"
              >
                <div class="flex items-center justify-between gap-3">
                  <img
                    v-if="member.imageUrl && !member.remove_image"
                    :src="member.imageUrl"
                    :alt="member.name"
                    class="size-16 rounded-2xl object-cover"
                  /><Button type="button" variant="ghost" @click="removeMember(i)">{{
                    t('pfRemove')
                  }}</Button>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                  <FormField
                    v-model="member.name"
                    :label="t('xpMemberName')"
                    :maxlength="120"
                    required
                  /><FormField
                    v-model="member.role"
                    :label="t('xpMemberRole')"
                    :maxlength="160"
                    required
                  />
                </div>
                <label class="block space-y-2 text-sm"
                  ><span>{{ t('xpMemberPhoto') }}</span
                  ><input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="field-input"
                    @change="
                      {
                        const file = ($event.target as HTMLInputElement).files?.[0];
                        if (file) teamFiles[member.id] = file;
                        else delete teamFiles[member.id];
                      }
                    "
                /></label>
                <p class="text-xs text-muted-foreground">JPG / PNG / WebP · 1 MB</p>
                <label v-if="member.imageUrl" class="flex items-center gap-2 text-sm"
                  ><input
                    v-model="member.remove_image"
                    type="checkbox"
                    class="size-4 accent-primary"
                  />{{ t('xpRemovePhoto') }}</label
                >
              </article>
              <Button
                v-if="form.team.length < 8"
                type="button"
                variant="outline"
                @click="addMember"
                >{{ t('xpAddMember') }}</Button
              >
            </section>
            <WorkspacePresentationFields v-if="workspaceSettings" v-model="workspaceSettings" />
            <label
              class="flex items-start gap-3 rounded-xl border border-primary/20 bg-primary-soft/30 p-4"
              ><input
                v-model="form.published"
                type="checkbox"
                class="mt-1 size-4 accent-primary"
              /><span
                ><span class="block text-sm font-semibold">{{ t('pfPublish') }}</span
                ><span class="mt-2 block text-xs leading-relaxed text-muted-foreground">{{
                  t('pfPublishHelp')
                }}</span></span
              ></label
            >
          </fieldset>
        </form>
      </div>
    </div>
  </component>
</template>
