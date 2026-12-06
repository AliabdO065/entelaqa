<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { CommunityPost, CommunityStatus } from '@/types/community';
defineProps<{ post: CommunityPost; busy: boolean }>();
defineEmits<{ respond: [status: CommunityStatus] }>();
const { t } = usePreferences();
const choices = ['going', 'interested', 'declined'] as const;
const labels = {
  going: 'communityGoing',
  interested: 'communityInterested',
  declined: 'communityDeclined',
} as const;
</script>
<template>
  <fieldset
    class="space-y-3"
    :disabled="busy || !post.starts_at || new Date(post.starts_at).getTime() <= Date.now()"
  >
    <legend class="text-xs font-medium text-muted-foreground">{{ t('communityRespond') }}</legend>
    <div class="flex flex-wrap gap-2">
      <Button
        v-for="choice in choices"
        :key="choice"
        size="sm"
        :data-rsvp="choice"
        :variant="post.response?.status === choice ? 'default' : 'outline'"
        :aria-pressed="post.response?.status === choice"
        :disabled="
          choice === 'going' &&
          post.capacity !== null &&
          post.going_count >= post.capacity &&
          post.response?.status !== 'going'
        "
        @click="$emit('respond', choice)"
        >{{ t(labels[choice]) }}</Button
      >
    </div>
  </fieldset>
</template>
