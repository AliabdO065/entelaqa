<script setup lang="ts">
import {
  ArrowDown,
  ArrowUpRight,
  ArrowUp,
  Sparkles,
  Heart,
  Trophy,
  Gamepad2,
  Palette,
} from '@lucide/vue';
import { ConfigProvider } from 'reka-ui';
import { Head } from '@inertiajs/vue3';
import { watch, onBeforeUnmount } from 'vue';
import WhatsAppLink from '@/components/WhatsAppLink.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { PortfolioData } from '@/types/portfolio';
const props = defineProps<{ profile: PortfolioData; contactPhone?: string | null }>();
const { t, locale, direction, number, publicDefault } = usePreferences();
const interestIcons = { hobby: Heart, sport: Trophy, game: Gamepad2, talent: Palette };
const interestLabels = {
  hobby: 'uxHobby',
  sport: 'uxSport',
  game: 'uxGame',
  talent: 'uxTalent',
} as const;
watch(() => props.profile.defaultAppearance ?? 'light', publicDefault, { immediate: true });
onBeforeUnmount(() => publicDefault('light'));
</script>
<template>
  <Head><link head-key="icon" rel="icon" :href="profile.imageUrl ?? '/workspace-icon.svg'" /></Head>
  <ConfigProvider :dir="direction"
    ><div
      id="portfolio-top"
      :data-accent="profile.accent ?? 'indigo'"
      class="public-branding min-h-dvh overflow-clip bg-background text-foreground"
      :class="profile.kind === 'student' ? 'student-portfolio' : ''"
    >
      <a href="#portfolio-main" class="skip-link">{{ t('skip') }}</a>
      <header class="sticky top-0 z-30 border-b border-border/60 bg-background/90 backdrop-blur-xl">
        <div
          class="mx-auto flex h-20 max-w-[1320px] items-center justify-between gap-3 px-5 sm:px-10"
        >
          <a href="#portfolio-top" class="flex min-w-0 items-center gap-3 rounded-xl font-semibold"
            ><img
              v-if="profile.imageUrl && profile.brandMode !== 'text'"
              :src="profile.imageUrl"
              alt=""
              class="size-11 shrink-0 border bg-card"
              :class="
                profile.brandMode === 'logo'
                  ? 'rounded-xl object-contain p-1'
                  : 'rounded-full object-cover'
              "
            /><span
              v-else
              class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary text-xs text-white"
              >{{ (profile.brandLabel || profile.name[locale]).slice(0, 3) }}</span
            ><span class="max-w-36 truncate text-sm sm:max-w-64 sm:text-base"
              >{{ profile.brandLabel || profile.name[locale]
              }}<span class="text-primary">.</span></span
            ></a
          >
          <nav
            class="hidden items-center gap-5 text-sm text-muted-foreground xl:flex"
            :aria-label="t('navigation')"
          >
            <a v-if="profile.team?.length" href="#portfolio-team" class="hover:text-primary-ink">{{
              t('xpTeam')
            }}</a>
            <a v-if="profile.bio[locale]" href="#portfolio-about" class="hover:text-primary-ink">{{
              t('pfAbout')
            }}</a
            ><a
              v-if="profile.skills.length"
              href="#portfolio-skills"
              class="hover:text-primary-ink"
              >{{ t('pfSkills') }}</a
            ><a
              v-if="profile.services.length"
              href="#portfolio-services"
              class="hover:text-primary-ink"
              >{{ t(profile.kind === 'student' ? 'uxStudentWork' : 'pfServices') }}</a
            >
            <a v-if="$slots.contact" href="#contact" class="hover:text-primary-ink">{{
              t('publicContact')
            }}</a>
            <a
              v-if="profile.interests?.length"
              href="#portfolio-interests"
              class="hover:text-primary-ink"
              >{{ t('uxInterests') }}</a
            >
          </nav>
          <div class="flex shrink-0 items-center">
            <WhatsAppLink
              v-if="profile.kind === 'teacher'"
              :phone="contactPhone"
            /><LanguageSwitcher /><ThemeSwitcher />
          </div>
        </div>
      </header>
      <main id="portfolio-main" tabindex="-1" class="outline-none">
        <section
          class="pf-hero relative mx-auto grid max-w-[1320px] items-center gap-14 px-5 pt-14 pb-16 sm:px-10 sm:pt-24 lg:min-h-[740px] lg:grid-cols-[1.15fr_0.85fr] lg:gap-20"
        >
          <div class="pf-enter relative z-10">
            <p
              class="mb-7 inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary-soft/50 px-4 py-2 text-xs font-semibold text-primary-ink"
            >
              <span class="size-1.5 rounded-full bg-emerald-500" />{{
                t(profile.kind === 'teacher' ? 'pfTeacher' : 'pfStudent')
              }}
            </p>
            <p class="mb-3 text-lg text-muted-foreground">{{ t('pfHello') }}</p>
            <h1
              class="max-w-3xl text-[clamp(2.8rem,6.8vw,6rem)] leading-[1.23] font-semibold tracking-tight break-words"
            >
              {{ profile.name[locale] }}<span class="text-primary">.</span>
            </h1>
            <p
              class="mt-6 max-w-xl text-xl leading-relaxed font-medium text-muted-foreground sm:text-2xl"
            >
              {{ profile.headline[locale] }}
            </p>
            <div
              v-if="profile.kind === 'student' && profile.interests?.length"
              class="mt-6 flex flex-wrap gap-2"
            >
              <span
                v-for="(interest, index) in profile.interests.slice(0, 3)"
                :key="index"
                class="inline-flex items-center gap-2 rounded-full border bg-card/80 px-3 py-2 text-xs text-muted-foreground"
                ><component
                  :is="interestIcons[interest.category]"
                  class="size-3.5 text-primary"
                  aria-hidden="true"
                />{{ interest.name[locale] }}</span
              >
            </div>
            <a
              v-if="
                $slots.contact &&
                (profile.bio[locale] || profile.skills.length || profile.services.length)
              "
              href="#contact"
              class="mt-7 me-4 inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary-ink"
              >{{ t('publicContact') }}<ArrowUpRight class="size-4 rtl:-rotate-90"
            /></a>
            <a
              :href="
                profile.bio[locale]
                  ? '#portfolio-about'
                  : profile.skills.length
                    ? '#portfolio-skills'
                    : profile.services.length
                      ? '#portfolio-services'
                      : '#contact'
              "
              class="mt-9 inline-flex min-h-12 items-center gap-4 rounded-full bg-foreground py-3 ps-6 pe-3 text-sm font-medium text-background transition-transform hover:-translate-y-1 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
              >{{
                t(
                  profile.bio[locale] || profile.skills.length || profile.services.length
                    ? 'pfExplore'
                    : 'publicContact',
                )
              }}<span class="grid size-8 place-items-center rounded-full bg-background/15"
                ><ArrowDown class="size-4" /></span
            ></a>
          </div>
          <div
            class="pf-enter pf-delay relative isolate mx-auto w-full max-w-[450px] px-5 pb-6 sm:px-8 lg:pt-7"
          >
            <div
              aria-hidden="true"
              class="pf-orbit pointer-events-none absolute inset-0 -rotate-6 rounded-[3.5rem] border border-primary/25"
            />
            <div
              aria-hidden="true"
              class="pf-float absolute -top-5 end-0 z-10 grid size-16 place-items-center rounded-2xl border bg-card shadow-lg"
            >
              <Sparkles class="size-7 text-primary" />
            </div>
            <div
              class="pf-portrait relative aspect-square overflow-hidden rounded-[2.5rem] border border-border/70 bg-card shadow-[0_24px_80px_-30px_rgba(101,92,246,0.35)] lg:aspect-[4/5]"
            >
              <img
                v-if="profile.imageUrl && profile.brandMode !== 'text'"
                :src="profile.imageUrl"
                :alt="profile.name[locale]"
                class="size-full"
                :class="profile.brandMode === 'logo' ? 'object-contain p-12' : 'object-cover'"
                fetchpriority="high"
              />
              <div v-else class="pf-monogram grid size-full place-items-center overflow-hidden">
                <span
                  class="relative z-10 max-w-full px-6 text-center text-[clamp(3rem,7vw,6rem)] leading-tight font-semibold tracking-tighter break-words text-primary-ink"
                  >{{
                    profile.brandLabel || profile.name[locale].split(' ').slice(0, 2).join(' ')
                  }}</span
                >
              </div>
              <div
                class="absolute inset-x-4 bottom-4 flex items-center justify-between gap-3 rounded-2xl border border-white/20 bg-background/90 p-4 backdrop-blur-xl"
              >
                <div class="min-w-0">
                  <p class="truncate text-sm font-semibold">{{ profile.name[locale] }}</p>
                  <p class="mt-1 truncate text-xs text-muted-foreground">
                    {{ profile.headline[locale] }}
                  </p>
                </div>
                <ArrowUpRight class="size-5 shrink-0 text-primary rtl:-rotate-90" />
              </div>
            </div>
            <span
              aria-hidden="true"
              class="pf-float absolute start-0 bottom-12 size-9 rounded-full bg-emerald-500"
            />
          </div>
        </section>
        <div
          v-if="profile.skills.length"
          aria-hidden="true"
          class="overflow-hidden border-y bg-card"
        >
          <div
            class="mx-auto flex max-w-[1320px] flex-wrap items-center justify-center gap-x-8 gap-y-3 px-5 py-5 text-xs font-medium text-muted-foreground"
          >
            <template v-for="skill in profile.skills.slice(0, 6)" :key="skill.en"
              ><span>{{ skill[locale] }}</span
              ><span class="text-primary">✦</span></template
            >
          </div>
        </div>
        <section
          v-if="profile.bio[locale]"
          id="portfolio-about"
          class="mx-auto grid max-w-[1320px] scroll-mt-24 gap-8 px-5 py-20 sm:px-10 sm:py-28 md:grid-cols-[0.6fr_1.4fr] md:gap-20"
        >
          <div>
            <p class="pf-kicker">01 / {{ t('pfAbout') }}</p>
            <h2 class="mt-5 text-3xl leading-relaxed font-semibold sm:text-4xl">
              {{ profile.name[locale] }}<span class="text-primary">.</span>
            </h2>
          </div>
          <p
            class="whitespace-pre-wrap text-lg leading-[2] break-words text-muted-foreground sm:text-xl"
          >
            {{ profile.bio[locale] }}
          </p>
        </section>
        <section
          v-if="profile.skills.length"
          id="portfolio-skills"
          class="scroll-mt-24 border-y bg-card/60"
        >
          <div class="mx-auto max-w-[1320px] px-5 py-20 sm:px-10">
            <p class="pf-kicker">02 / {{ t('pfSkills') }}</p>
            <h2 class="mt-4 text-3xl font-semibold sm:text-5xl">
              {{ t('pfSkills') }}<span class="text-primary">.</span>
            </h2>
            <div class="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              <div
                v-for="(skill, i) in profile.skills"
                :key="skill.en"
                class="group flex min-h-24 items-center gap-5 rounded-2xl border bg-background p-6 transition duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-lg"
              >
                <span class="numeric-value text-xs text-primary-ink">{{ number(i + 1) }}</span
                ><span class="min-w-0 flex-1 font-medium break-words">{{ skill[locale] }}</span
                ><ArrowUpRight class="size-5 text-muted-foreground rtl:-rotate-90" />
              </div>
            </div>
          </div>
        </section>
        <section
          v-if="profile.services.length"
          id="portfolio-services"
          class="mx-auto max-w-[1320px] scroll-mt-24 px-5 py-20 sm:px-10 sm:py-28"
        >
          <p class="pf-kicker">
            03 / {{ t(profile.kind === 'student' ? 'uxStudentWork' : 'pfServices') }}
          </p>
          <h2 class="mt-4 text-3xl font-semibold sm:text-5xl">
            {{ t(profile.kind === 'student' ? 'uxStudentWork' : 'pfServices')
            }}<span class="text-primary">.</span>
          </h2>
          <div class="mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            <article
              v-for="(service, i) in profile.services"
              :key="i"
              class="rounded-[1.75rem] border bg-card p-7 transition duration-300 hover:-translate-y-1 hover:border-primary/40 hover:shadow-xl sm:p-8"
            >
              <div class="mb-10 flex items-center justify-between">
                <span class="numeric-value text-4xl font-light text-primary/35">{{
                  number(i + 1)
                }}</span
                ><span
                  class="grid size-10 place-items-center rounded-full bg-primary-soft text-primary-ink"
                  ><ArrowUpRight class="size-5 rtl:-rotate-90"
                /></span>
              </div>
              <h3 class="text-xl leading-relaxed font-semibold break-words">
                {{ service.title[locale] }}
              </h3>
              <p
                class="mt-4 whitespace-pre-wrap text-sm leading-[1.9] break-words text-muted-foreground"
              >
                {{ service.description[locale] }}
              </p>
            </article>
          </div>
        </section>
        <section
          v-if="profile.interests?.length"
          id="portfolio-interests"
          class="scroll-mt-24 border-t bg-primary/5"
        >
          <div class="mx-auto max-w-[1320px] px-5 py-16 sm:px-10 sm:py-24">
            <p class="pf-kicker">{{ t('pfStudent') }}</p>
            <h2 class="mt-4 text-3xl font-semibold sm:text-5xl">{{ t('uxInterests') }}</h2>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <article
                v-for="(interest, index) in profile.interests"
                :key="index"
                class="rounded-[1.5rem] border bg-card p-6 transition-transform duration-200 hover:-translate-y-1 motion-reduce:transform-none"
              >
                <span
                  class="mb-6 grid size-12 place-items-center rounded-2xl bg-primary-soft text-primary-ink"
                  ><component
                    :is="interestIcons[interest.category]"
                    class="size-5"
                    aria-hidden="true"
                /></span>
                <p class="text-xs text-muted-foreground">
                  {{ t(interestLabels[interest.category]) }}
                </p>
                <h3 class="mt-2 break-words text-lg font-semibold">{{ interest.name[locale] }}</h3>
              </article>
            </div>
          </div>
        </section>
        <section
          v-if="profile.team?.length"
          id="portfolio-team"
          class="scroll-mt-24 border-t bg-card/50"
        >
          <div class="mx-auto max-w-[1320px] px-5 py-20 sm:px-10 sm:py-28">
            <p class="pf-kicker">{{ t('xpTeamCopy') }}</p>
            <h2 class="mt-4 text-3xl font-semibold sm:text-5xl">{{ t('xpTeam') }}</h2>
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
              <article
                v-for="(member, i) in profile.team"
                :key="i"
                class="group overflow-hidden rounded-[1.75rem] border border-border bg-background transition-shadow hover:shadow-lg"
              >
                <div class="aspect-[4/4.5] overflow-hidden bg-primary/5">
                  <img
                    v-if="member.imageUrl"
                    :src="member.imageUrl"
                    :alt="member.name"
                    loading="lazy"
                    decoding="async"
                    class="size-full object-cover transition-transform duration-500 motion-safe:group-hover:scale-105"
                  />
                  <div
                    v-else
                    class="grid size-full place-items-center text-6xl font-semibold text-primary/30"
                  >
                    {{ member.name.slice(0, 1) }}
                  </div>
                </div>
                <div class="p-5">
                  <h3 class="break-words text-lg font-semibold">{{ member.name }}</h3>
                  <p class="mt-2 break-words text-sm leading-7 text-muted-foreground">
                    {{ member.role }}
                  </p>
                </div>
              </article>
            </div>
          </div>
        </section>
        <slot name="contact" />
      </main>
      <footer class="border-t">
        <div
          class="mx-auto flex max-w-[1320px] flex-wrap items-center justify-between gap-5 px-5 py-8 text-xs text-muted-foreground sm:px-10"
        >
          <a href="/" class="hover:text-primary-ink">{{ t('pfBuilt') }}</a>
          <div class="flex flex-wrap items-center gap-5">
            <WhatsAppLink v-if="profile.kind === 'teacher'" :phone="contactPhone" show-number />
            <a :href="profile.loginUrl" class="hover:text-primary-ink">{{ t('publicLogin') }}</a
            ><a
              href="#portfolio-top"
              class="grid size-10 place-items-center rounded-full border"
              :aria-label="t('pfExplore')"
              ><ArrowUp class="size-4"
            /></a>
          </div>
        </div>
      </footer>
      <WhatsAppLink
        v-if="profile.kind === 'teacher'"
        :phone="contactPhone"
        class="fixed start-4 bottom-5 z-30 shadow-lg sm:start-6"
      /></div
  ></ConfigProvider>
