<script setup lang="ts">
import { reactive, ref, nextTick } from 'vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import { submitManagement } from '@/lib/management';
import type { ManagedWorkspace, NewCredentials } from '@/types/management';
import type { Bilingual } from '@/types';
const props = defineProps<{ admin: boolean; workspace?: ManagedWorkspace | null; base: string }>();
const emit = defineEmits<{ saved: [credentials: NewCredentials | null] }>();
const { t } = usePreferences();
const w = props.workspace;
const form = reactive({
  name_ar: w?.name_ar ?? '',
  name_en: w?.name_en ?? '',
  slug: w?.slug ?? '',
  owner_name_ar: w?.owner?.name_ar ?? '',
  owner_name_en: w?.owner?.name_en ?? '',
  mobile: w?.owner?.mobile ?? '',
  username: w?.owner?.username ?? '',
  email: w?.owner?.email ?? '',
  status: w?.status === 'suspended' ? 'suspended' : 'active',
  owner_status: w?.owner?.status ?? 'active',
  published: w?.published ?? false,
  team_enabled: w?.team_enabled ?? false,
  community_enabled: w?.community_enabled ?? false,
  study_tools: [...(w?.study_tools ?? [])] as string[],
  bio_ar: w?.bio_ar ?? '',
  bio_en: w?.bio_en ?? '',
  headline_ar: w?.headline_ar ?? '',
  headline_en: w?.headline_en ?? '',
  introduction_ar: w?.introduction_ar ?? '',
  introduction_en: w?.introduction_en ?? '',
  experience_ar: w?.experience_ar ?? '',
  experience_en: w?.experience_en ?? '',
  specializations: (w?.specializations ?? []).map((entry) => ({ ...entry })) as Bilingual[],
  public_grade_levels: (w?.public_grade_levels ?? []).map((entry) => ({ ...entry })) as Bilingual[],
  public_contact_phone: w?.public_contact_phone ?? '',
  public_contact_email: w?.public_contact_email ?? '',
  public_address_ar: w?.public_address_ar ?? '',
  public_address_en: w?.public_address_en ?? '',
  brand_color: w?.brand_color ?? 'indigo',
  default_appearance: w?.default_appearance ?? 'light',
  remove_avatar: false,
});
const avatar = ref<File | null>(null),
  busy = ref(false),
  errors = ref<Record<string, string[]>>({}),
  failed = ref(false);
