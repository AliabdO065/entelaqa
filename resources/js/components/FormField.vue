<script setup lang="ts">
import { useId } from 'vue';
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
    /><input
      v-else
      :id="id ?? generatedId"
      v-model="value"
      :type="type"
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
      :class="['field-input', error && 'border-destructive']"
      :dir="type === 'email' ? 'ltr' : inputDir"
    />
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
