<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import SectionHeading from './SectionHeading.vue';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(defineProps<{ teacher?: boolean }>(), { teacher: false });
const { t } = usePreferences();
const items = [
  { q: 'publicQ1', a: 'publicA1' },
  { q: 'publicQ2', a: 'publicA2' },
  { q: 'publicQ3', a: 'publicA3' },
  { q: 'publicQ4', a: 'publicA4' },
  { q: 'publicQ5', a: 'publicA5' },
] as const;
</script>
<template>
  <section id="faq" tabindex="-1" class="border-t bg-background/65 outline-none">
    <div
      class="mx-auto grid max-w-[1200px] gap-9 px-5 py-16 sm:px-8 sm:py-20 lg:grid-cols-[0.8fr_1.2fr] lg:gap-20"
    >
      <SectionHeading
        :eyebrow="t('publicFaq')"
        :title="t('publicFaqTitle')"
        :description="t('publicFaqCopy')"
      />
      <div class="divide-y rounded-2xl border bg-card px-5 sm:px-7">
        <details
          v-for="item in items.filter((_, i) => teacher || i !== 4)"
          :key="item.q"
          class="group py-1"
        >
          <summary
            class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-5 rounded-lg py-4 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden"
          >
            {{ t(item.q)
            }}<ChevronDown
              class="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180 motion-reduce:transition-none"
              aria-hidden="true"
            />
          </summary>
          <p class="pb-6 pe-5 text-sm leading-relaxed text-muted-foreground">{{ t(item.a) }}</p>
        </details>
      </div>
    </div>
  </section>
</template>