const field = (name: string) => errors.value[name]?.[0];
const studyTools = [
  { key: 'planner', label: 'sdPlanner' },
  { key: 'focus', label: 'sdFocus' },
  { key: 'cards', label: 'sdCards' },
  { key: 'notes', label: 'sdNotes' },
  { key: 'grades', label: 'sdGrades' },
] as const;
const textFields = [
  ['headline_ar', 'mgHeadlineAr'],
  ['headline_en', 'mgHeadlineEn'],
  ['introduction_ar', 'mgIntroductionAr'],
  ['introduction_en', 'mgIntroductionEn'],
  ['bio_ar', 'mgBioAr'],
  ['bio_en', 'mgBioEn'],
  ['experience_ar', 'mgExperienceAr'],
  ['experience_en', 'mgExperienceEn'],
] as const;
async function submit() {
  if (busy.value) return;
  busy.value = true;
  failed.value = false;
  errors.value = {};
  const data = new FormData();
  const adminFields = [
    'slug',
    'owner_name_ar',
    'owner_name_en',
    'mobile',
    'username',
    'email',
    'status',
    'owner_status',
    'team_enabled',
    'community_enabled',
    'study_tools',
  ];
  for (const [key, value] of Object.entries(form)) {
    if (!props.admin && adminFields.includes(key)) continue;
    data.append(
      key,
      typeof value === 'boolean'
        ? value
          ? '1'
          : '0'
        : Array.isArray(value)
          ? JSON.stringify(value)
          : value,
    );
  }
  if (avatar.value) data.append('avatar', avatar.value);
  if (w) data.append('_method', 'PATCH');
  const action = props.admin ? `/admin/tenants${w ? '/' + w.id : ''}` : `${props.base}/settings`;
  try {
    const result = await submitManagement(action, data);
    if (result.ok) emit('saved', result.payload.credentials ?? null);
    else {
      errors.value = result.errors ?? {};
      failed.value = !result.errors;
    }
  } catch {
    failed.value = true;
  } finally {
    busy.value = false;
    await nextTick();
    if (Object.keys(errors.value).length || failed.value)
      document.getElementById('workspace-errors')?.focus();
  }
}
</script>
<template>
  <form class="space-y-6" novalidate :aria-busy="busy" @submit.prevent="submit">
    <p v-if="!admin && workspace?.owner" class="rounded-xl border bg-muted/40 p-3 text-sm">
      {{ t('authUsername') }}:
      <bdi dir="ltr" class="font-medium">{{ workspace.owner.username }}</bdi>
    </p>
    <p
      v-if="failed || Object.keys(errors).length"
      id="workspace-errors"
      tabindex="-1"
      role="alert"
      class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
    >
      {{ failed ? t('mgError') : Object.values(errors).flat().join(' ') }}
    </p>
    <fieldset :disabled="busy" class="min-w-0 space-y-6 disabled:opacity-60">
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField
          v-model="form.name_ar"
          :label="t('wsWorkspaceArabic')"
          :error="field('name_ar')"
          required
          input-dir="rtl"
        /><FormField
          v-model="form.name_en"
          :label="t('wsWorkspaceEnglish')"
          :error="field('name_en')"
          input-dir="ltr"
        />
      </div>
      <template v-if="admin">
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField
            v-model="form.owner_name_ar"
            :label="t('wsArabicName')"
            :error="field('owner_name_ar')"
            required
          /><FormField
            v-model="form.owner_name_en"
            :label="t('wsEnglishName')"
            :error="field('owner_name_en')"
            input-dir="ltr"
          />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField
            v-model="form.mobile"
            type="tel"
            :label="t('wsPhone')"
            :error="field('mobile')"
          /><FormField
            v-model="form.email"
            type="email"
            :label="t('mgEmail')"
            :error="field('email')"
          />
        </div>
        <FormField
          v-model="form.username"
          :label="t('authUsername')"
          :hint="t(workspace ? 'authUsernameRules' : 'authUsernameAuto')"
          :error="field('username')"
          :maxlength="32"
          autocomplete="off"
          input-dir="ltr"
        />
        <FormField
          v-model="form.slug"
          :label="t('wsSlug')"
          :hint="t('mgSlugHint')"
          :error="field('slug')"
          required
          input-dir="ltr"
        />
        <div class="grid gap-4 sm:grid-cols-2">
          <label
            v-for="key in ['status', 'owner_status'] as const"
            :key="key"
            class="space-y-2 text-sm"
            ><span>{{ t(key === 'status' ? 'mgStatus' : 'mgOwnerStatus') }}</span
            ><select v-model="form[key]" class="field-input">
              <option value="active">{{ t('mgActive') }}</option>
              <option value="suspended">{{ t('mgSuspended') }}</option>
            </select></label
          >
        </div>
      </template>
      <div class="grid gap-4 sm:grid-cols-2">
        <label v-for="[key, label] in textFields" :key="key" class="space-y-2 text-sm"
          ><span>{{ t(label) }}</span
          ><textarea
            v-model="form[key]"
            class="field-input min-h-24"
            :dir="key.endsWith('_ar') ? 'rtl' : 'ltr'"
            :maxlength="key.startsWith('headline') ? 200 : 3000"
          /><span v-if="field(key)" class="block text-xs text-destructive">{{
            field(key)
          }}</span></label
        >
      </div>
      <section
        v-for="key in ['specializations', 'public_grade_levels'] as const"
        :key="key"
        class="space-y-3 rounded-xl border p-4"
      >
        <div class="flex items-center justify-between gap-2">
          <h3 class="text-sm font-semibold">
            {{ t(key === 'specializations' ? 'mgSubjects' : 'mgLevels') }}
          </h3>
          <Button
            type="button"
            variant="outline"
            size="sm"
            :disabled="form[key].length >= 20"
            @click="form[key].push({ ar: '', en: '' })"
            >{{ t('mgAdd') }}</Button
          >
        </div>
        <div
          v-for="(entry, index) in form[key]"
          :key="index"
          class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]"
        >
          <FormField v-model="entry.ar" :label="t('wsArabicName')" required /><FormField
            v-model="entry.en"
            :label="t('wsEnglishName')"
            input-dir="ltr"
          /><Button type="button" variant="outline" @click="form[key].splice(index, 1)">{{
            t('mgRemove')
          }}</Button>
        </div>
      </section>
      <FormField
        v-model="form.public_contact_phone"
        type="tel"
        :label="t('mgPublicPhone')"
        :error="field('public_contact_phone')"
      />
      <label class="block space-y-2 text-sm"
        ><span>{{ t('ctBrand') }}</span
        ><select v-model="form.brand_color" class="field-input">
          <option value="indigo">{{ t('ctIndigo') }}</option>
          <option value="emerald">{{ t('ctEmerald') }}</option>
        </select></label
      >
      <label class="block space-y-2 text-sm"
        ><span>{{ t('ctDefault') }}</span
        ><select v-model="form.default_appearance" class="field-input">
          <option value="light">{{ t('ctLight') }}</option>
          <option value="dark">{{ t('ctDark') }}</option></select
        ><span class="block text-xs text-muted-foreground">{{ t('ctThemeCopy') }}</span></label
      >
      <FormField
        v-model="form.public_contact_email"
        type="email"
        :label="t('ctPublicEmail')"
        :error="field('public_contact_email')"
      />
      <FormField
        v-model="form.public_address_ar"
        :label="t('ctAddressAr')"
        :error="field('public_address_ar')"
      />
      <FormField
        v-model="form.public_address_en"
        :label="t('ctAddressEn')"
        :error="field('public_address_en')"
        input-dir="ltr"
      />
      <label class="block space-y-2 text-sm"
        ><span>{{ t('mgAvatar') }}</span
        ><input
          type="file"
          accept="image/jpeg,image/png,image/webp"
          class="field-input"
          @change="avatar = ($event.target as HTMLInputElement).files?.[0] ?? null"
        /><span v-if="field('avatar')" class="block text-xs text-destructive">{{
          field('avatar')
        }}</span></label
      >
      <label v-if="w?.avatar_url" class="flex items-center gap-2 text-sm"
        ><input v-model="form.remove_avatar" type="checkbox" />{{ t('mgRemoveAvatar') }}</label
      >
      <label class="flex items-center gap-2 text-sm"
        ><input v-model="form.published" type="checkbox" />{{ t('mgPublished') }}</label
      >
      <div v-if="admin" class="grid gap-4 rounded-xl border bg-muted/20 p-4 sm:grid-cols-2">
        <label class="flex min-h-11 items-center gap-3"
          ><input v-model="form.team_enabled" type="checkbox" class="size-4 accent-primary" />{{
            t('tmTitle')
          }}</label
        ><label class="flex min-h-11 items-center gap-3"
          ><input
            v-model="form.community_enabled"
            type="checkbox"
            class="size-4 accent-primary"
          />{{ t('community') }}</label
        >
      </div>
      <fieldset v-if="admin" class="space-y-3 rounded-xl border bg-muted/20 p-4">
        <legend class="px-1 text-sm font-semibold">{{ t('sdAdminTitle') }}</legend>
        <p class="text-xs text-muted-foreground">{{ t('sdAdminCopy') }}</p>
        <div class="grid gap-2 sm:grid-cols-2">
          <label v-for="tool in studyTools" :key="tool.key" class="flex min-h-11 items-center gap-3"
            ><input
              v-model="form.study_tools"
              type="checkbox"
              :value="tool.key"
              class="size-4 accent-primary"
            />{{ t(tool.label) }}</label
          >
        </div>
        <span v-if="field('study_tools')" class="block text-xs text-destructive">{{
          field('study_tools')
        }}</span>
      </fieldset>
      <Button type="submit" class="w-full" :disabled="busy">{{
        t(w ? 'mgSave' : 'mgCreate')
      }}</Button>
    </fieldset>
  </form>
</template>
