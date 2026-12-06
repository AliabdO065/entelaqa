<script setup lang="ts">
import { dateFormatter } from '@/lib/datePresentation';
import { Head, Link } from '@inertiajs/vue3';
import { ConfigProvider } from 'reka-ui';
import Brand from '@/components/Brand.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
import type { PublicTeacherIdentity } from '@/types/marketing';
import type { IdentityRecord, PrivateRecord, PrivatePaginator } from '@/types/identity';
defineProps<{
  titleKey: TranslationKey;
  teacher: PublicTeacherIdentity;
  logoutUrl: string;
  passwordUrl: string;
  studentBase: string | null;
  student?: IdentityRecord;
  students?: PrivatePaginator;
  tenants?: PrivatePaginator;
  records?: PrivateRecord[];
}>();
const { t, locale, direction } = usePreferences();
</script>
<template>
  <Head :title="t(titleKey)" />
  <ConfigProvider :dir="direction">
    <div class="min-h-dvh bg-background">
      <a class="skip-link" href="#main-content">{{ t('skip') }}</a>
      <header class="border-b bg-card">
        <div
          class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-8"
        >
          <Brand />
          <div class="flex items-center gap-1">
            <LanguageSwitcher /><ThemeSwitcher /><Button as-child variant="outline"
              ><Link :href="logoutUrl" method="post" as="button">{{
                t('authLogout')
              }}</Link></Button
            >
          </div>
        </div>
      </header>
      <main
        id="main-content"
        tabindex="-1"
        class="mx-auto max-w-6xl space-y-6 px-4 py-8 outline-none sm:px-8 sm:py-12"
      >
        <PageHeader
          :eyebrow="teacher.displayName[locale]"
          :title="student?.name[locale] ?? t(titleKey)"
          ><Button as-child variant="outline"
            ><Link :href="passwordUrl">{{ t('authPasswordTitle') }}</Link></Button
          ></PageHeader
        >
        <nav v-if="studentBase" class="flex flex-wrap gap-2" :aria-label="t('authStudent')">
          <Button
            v-for="section in ['grades', 'attendance', 'tasks', 'exams'] as const"
            :key="section"
            as-child
            variant="outline"
            ><Link view-transition preserve-scroll :href="`${studentBase}/${section}`">{{
              t(section)
            }}</Link></Button
          >
        </nav>
        <section class="overflow-hidden rounded-2xl border bg-card">
          <template v-if="(students ?? tenants)?.data.length">
            <Link
              v-for="entry in (students ?? tenants)?.data"
              :key="entry.id"
              :href="entry.url ?? '#'"
              class="block border-b px-5 py-4 font-medium last:border-0 hover:bg-primary-soft"
              >{{ entry.name[locale] }}</Link
            >
            <nav class="flex gap-4 p-4" :aria-label="t('students')">
              <Link
                v-if="(students ?? tenants)?.prev_page_url"
                view-transition
                preserve-scroll
                :href="(students ?? tenants)!.prev_page_url!"
                class="text-link"
                >{{ t('previous') }}</Link
              ><Link
                v-if="(students ?? tenants)?.next_page_url"
                view-transition
                preserve-scroll
                :href="(students ?? tenants)!.next_page_url!"
                class="text-link"
                >{{ t('next') }}</Link
              >
            </nav>
          </template>
          <ul v-else-if="records?.length" class="divide-y">
            <li
              v-for="record in records"
              :key="record.id"
              class="flex flex-wrap items-center justify-between gap-3 p-5"
            >
              <span>{{ record.title[locale] }}</span
              ><span v-if="record.status" class="font-medium">{{ t(record.status) }}</span
              ><span v-if="record.value" class="font-semibold" dir="auto">{{ record.value }}</span
              ><time
                v-if="record.date"
                :datetime="record.date"
                class="text-xs text-muted-foreground"
                >{{
                  dateFormatter(locale === 'ar' ? 'ar-EG' : 'en-GB').format(new Date(record.date))
                }}</time
              >
            </li>
          </ul>
          <EmptyState v-else :title="t('authEmpty')" :description="t('authEmptyCopy')" />
        </section>
      </main>
    </div>
  </ConfigProvider>
</template>
