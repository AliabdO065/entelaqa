<script setup lang="ts">
import { MessageCircle, ShieldCheck } from '@lucide/vue';
import InquiryForm from './InquiryForm.vue';
import SectionHeading from './SectionHeading.vue';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(
  defineProps<{ contextLabel?: string; teacher?: boolean; action: string; token: string }>(),
  {
    contextLabel: '',
    teacher: false,
  },
);
const { t } = usePreferences();
</script>
<template>
  <section
    aria-labelledby="contact-title"
    class="mx-auto max-w-[1200px] px-4 py-10 sm:px-8 sm:py-16 lg:py-20"
  >
    <div class="grid items-start gap-9 lg:grid-cols-[0.85fr_1.15fr] lg:gap-16">
      <div class="hidden lg:sticky lg:top-28 lg:block">
        <span
          class="mb-6 flex size-12 items-center justify-center rounded-2xl bg-primary-soft text-primary-ink"
          ><MessageCircle class="size-6" aria-hidden="true" /></span
        ><SectionHeading
          :eyebrow="t('publicContactEyebrow')"
          :title="t('publicContactTitle')"
          :description="t(teacher ? 'publicContactTeacherCopy' : 'publicContactCopy')"
        />
        <div class="mt-7 flex items-start gap-3 border-t pt-6 text-sm text-muted-foreground">
          <ShieldCheck class="mt-1 size-5 shrink-0 text-success" aria-hidden="true" />
          <p class="leading-relaxed">{{ t('publicFooterNote') }}</p>
        </div>
      </div>
      <InquiryForm :context-label="contextLabel || t('brand')" :action="action" :token="token" />
    </div>
  </section>
</template>
