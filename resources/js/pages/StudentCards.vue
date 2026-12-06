<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import StudentQr from '@/components/management/StudentQr.vue';
import ServerPagination from '@/components/management/ServerPagination.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
import type { StudentCardData } from '@/types/attendance';
import type { ManagementContext, ServerPage } from '@/types/management';
const props = defineProps<{
  cards: StudentCardData[];
  staff: boolean;
  rotateUrl: string | null;
  canRotate: boolean;
  pagination: ServerPage<{ id: number }> | null;
  management: ManagementContext;
}>();
const { t, locale } = usePreferences();
const confirm = ref(false),
  busy = ref(false),
  error = ref('');
const layout = computed(() => (props.staff ? DashboardLayout : StudentLayout));
function print() {
  window.print();
}
async function rotate() {
  if (!props.rotateUrl) return;
  busy.value = true;
  error.value = '';
  const body = new FormData();
  body.append('confirmed', '1');
  try {
    const result = await submitManagement(props.rotateUrl, body);
    if (result.ok) router.reload();
    else error.value = t('atError');
  } catch {
    error.value = t('atError');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <Head :title="t('atCard')" /><component
    :is="layout"
    :admin="management.admin"
    active="students"
    :title="t('atCard')"
    ><div class="print-document space-y-6">
      <div class="print-hide">
        <PageHeader :title="t('atCard')" :description="t('atCardNotice')"
          ><div class="flex flex-wrap gap-2">
            <Button variant="outline" @click="print">{{ t('atPrint') }}</Button
            ><Button v-if="canRotate" :disabled="busy" variant="outline" @click="confirm = true">{{
              t('atReplace')
            }}</Button>
          </div></PageHeader
        >
        <p class="mt-4 rounded-xl bg-primary-soft p-4 text-sm leading-relaxed text-primary-ink">
          {{ t('atWarning') }}
        </p>
        <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
      </div>
      <div class="grid gap-5 sm:grid-cols-2">
        <article
          v-for="card in cards"
          :key="card.identifier"
          class="student-print-card panel flex break-inside-avoid flex-col items-center gap-4 p-6 text-center"
        >
          <p class="text-sm font-medium text-muted-foreground">{{ card.workspace[locale] }}</p>
          <img
            v-if="card.photo_url"
            :src="card.photo_url"
            alt=""
            class="size-16 rounded-2xl object-cover"
          />
          <h2 class="text-xl font-semibold">{{ card.name[locale] }}</h2>
          <StudentQr :value="card.qr_url" :label="t('atCard')" />
          <p class="max-w-full break-all font-mono text-[10px]" dir="ltr">{{ card.identifier }}</p>
          <Link :href="card.profile_url" class="print-hide text-sm text-primary-ink">{{
            t('wsProfileLink')
          }}</Link>
          <p class="text-xs leading-relaxed text-muted-foreground">{{ t('atCardNotice') }}</p>
          <p v-if="!card.active" class="text-sm text-destructive">{{ t('atWithdrawn') }}</p>
          <p class="text-[10px] text-muted-foreground">{{ t('atPrintPrivate') }}</p>
        </article>
      </div>
      <ServerPagination v-if="pagination" class="print-hide" :page="pagination" />
    </div>
    <ConfirmDialog
      v-model:open="confirm"
      :title="t('atReplace')"
      :description="t('atReplaceCopy')"
      destructive
      @confirm="rotate"
  /></component>
</template>
