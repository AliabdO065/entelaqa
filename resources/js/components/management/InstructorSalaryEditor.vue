<script setup lang="ts">
import { ref, onBeforeUnmount, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import DateField from '@/components/DateField.vue';
import { Button } from '@/components/ui/button';
import { submitManagement } from '@/lib/management';
import { usePreferences } from '@/composables/usePreferences';
const props = defineProps<{ base: string; teacherId: number }>();
const { t } = usePreferences();
const month = ref(''),
  basis = ref('monthly'),
  rate = ref(''),
  revision = ref(0),
  busy = ref(false),
  loading = ref(true),
  error = ref(''),
  saved = ref(false);
let controller: AbortController | null = null;
async function load() {
  controller?.abort();
  const current = new AbortController();
  controller = current;
  loading.value = true;
  error.value = '';
  saved.value = false;
  try {
    const response = await fetch(
      props.base +
        '/teachers/payroll?teacher=' +
        props.teacherId +
        (month.value ? '&month=' + month.value : ''),
      { headers: { Accept: 'application/json' }, signal: current.signal, cache: 'no-store' },
    );
    if (!response.ok) throw new Error();
    const data = await response.json();
    if (current.signal.aborted) return;
    month.value = data.month;
    basis.value = data.plan?.basis ?? 'monthly';
    rate.value = data.plan?.rate ?? '';
    revision.value = data.plan?.revision ?? 0;
  } catch {
    if (!current.signal.aborted) error.value = t('tmError');
  } finally {
    if (!current.signal.aborted) loading.value = false;
  }
}
watch(
  () => props.teacherId,
  () => {
    month.value = '';
    void load();
  },
  { immediate: true },
);
onBeforeUnmount(() => controller?.abort());
async function save() {
  if (busy.value || loading.value) return;
  busy.value = true;
  error.value = '';
  saved.value = false;
  try {
    const data = new FormData();
    for (const [key, value] of Object.entries({
      teacher_id: props.teacherId,
      month: month.value,
      basis: basis.value,
      rate: rate.value,
      expected_revision: revision.value,
    }))
      data.append(key, String(value));
    const result = await submitManagement(props.base + '/teachers/payroll/plan', data);
    if (!result.ok) {
      error.value =
        Object.values(result.errors ?? {})
          .flat()
          .join(' ') || t('tmError');
      return;
    }
    await load();
    saved.value = !error.value;
  } catch {
    error.value = t('tmError');
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <form class="space-y-4 rounded-2xl border bg-muted/20 p-4" @submit.prevent="save">
    <h3 class="font-semibold">{{ t('slConfigure') }}</h3>
    <p v-if="loading" role="status" class="text-sm text-muted-foreground">{{ t('loading') }}</p>
    <p v-if="error" role="alert" class="text-sm text-destructive">{{ error }}</p>
    <p v-if="saved" role="status" class="text-sm text-success">{{ t('acSaved') }}</p>
    <fieldset :disabled="loading || busy" class="grid gap-4 sm:grid-cols-2">
      <label class="space-y-2 text-sm"
        ><span>{{ t('slMonth') }}</span
        ><DateField v-model="month" type="month" @change="load" /></label
      ><label class="space-y-2 text-sm"
        ><span>{{ t('slMethod') }}</span
        ><select v-model="basis" class="field-input">
          <option value="monthly">{{ t('slMonthly') }}</option>
          <option value="session">{{ t('slSession') }}</option>
          <option value="percentage">{{ t('slPercentage') }}</option>
        </select></label
      ><label class="space-y-2 text-sm"
        ><span>{{ t('slRate') }}</span
        ><input
          v-model="rate"
          type="number"
          min="0"
          :max="basis === 'percentage' ? 100 : 99999999.99"
          step="0.01"
          class="field-input"
      /></label>
      <div class="flex flex-wrap items-end gap-2">
        <Button type="button" :disabled="!rate" @click="save">{{ t('slSave') }}</Button
        ><Button as-child type="button" variant="outline"
          ><Link :href="base + '/teachers/payroll?teacher=' + teacherId">{{
            t('slTitle')
          }}</Link></Button
        >
      </div>
    </fieldset>
  </form>
</template>