</template>
<style scoped>
.student-portfolio .pf-hero {
  background: radial-gradient(
    ellipse at 85% 15%,
    color-mix(in srgb, var(--primary) 9%, transparent),
    transparent 60%
  );
}
.student-portfolio h1 {
  font-size: clamp(2.6rem, 6vw, 5rem);
}

.pf-hero::before {
  content: '';
  position: absolute;
  inset: 8% 0 5%;
  pointer-events: none;
  z-index: 0;
  background: radial-gradient(
    ellipse at 15% 20%,
    color-mix(in srgb, var(--primary) 8%, transparent),
    transparent 55%
  );
}
.pf-monogram {
  background:
    radial-gradient(
      ellipse at 25% 25%,
      color-mix(in srgb, var(--primary) 18%, transparent),
      transparent 65%
    ),
    linear-gradient(135deg, var(--card), var(--background));
}
.pf-monogram::before {
  content: '';
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, var(--primary) 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, var(--primary) 8%, transparent) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(black, transparent);
}
.pf-kicker {
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  color: var(--primary-ink);
}
@media (prefers-reduced-motion: no-preference) {
  .pf-enter {
    animation: pf-enter 0.85s cubic-bezier(0.2, 0.7, 0.2, 1) both;
  }
  .pf-delay {
    animation-delay: 0.14s;
  }
  .pf-float {
    animation: pf-float 6s ease-in-out infinite;
  }
  .pf-orbit {
    animation: pf-orbit 9s ease-in-out infinite;
  }
}
@keyframes pf-enter {
  from {
    opacity: 0;
    transform: translateY(24px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
@keyframes pf-float {
  50% {
    transform: translateY(-10px) rotate(4deg);
  }
}
@keyframes pf-orbit {
  50% {
    transform: rotate(3deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  * {
    scroll-behavior: auto !important;
    transition: none !important;
  }
}
</style>
