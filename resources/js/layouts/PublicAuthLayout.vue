<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ConfigProvider } from 'reka-ui';
import { ArrowLeft, BookOpen, CheckCheck, ShieldCheck } from '@lucide/vue';
import Brand from '@/components/Brand.vue';
import PoweredBy from '@/components/PoweredBy.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import OrbitIllustration from '@/components/OrbitIllustration.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacherIdentity } from '@/types/marketing';
defineProps<{ teacher: PublicTeacherIdentity }>();
const { t, locale, direction } = usePreferences();
</script>
<template>
  <ConfigProvider :dir="direction"
    ><a class="skip-link" href="#main-content">{{ t('skip') }}</a>
    <div class="min-h-dvh bg-card">
      <header
        class="mx-auto flex h-16 max-w-[1360px] items-center justify-between gap-3 px-4 sm:h-20 sm:px-8"
      >
        <Brand />
        <div class="flex items-center gap-1"><LanguageSwitcher /><ThemeSwitcher /></div>
      </header>
      <div
        class="mx-auto grid max-w-[1360px] items-stretch gap-8 px-4 pb-5 sm:px-8 lg:min-h-[calc(100dvh-112px)] lg:grid-cols-[1fr_1fr] lg:gap-16"
      >
        <aside
          class="relative hidden flex-col justify-between overflow-hidden rounded-[2rem] bg-navy p-10 text-white lg:flex xl:p-12"
        >
          <div class="relative z-10">
            <p class="text-xs font-semibold tracking-widest text-[#C6C2FF]">
              {{ t('publicLoginEyebrow') }}
            </p>
            <h2
              class="mt-7 max-w-md text-4xl leading-snug font-semibold tracking-tight xl:text-[2.8rem]"
            >
              {{ t('publicLoginHero') }}
            </h2>
            <p class="mt-5 max-w-sm text-sm leading-[1.9] text-slate-300">
              {{ t('publicLoginHeroCopy') }}
            </p>
          </div>
          <div class="relative my-8 min-h-52">
            <OrbitIllustration class="absolute -end-8 -top-5 w-64 opacity-60" />
            <div class="relative z-10 max-w-[75%] space-y-3 pt-8">
              <div
                v-for="(key, i) in [
                  'publicSampleLesson',
                  'publicSampleTask',
                  'publicSampleFeedback',
                ] as const"
                :key="key"
                class="flex items-center gap-3 rounded-xl border border-white/10 bg-white/[0.06] px-4 py-4"
              >
                <span
                  class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10"
                  ><BookOpen v-if="i === 0" class="size-4" aria-hidden="true" /><CheckCheck
                    v-else
                    class="size-4 text-emerald"
                    aria-hidden="true" /></span
                ><span class="text-xs text-slate-200">{{ t(key) }}</span>
              </div>
            </div>
          </div>
          <p class="relative z-10 flex items-center gap-2 text-xs text-slate-300">
            <ShieldCheck class="size-4 text-emerald" aria-hidden="true" />{{
              t('publicSecureNote')
            }}
          </p>
        </aside>
        <main
          id="main-content"
          tabindex="-1"
          class="page-enter mx-auto flex w-full min-w-0 max-w-[470px] flex-col justify-center py-3 outline-none sm:py-6"
        >
          <div class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 sm:mb-5">
            <Link
              :href="teacher.hasPublicPage ? `/${teacher.slug}` : '/'"
              class="inline-flex min-h-11 w-fit items-center gap-2 rounded-md text-xs text-muted-foreground hover:text-primary-ink"
              ><ArrowLeft class="size-4 rtl:rotate-180" aria-hidden="true" />{{
                t(teacher.hasPublicPage ? 'publicBackTeacher' : 'website')
              }}</Link
            >
            <p class="flex items-center gap-2 text-xs font-semibold text-primary-ink">
              <span class="size-1.5 rounded-full bg-primary" aria-hidden="true" />{{
                teacher.displayName[locale]
              }}
            </p>
          </div>
          <slot />
        </main>
      </div>
      <footer
        class="mx-auto max-w-[1360px] px-5 pb-6 text-center text-xs text-muted-foreground sm:px-8"
      >
        <PoweredBy />
      </footer></div
  ></ConfigProvider>
</template>
