<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ConfigProvider } from 'reka-ui';
import { ArrowUpRight, ArrowUp, ShieldCheck } from '@lucide/vue';
import Brand from '@/components/Brand.vue';
import PoweredBy from '@/components/PoweredBy.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import ThemeSwitcher from '@/components/ThemeSwitcher.vue';
import MarketingMobileNav from '@/components/marketing/MarketingMobileNav.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { PublicTeacher, PublicSiteSettings } from '@/types/marketing';
const props = withDefaults(
  defineProps<{
    demoEnabled?: boolean;
    teacher?: PublicTeacher | null;
    loginHref?: string;
    site?: PublicSiteSettings;
  }>(),
  { demoEnabled: false, teacher: null, loginHref: '', site: undefined },
);
const { t, direction, locale, publicDefault } = usePreferences();
watch(
  () => props.teacher?.defaultAppearance ?? props.site?.defaultAppearance ?? 'light',
  (value) => publicDefault(value),
  { immediate: true },
);
onBeforeUnmount(() => publicDefault('light'));
const publicContact = computed(() => props.teacher ?? props.site);
const base = computed(() => (props.teacher ? `/${props.teacher.slug}` : '/'));
const links = computed(() => [
  {
    label: t(props.teacher ? 'publicMeet' : 'publicExperience'),
    href: `${base.value}#${props.teacher ? 'about' : 'experience'}`,
  },
  { label: t('publicHow'), href: `${base.value}#how-it-works` },
  { label: t('publicFaq'), href: `${base.value}#faq` },
  { label: t('publicContact'), href: `${base.value}#contact` },
]);
</script>
<template>
  <ConfigProvider :dir="direction"
    ><a class="skip-link" href="#main-content">{{ t('skip') }}</a>
    <div
      id="top"
      :data-accent="teacher?.brandColor ?? site?.brandColor ?? 'indigo'"
      class="public-branding min-h-dvh bg-card"
    >
      <header class="sticky top-0 z-30 border-b border-border/70 bg-card/95 backdrop-blur-md">
        <div
          class="mx-auto flex h-20 max-w-[1200px] items-center justify-between gap-2 px-4 sm:px-8"
        >
          <Brand :display-name="site?.name[locale]" />
          <nav
            class="hidden items-center gap-6 text-sm text-muted-foreground lg:flex"
            :aria-label="t('navigation')"
          >
            <a
              v-for="link in links"
              :key="link.href"
              :href="link.href"
              class="flex min-h-11 items-center rounded-md hover:text-primary-ink"
              >{{ link.label }}</a
            >
          </nav>
          <div class="flex shrink-0 items-center gap-0.5 sm:gap-1">
            <LanguageSwitcher /><ThemeSwitcher /><Button
              v-if="loginHref"
              as-child
              class="ms-3 hidden lg:inline-flex"
              ><Link :href="loginHref"
                >{{ t('publicLogin')
                }}<ArrowUpRight class="size-4 rtl:-rotate-90" aria-hidden="true" /></Link></Button
            ><MarketingMobileNav :links="links" :login-href="loginHref" />
          </div>
        </div>
      </header>
      <main id="main-content" tabindex="-1" class="outline-none"><slot /></main>
      <footer class="border-t bg-background/70">
        <div
          class="mx-auto grid max-w-[1200px] gap-9 px-5 py-12 sm:grid-cols-2 sm:px-8 lg:grid-cols-[1.5fr_1fr_1fr]"
        >
          <div>
            <Brand :display-name="site?.name[locale]" />
            <p class="mt-5 max-w-xs text-sm leading-relaxed text-muted-foreground">
              {{ site?.bio[locale] || t('publicFooterCopy') }}
            </p>
            <p class="mt-4 flex items-center gap-2 text-xs text-success">
              <ShieldCheck class="size-4" aria-hidden="true" />{{ t('privateByDesign') }}
            </p>
          </div>
          <nav :aria-label="t('publicFooterExplore')">
            <h2 class="mb-4 text-xs font-semibold">{{ t('publicFooterExplore') }}</h2>
            <a
              v-for="link in links.slice(0, 3)"
              :key="link.href"
              :href="link.href"
              class="flex min-h-11 items-center text-sm text-muted-foreground hover:text-primary-ink"
              >{{ link.label }}</a
            ><Link
              v-if="demoEnabled"
              view-transition
              preserve-scroll
              href="/demo/components"
              class="flex min-h-11 items-center text-sm text-muted-foreground hover:text-primary-ink"
              >{{ t('publicDemoLibrary') }}</Link
            >
          </nav>
          <div>
            <h2 class="mb-4 text-xs font-semibold">{{ t('publicFooterSupport') }}</h2>
            <a :href="`${base}#contact`" class="text-link text-sm"
              >{{ t('publicContact')
              }}<ArrowUpRight class="size-4 rtl:-rotate-90" aria-hidden="true" /></a
            ><Link
              v-if="loginHref"
              :href="loginHref"
              class="flex min-h-11 items-center text-sm text-muted-foreground hover:text-primary-ink"
              >{{ t('publicLogin') }}</Link
            >
            <p class="mt-3 max-w-xs text-xs leading-relaxed text-muted-foreground">
              {{ t('publicFooterNote') }}
            </p>
            <a
              v-if="publicContact?.contactPhone"
              :href="`tel:${publicContact.contactPhone}`"
              class="mt-3 flex min-h-11 items-center text-sm text-primary-ink"
              dir="ltr"
              >{{ publicContact.contactPhone }}</a
            >
            <a
              v-if="publicContact?.contactEmail"
              :href="`mailto:${publicContact.contactEmail}`"
              class="flex min-h-11 items-center break-all text-sm text-primary-ink"
              dir="ltr"
              >{{ publicContact.contactEmail }}</a
            >
            <p v-if="publicContact?.address?.[locale]" class="mt-2 text-sm text-muted-foreground">
              {{ publicContact.address[locale] }}
            </p>
          </div>
        </div>
        <div
          class="mx-auto flex max-w-[1200px] items-center justify-between gap-4 border-t px-5 py-5 text-xs text-muted-foreground sm:px-8"
        >
          <PoweredBy />
          <a
            href="#top"
            class="flex min-h-11 shrink-0 items-center gap-2 rounded-md hover:text-primary-ink"
            >{{ t('publicBackTop') }}<ArrowUp class="size-3.5" aria-hidden="true"
          /></a>
        </div>
      </footer></div
  ></ConfigProvider>
</template>
