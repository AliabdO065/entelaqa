<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Users, GraduationCap, Layers, Activity, Plus, ArrowUpRight } from '@lucide/vue';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import DataTable from '@/components/DataTable.vue';
import DemoBanner from '@/components/workspace/DemoBanner.vue';
import StudentDirectory from '@/components/workspace/StudentDirectory.vue';
import TeacherDialog from '@/components/workspace/TeacherDialog.vue';
import StudentDrawer from '@/components/workspace/StudentDrawer.vue';
import ActivityTimeline from '@/components/workspace/ActivityTimeline.vue';
import WorkspaceStatus from '@/components/workspace/WorkspaceStatus.vue';
import { Button } from '@/components/ui/button';
import { demoTeachers, demoStudents } from '@/data/workspace';
import { usePreferences } from '@/composables/usePreferences';
const props = withDefaults(
  defineProps<{ section?: 'overview' | 'teachers' | 'students' | 'activity' }>(),
  { section: 'overview' },
);
const { t, locale, number } = usePreferences();
const teacherOpen = ref(false),
  studentOpen = ref(false);
const title = computed(() =>
  props.section === 'overview'
    ? t('wsAdminTitle')
    : props.section === 'teachers'
      ? t('wsTeachers')
      : props.section === 'students'
        ? t('students')
        : t('wsActivity'),
);
const columns = computed(() => [
  { key: 'name', label: t('wsOwner') },
  { key: 'workspace', label: t('wsWorkspace') },
  { key: 'subject', label: t('wsSubject') },
  { key: 'students', label: t('students') },
  { key: 'status', label: t('status') },
]);
const rows = computed(() =>
  demoTeachers.map((te) => ({
    id: te.id,
    name: te.name[locale.value],
    workspace: te.workspace[locale.value],
    subject: te.subject[locale.value],
    students: number(te.students),
    status: t(te.status),
    state: te.status,
  })),
);
</script>
<template>
  <Head :title="t('wsAdmin')" /><DashboardLayout admin :active="section" :title="t('wsAdmin')"
    ><div class="space-y-7">
      <DemoBanner /><PageHeader
        :eyebrow="t('wsPlatform')"
        :title="title"
        :description="t('wsAdminCopy')"
        ><Button @click="teacherOpen = true"
          ><Plus class="size-4" />{{ t('wsAddTeacher') }}</Button
        ></PageHeader
      ><template v-if="section === 'overview'"
        ><div class="grid gap-4 min-[420px]:grid-cols-2 xl:grid-cols-4">
          <StatCard
            :label="t('wsActiveWorkspaces')"
            :value="number(3)"
            :hint="t('wsPreviewOnly')"
            :icon="Layers"
          /><StatCard
            :label="t('wsTeachers')"
            :value="number(demoTeachers.length)"
            :hint="t('wsAllWorkspaces')"
            :icon="Users"
            tone="neutral"
          /><StatCard
            :label="t('wsTotalStudents')"
            :value="number(demoStudents.length)"
            :hint="t('wsPreviewOnly')"
            :icon="GraduationCap"
            tone="success"
          /><StatCard
            :label="t('wsNeedsReview')"
            :value="number(2)"
            :hint="t('needsAttention')"
            :icon="Activity"
            tone="warning"
          />
        </div>
        <div class="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
          <section class="relative overflow-hidden rounded-2xl bg-navy p-6 text-white sm:p-8">
            <p class="text-xs font-semibold text-[#BAB5FF]">{{ t('wsQuickActions') }}</p>
            <h2 class="mt-4 max-w-sm text-2xl leading-relaxed font-semibold">
              {{ t('brandTagline') }}
            </h2>
            <p class="mt-3 max-w-md text-sm leading-relaxed text-slate-300">
              {{ t('wsFictional') }}
            </p>
            <div class="mt-7 grid gap-3 sm:grid-cols-2">
              <Button @click="teacherOpen = true"
                ><Plus class="size-4" />{{ t('wsAddTeacher') }}</Button
              ><Button
                class="border border-white/25 bg-white/10 text-white hover:bg-white/20"
                @click="studentOpen = true"
                ><Plus class="size-4" />{{ t('wsAddStudent') }}</Button
              >
            </div>
            <Link
              href="/demo/admin/activity"
              class="mt-7 inline-flex min-h-11 items-center gap-2 text-xs text-[#BAB5FF]"
              >{{ t('wsActivity') }}<ArrowUpRight class="size-4 rtl:-rotate-90"
            /></Link>
          </section>
          <ActivityTimeline compact /></div
      ></template>
      <section
        v-if="section === 'overview' || section === 'teachers'"
        class="panel overflow-hidden"
      >
        <div class="flex items-center justify-between gap-3 p-5 sm:p-6">
          <h2 class="font-semibold">{{ t('wsTeachers') }}</h2>
          <span class="text-xs text-muted-foreground"
            >{{ number(demoTeachers.length) }} {{ t('wsWorkspace') }}</span
          >
        </div>
        <DataTable
          :columns="columns"
          :rows="rows"
          :caption="t('wsTeachers')"
          :search-placeholder="t('wsSearchTeachers')"
          :filters="[{ key: 'status', label: t('wsAllStatuses') }]"
          ><template #cell-name="{ value }"
            ><span class="font-semibold">{{ value }}</span></template
          ><template #cell-status="{ row }"
            ><WorkspaceStatus :status="String(row.state)" /></template
        ></DataTable>
        <p class="border-t p-4 text-xs text-muted-foreground">{{ t('wsFictional') }}</p>
      </section>
      <StudentDirectory v-if="section === 'students'" admin /><ActivityTimeline
        v-if="section === 'activity'"
      /><TeacherDialog v-model:open="teacherOpen" /><StudentDrawer
        v-model:open="studentOpen"
        admin
      /></div
  ></DashboardLayout>
</template>
