<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { StudentCredentials } from '@/types/students';
defineProps<{ credentials: StudentCredentials[] }>();
const { t } = usePreferences();
const copied = ref<number | null>(null);
async function copy(c: StudentCredentials, index: number) {
  try {
    await navigator.clipboard.writeText(
      [c.name, c.username, c.mobile, c.password, new URL(c.login_url, location.origin).href]
        .filter(Boolean)
        .join('\n'),
    );
    copied.value = index;
  } catch {
    copied.value = null;
  }
}
</script>
<template>
  <div class="space-y-5">
    <div>
      <h2 class="text-xl font-semibold">{{ t('stCredentials') }}</h2>
      <p class="mt-2 text-sm text-muted-foreground">{{ t('stCredentialsCopy') }}</p>
    </div>
    <article
      v-for="(credential, index) in credentials"
      :key="credential.username"
      class="space-y-3 rounded-2xl border bg-background p-4"
    >
      <h3 class="font-semibold">{{ credential.name }}</h3>
      <dl class="space-y-2 text-sm">
        <div v-if="credential.mobile">
          <dt class="text-muted-foreground">{{ t('wsPhone') }}</dt>
          <dd dir="ltr" class="text-start">{{ credential.mobile }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">{{ t('authUsername') }}</dt>
          <dd dir="ltr" class="break-all text-start">{{ credential.username }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">{{ t('mgPassword') }}</dt>
          <dd dir="ltr" class="break-all font-mono text-start">{{ credential.password }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">{{ t('mgLogin') }}</dt>
          <dd dir="ltr" class="break-all text-start">{{ credential.login_url }}</dd>
        </div>
      </dl>
      <div class="flex flex-wrap gap-2">
        <Button @click="copy(credential, index)">{{
          t(copied === index ? 'stCopied' : 'stCopy')
        }}</Button
        ><a
          :href="`https://wa.me/${(credential.mobile ?? '').replace(/\D/g, '')}`"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex min-h-10 items-center rounded-xl border px-3 text-sm"
          >{{ t('stWhatsapp') }}</a
        >
      </div>
      <p class="text-xs leading-relaxed text-muted-foreground">{{ t('stWhatsappCopy') }}</p>
    </article>
  </div>
</template>
