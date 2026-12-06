<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Pencil, KeyRound } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import StudentProfileContent from '@/components/workspace/StudentProfileContent.vue';
import StudentDrawer from '@/components/workspace/StudentDrawer.vue';
import CredentialReset from '@/components/workspace/CredentialReset.vue';
import { Button } from '@/components/ui/button';
import { demoStudents } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
const props = withDefaults(
  defineProps<{ studentId: string; role?: 'admin' | 'teacher' | 'student' }>(),
  { role: 'student' },
);
const { t, locale } = usePreferences();
const student = computed(() => demoStudents.find((s) => s.id === props.studentId)!);
const edit = ref(false),
  reset = ref(false);
</script>
<template>
  <Head :title="t('wsStudentProfile')" /><component
    :is="role === 'student' ? StudentLayout : DashboardLayout"
    v-bind="
      role === 'student'
        ? {}
        : { admin: role === 'admin', active: 'students', title: t('wsStudentProfile') }
    "
    ><div class="space-y-7">
      <DemoBanner /><PageHeader
        :eyebrow="`${t('wsStudentProfile')} · ${student.reference}`"
        :title="student.name[locale]"
        :description="t('wsProfileCopy')"
        ><div v-if="role !== 'student'" class="flex flex-wrap gap-2">
          <Button variant="outline" @click="reset = true"
            ><KeyRound class="size-4" />{{ t('wsResetPassword') }}</Button
          ><Button @click="edit = true"><Pencil class="size-4" />{{ t('wsEditStudent') }}</Button>
        </div></PageHeader
      ><StudentProfileContent :student-id="studentId" :staff="role !== 'student'" /><StudentDrawer
        v-if="role !== 'student'"
        v-model:open="edit"
        :student="student"
        :admin="role === 'admin'"
      /><CredentialReset
        v-if="role !== 'student'"
        v-model:open="reset"
        :name="student.name[locale]"
      /></div
  ></component>
</template>
