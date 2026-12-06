<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ConfigProvider } from 'reka-ui';
import Brand from '@/components/Brand.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import EmptyState from '@/components/EmptyState.vue';
import { ArrowRight, BookOpen, GraduationCap, Sparkles } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ status: 403 | 404 }>();
const { t, direction } = usePreferences();
function goBack() {
  if (window.history.length > 1) window.history.back();
  else window.location.assign('/');
}
</script>
<template>
  <Head :title="t(status === 404 ? 'authNotFoundTitle' : 'authForbiddenTitle')" />
  <ConfigProvider :dir="direction">
    <div class="min-h-dvh bg-background">
      <header class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-4 sm:px-8">
        <Brand />
        <div class="flex items-center gap-1"><LanguageSwitcher /><ThemeSwitcher /></div>
      </header>
      <main
        v-if="status === 404"
        class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-10 sm:px-8 sm:py-16 lg:grid-cols-2 lg:gap-16"
      >
        <div
          class="relative flex min-h-56 items-center justify-center overflow-hidden rounded-[2rem] border border-border bg-card p-8 sm:min-h-80"
          aria-hidden="true"
        >
          <div class="absolute size-64 rounded-full border border-primary/15 bg-primary/5"></div>
          <div class="absolute size-44 rounded-full border border-dashed border-primary/25"></div>
          <span
            class="relative text-[7rem] font-bold leading-none tracking-tighter text-primary sm:text-[10rem]"
            dir="ltr"
            >404</span
          >
          <span class="absolute start-6 top-6 rounded-2xl bg-primary/10 p-3 text-primary"
            ><BookOpen class="size-6"
          /></span>
          <span
            class="absolute end-6 bottom-6 rounded-2xl bg-emerald-500/10 p-3 text-emerald-600 dark:text-emerald-400"
            ><Sparkles class="size-6"
          /></span>
        </div>
        <div>
          <p class="mb-4 text-xs font-bold tracking-widest text-primary-ink">
            {{ t('errorEyebrow') }}
          </p>
          <h1 class="text-3xl font-bold leading-relaxed text-foreground sm:text-4xl">
            {{ t('errorTitle') }}
          </h1>
          <p class="mt-4 leading-8 text-muted-foreground">{{ t('errorCopy') }}</p>
          <div class="mt-7 flex flex-wrap gap-3">
            <Button as-child
              ><Link href="/">{{ t('errorHome') }}</Link></Button
            >
            <Button variant="outline" @click="goBack"
              ><ArrowRight class="size-4 rtl:rotate-180" />{{ t('errorBack') }}</Button
            >
          </div>
          <p class="mt-5 text-sm leading-7 text-muted-foreground">{{ t('errorHint') }}</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:col-span-2">
          <article class="rounded-2xl border border-border bg-card p-5 sm:p-6">
            <GraduationCap class="mb-3 size-5 text-primary" />
            <h2 class="font-semibold">{{ t('errorStudent') }}</h2>
            <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ t('errorStudentCopy') }}</p>
          </article>
          <article class="rounded-2xl border border-border bg-card p-5 sm:p-6">
            <BookOpen class="mb-3 size-5 text-primary" />
            <h2 class="font-semibold">{{ t('errorTeacher') }}</h2>
            <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ t('errorTeacherCopy') }}</p>
          </article>
        </div>
      </main>
      <main v-else class="mx-auto max-w-xl px-4 py-16 sm:py-24">
        <p class="text-center text-sm font-semibold text-primary-ink">{{ status }}</p>
        <EmptyState
          heading="h1"
          :title="t('authForbiddenTitle')"
          :description="t('authForbiddenCopy')"
        >
          <Button as-child
            ><Link href="/">{{ t('website') }}</Link></Button
          >
        </EmptyState>
      </main>
    </div>
  </ConfigProvider>
</template>
