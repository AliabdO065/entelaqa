<script setup lang="ts">
import { nextTick, ref, watch, useId } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Sparkles } from '@lucide/vue';
import PublicSubjectsEditor from '@/components/management/PublicSubjectsEditor.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { Bilingual } from '@/types';
import type { ManagementContext } from '@/types/management';
interface Settings {
  name_ar: string;
  name_en: string;
  subtitle_ar: string;
  subtitle_en: string;
  bio_ar: string;
  bio_en: string;
  public_contact_phone: string | null;
  public_contact_email: string | null;
  public_address_ar: string | null;
  public_address_en: string | null;
  subjects: Bilingual[] | null;
  brand_color: 'indigo' | 'emerald';
  default_appearance: 'light' | 'dark';
  revision: number;
  photo_url: string | null;
}
const props = defineProps<{ settings: Settings; management: ManagementContext }>();
const { t } = usePreferences();
const formId = useId();
const form = ref({
  ...props.settings,
  public_contact_phone: props.settings.public_contact_phone ?? '',
  public_contact_email: props.settings.public_contact_email ?? '',
  public_address_ar: props.settings.public_address_ar ?? '',
  public_address_en: props.settings.public_address_en ?? '',
  subjects: JSON.parse(JSON.stringify(props.settings.subjects ?? [])) as Bilingual[],
  remove_photo: false,
});
const file = ref<File | null>(null),
  busy = ref(false),
  errors = ref<Record<string, string[]>>({}),
  notice = ref(false),
  summary = ref<HTMLElement | null>(null);
