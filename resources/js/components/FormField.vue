<script setup lang="ts">
import { ref, useId } from 'vue';
import { Eye, EyeOff } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import PhoneInput from '@/components/PhoneInput.vue';
withDefaults(
  defineProps<{
    label: string;
    hint?: string;
    error?: string;
    placeholder?: string;
    required?: boolean;
    type?: 'text' | 'email' | 'tel' | 'password';
    id?: string;
    autocomplete?: string;
    maxlength?: number;
    disabled?: boolean;
    inputDir?: 'ltr' | 'rtl' | 'auto';
    descriptionId?: string;
  }>(),
  {
    type: 'text',
    hint: '',
    error: '',
    placeholder: '',
    id: undefined,
    autocomplete: undefined,
    maxlength: undefined,
    disabled: false,
    inputDir: undefined,
    descriptionId: undefined,
  },
);
const value = defineModel<string>({ default: '' });
const generatedId = useId();
const revealed = ref(false);
const { t } = usePreferences();
</script>
<template>
  <div class="min-w-0 space-y-2">
    <label :for="id ?? generatedId" class="block text-sm font-medium"
      >{{ label
      }}<span v-if="required" class="ms-1 text-destructive" aria-hidden="true">*</span></label
    ><PhoneInput
      v-if="type === 'tel'"
      :id="id ?? generatedId"
      v-model="value"
      :autocomplete="autocomplete"
      :maxlength="maxlength"
      :disabled="disabled"
      :required="required"
      :invalid="!!error"
      :described-by="
        [error || hint ? `${id ?? generatedId}-help` : undefined, descriptionId]
          .filter(Boolean)
          .join(' ') || undefined
      "
    />
    <div v-else class="relative">
      <input
        :id="id ?? generatedId"
        v-model="value"
        :type="type === 'password' && revealed ? 'text' : type"
        :autocomplete="autocomplete"
        :maxlength="maxlength"
        :disabled="disabled"
        :placeholder="placeholder"
        :required="required"
        :aria-invalid="!!error"
        :aria-describedby="
          [error || hint ? `${id ?? generatedId}-help` : undefined, descriptionId]
            .filter(Boolean)
            .join(' ') || undefined
        "
        :class="['field-input', type === 'password' && 'pe-14', error && 'border-destructive']"
        :dir="type === 'email' ? 'ltr' : inputDir"
      /><button
        v-if="type === 'password'"
        type="button"
        :disabled="disabled"
        :aria-label="t(revealed ? 'hideSecret' : 'showSecret')"
        :aria-pressed="revealed"
        :aria-controls="id ?? generatedId"
        class="icon-button absolute end-1 top-1/2 -translate-y-1/2"
        @click="revealed = !revealed"
      >
        <component :is="revealed ? EyeOff : Eye" class="size-5" />
      </button>
    </div>
    <p
      v-if="error || hint"
      :id="`${id ?? generatedId}-help`"
      :class="['text-xs', error ? 'text-destructive' : 'text-muted-foreground']"
      :role="error ? 'alert' : undefined"
    >
      {{ error || hint }}
    </p>
  </div>
</template>