watch(
  () => props.settings.revision,
  (r) => (form.value.revision = r),
);
async function save() {
  busy.value = true;
  notice.value = false;
  errors.value = {};
  const body = new FormData();
  for (const [k, v] of Object.entries(form.value)) {
    if (k === 'photo_url') continue;
    body.append(
      k,
      typeof v === 'boolean'
        ? v
          ? '1'
          : '0'
        : Array.isArray(v)
          ? JSON.stringify(v)
          : String(v ?? ''),
    );
  }
  if (file.value) body.append('photo', file.value);
  try {
    const result = await submitManagement('/admin/settings', body);
    if (result.ok) {
      notice.value = true;
      file.value = null;
      form.value.remove_photo = false;
      router.reload();
    } else errors.value = result.errors ?? { form: [t('mgError')] };
  } catch {
    errors.value = { form: [t('mgError')] };
  } finally {
    busy.value = false;
    await nextTick();
    if (Object.keys(errors.value).length) summary.value?.focus();
  }
}
</script>
<template>
  <Head :title="t('ctSite')" /><DashboardLayout admin active="settings" :title="t('ctSite')"
    ><div class="space-y-6">
      <PageHeader :title="t('ctSite')" :description="t('ctSiteCopy')" />
      <section class="rounded-[2rem] border border-primary/15 bg-primary/5 p-6 sm:p-9">
        <Sparkles class="mb-4 size-7 text-primary" aria-hidden="true" />
        <h2 class="text-2xl font-semibold sm:text-3xl">{{ t('uxSiteEditor') }}</h2>
        <p class="mt-3 max-w-2xl text-sm leading-relaxed text-muted-foreground">
          {{ t('uxSiteEditorCopy') }}
        </p>
      </section>
      <div class="space-y-5">
        <nav
          class="profile-section-nav sticky top-[76px] z-10 flex flex-wrap gap-1 rounded-2xl border bg-card/95 p-2 backdrop-blur-xl"
          :aria-label="t('ctSite')"
        >
          <a
            href="#site-content"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('uxSiteContent') }}</a
          ><a
            href="#site-subjects"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('uxSiteSubjects') }}</a
          ><a
            href="#site-photo"
            class="rounded-xl px-4 py-2.5 text-sm transition-colors hover:bg-primary/10 focus-visible:outline-2 focus-visible:outline-ring"
            >{{ t('uxSitePhoto') }}</a
          >
          <Button class="ms-auto" type="submit" :form="formId" :disabled="busy">{{
            t(busy ? 'loading' : 'mgSave')
          }}</Button>
        </nav>
        <div class="min-w-0 space-y-5">
          <p
            v-if="notice"
            role="status"
            class="rounded-xl bg-success-soft p-4 text-sm text-success"
          >
            {{ t('ctSaved') }}
          </p>
          <p
            v-if="Object.keys(errors).length"
            ref="summary"
            tabindex="-1"
            role="alert"
            class="rounded-xl bg-danger-soft p-4 text-sm text-destructive"
          >
            {{ Object.values(errors).flat().join(' ') }}
          </p>
          <form :id="formId" class="space-y-5" @submit.prevent="save">
            <fieldset :disabled="busy" class="space-y-5 disabled:opacity-65">
              <section
                id="site-content"
                class="panel scroll-mt-56 grid gap-5 p-5 sm:grid-cols-2 sm:p-7"
              >
                <FormField
                  v-model="form.name_ar"
                  :label="t('ctNameAr')"
                  input-dir="rtl"
                  required
                  :maxlength="120"
                /><FormField
                  v-model="form.name_en"
                  :label="t('ctNameEn')"
                  input-dir="ltr"
                  :maxlength="120"
                /><FormField
                  v-model="form.subtitle_ar"
                  :label="t('ctSubtitleAr')"
                  input-dir="rtl"
                  required
                  :maxlength="200"
                /><FormField
                  v-model="form.subtitle_en"
                  :label="t('ctSubtitleEn')"
                  input-dir="ltr"
                  :maxlength="200"
                /><label class="space-y-2 text-sm"
                  ><span>{{ t('mgBioAr') }}</span
                  ><textarea
                    v-model="form.bio_ar"
                    dir="rtl"
                    required
                    maxlength="3000"
                    class="field-input min-h-32"
                  /></label
                ><label class="space-y-2 text-sm"
                  ><span>{{ t('mgBioEn') }}</span
                  ><textarea
                    v-model="form.bio_en"
                    dir="ltr"
                    maxlength="3000"
                    class="field-input min-h-32"
                  /></label
                ><FormField
                  v-model="form.public_contact_phone"
                  type="tel"
                  :label="t('mgPublicPhone')"
                /><FormField
                  v-model="form.public_contact_email"
                  type="email"
                  :label="t('ctPublicEmail')"
                /><FormField
                  v-model="form.public_address_ar"
                  :label="t('ctAddressAr')"
                  input-dir="rtl"
                /><FormField
                  v-model="form.public_address_en"
                  :label="t('ctAddressEn')"
                  input-dir="ltr"
                /><label class="space-y-2 text-sm"
                  ><span>{{ t('ctBrand') }}</span
                  ><select
                    v-model="form.brand_color"
                    :aria-label="t('ctBrand')"
                    class="field-input"
                  >
                    <option value="indigo">{{ t('ctIndigo') }}</option>
                    <option value="emerald">{{ t('ctEmerald') }}</option>
                  </select></label
                ><label class="space-y-2 text-sm"
                  ><span>{{ t('ctDefault') }}</span
                  ><select
                    v-model="form.default_appearance"
                    :aria-label="t('ctDefault')"
                    class="field-input"
                  >
                    <option value="light">{{ t('ctLight') }}</option>
                    <option value="dark">{{ t('ctDark') }}</option>
                  </select></label
                >
                <p class="text-xs leading-relaxed text-muted-foreground sm:col-span-2">
                  {{ t('ctThemeCopy') }}
                </p>
              </section>
              <section id="site-subjects" class="scroll-mt-56">
                <PublicSubjectsEditor v-model="form.subjects" />
              </section>
              <section id="site-photo" class="panel scroll-mt-56 space-y-4 p-5">
                <label class="block space-y-2 text-sm"
                  ><span>{{ t('ctPhoto') }}</span
                  ><input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="field-input"
                    @change="
                      file = ($event.target as HTMLInputElement).files?.[0] ?? null
                    " /></label
                ><img
                  v-if="settings.photo_url"
                  :src="settings.photo_url"
                  alt=""
                  class="size-24 rounded-2xl object-cover"
                /><label v-if="settings.photo_url" class="flex items-center gap-3 text-sm"
                  ><input v-model="form.remove_photo" type="checkbox" class="size-4" />{{
                    t('ctRemovePhoto')
                  }}</label
                >
              </section>
            </fieldset>
          </form>
        </div>
      </div>
    </div></DashboardLayout
  >
</template>
