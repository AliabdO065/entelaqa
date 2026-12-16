import { computed } from 'vue';
import type { NavigationItem } from '@/types/navigation';
import { usePage } from '@inertiajs/vue3';
import type { ManagementContext } from '@/types/management';
import {
  BookOpen,
  CalendarDays,
  ClipboardCheck,
  GraduationCap,
  LayoutDashboard,
  Library,
  ListTodo,
  PanelsTopLeft,
  Users,
  ShieldCheck,
  Activity,
  UserCheck,
  IdCard,
  MessageCircle,
  Settings,
  WalletCards,
  FolderOpen,
} from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
export function useNavigation(student = false, admin = false) {
  const { t } = usePreferences();
  const page = usePage<{ management?: ManagementContext; workspaceRole?: string }>();
  const realItems = computed<NavigationItem[] | null>(() => {
    const context = page.props.management;
    if (!context) return null;
    if (context.admin)
      return [
        { key: 'overview', label: t('overview'), href: '/admin', icon: LayoutDashboard },
        { key: 'settings', label: t('editProfile'), href: '/admin/settings', icon: Settings },
        { key: 'teachers', label: t('mgTeachers'), href: '/admin/teachers', icon: Users },
        { key: 'students', label: t('students'), href: '/admin/students', icon: GraduationCap },
        { key: 'finance', label: t('fnTitle'), href: '/admin/finance', icon: WalletCards },
        { key: 'contact', label: t('ctTitle'), href: '/admin/contact', icon: MessageCircle },
      ];
    if (context.student_base)
      return (
        [
          'overview',
          'groups',
          'grades',
          'exams',
          'attendance',
          'schedule',
          'tasks',
          'resources',
          'reports',
          'community',
          'portfolio',
          'account',
          'card',
        ] as const
      ).map((key) => ({
        key,
        label: t(
          key === 'reports'
            ? 'rpTitle'
            : key === 'resources'
              ? 'lrTitle'
              : key === 'portfolio'
                ? 'pfTitle'
                : key === 'account'
                  ? 'stAccount'
                  : key === 'card'
                    ? 'atCard'
                    : key,
        ),
        href:
          key === 'reports'
            ? `${context.base}/resources/reports`
            : key === 'portfolio'
              ? `${context.base}/portfolio/settings`
              : key === 'groups'
                ? `${context.base}/groups`
                : key === 'exams' || key === 'tasks' || key === 'community' || key === 'resources'
                  ? `${context.base}/${key}`
                  : key === 'schedule'
                    ? `${context.base}/sessions`
                    : `${context.student_base}/${key}`,
        icon:
          key === 'resources'
            ? FolderOpen
            : key === 'overview'
              ? BookOpen
              : key === 'schedule'
                ? CalendarDays
                : GraduationCap,
      }));
    return [
      ...(page.props.workspaceRole === 'instructor'
        ? [
            {
              key: 'account',
              label: t('tmAccount'),
              href: `${context.base}/change-password`,
              icon: ShieldCheck,
            },
          ]
        : []),
      {
        key: 'overview',
        label: t('overview'),
        href: `${context.base}/dashboard`,
        icon: LayoutDashboard,
      },
      {
        key: 'portfolio',
        label: t('pfTitle'),
        href: `${context.base}/portfolio/settings`,
        icon: IdCard,
      },
      { key: 'finance', label: t('fnTitle'), href: `${context.base}/finance`, icon: WalletCards },
      ...(page.props.workspaceRole !== 'instructor'
        ? [{ key: 'team', label: t('tmTitle'), href: `${context.base}/teachers`, icon: Users }]
        : []),
      {
        key: 'resources',
        label: t('lrTitle'),
        href: `${context.base}/resources`,
        icon: FolderOpen,
      },
      {
        key: 'academics',
        label: t('acCatalog'),
        href: `${context.base}/academics`,
        icon: Library,
        children: [
          { key: 'groups', label: t('groups'), href: `${context.base}/groups`, icon: Users },
          {
            key: 'sessions',
            label: t('acLessons'),
            href: `${context.base}/sessions`,
            icon: CalendarDays,
          },
          {
            key: 'school_years',
            label: t('acYears'),
            href: `${context.base}/academics?kind=school_years`,
            icon: BookOpen,
          },
          {
            key: 'terms',
            label: t('acTerms'),
            href: `${context.base}/academics?kind=terms`,
            icon: CalendarDays,
          },
          {
            key: 'grade_levels',
            label: t('acLevels'),
            href: `${context.base}/academics?kind=grade_levels`,
            icon: GraduationCap,
          },
          {
            key: 'subjects',
            label: t('acSubjects'),
            href: `${context.base}/academics?kind=subjects`,
            icon: Library,
          },
        ],
      },
      {
        key: 'reports',
        label: t('rpTitle'),
        href: `${context.base}/resources/reports`,
        icon: BookOpen,
      },
      ...(page.props.workspaceRole === 'instructor'
        ? [
            {
              key: 'salary',
              label: t('slTitle'),
              href: `${context.base}/teachers/payroll`,
              icon: WalletCards,
            },
          ]
        : []),
      ...(['students', 'assessments', 'grades', 'tasks'] as const).map((key) => ({
        key,
        label: key === 'assessments' ? t('mgAssessments') : t(key),
        href: `${context.base}/${key === 'assessments' ? 'exams' : key}`,
        icon:
          key === 'students'
            ? Users
            : key === 'tasks'
              ? ListTodo
              : key === 'grades'
                ? GraduationCap
                : ClipboardCheck,
      })),
      {
        key: 'attendance',
        label: t('atTitle'),
        href: `${context.base}/attendance`,
        icon: UserCheck,
      },
      { key: 'contact', label: t('ctTitle'), href: `${context.base}/contact`, icon: MessageCircle },
      { key: 'community', label: t('community'), href: `${context.base}/community`, icon: Users },
    ].filter(
      (item) =>
        page.props.workspaceRole !== 'instructor' ||
        !['finance', 'contact', 'community', 'portfolio', 'team'].includes(item.key),
    );
  });
  const items = computed(() =>
    admin
      ? [
          { key: 'overview', label: t('overview'), href: '/demo/admin', icon: LayoutDashboard },
          { key: 'teachers', label: t('wsTeachers'), href: '/demo/admin/teachers', icon: Users },
          {
            key: 'students',
            label: t('students'),
            href: '/demo/admin/students',
            icon: GraduationCap,
          },
          { key: 'activity', label: t('wsActivity'), href: '/demo/admin/activity', icon: Activity },
        ]
      : student
        ? [
            { key: 'learning', label: t('myLearning'), href: '/demo/student', icon: BookOpen },
            {
              key: 'schedule',
              label: t('mySchedule'),
              href: '/demo/student#lesson',
              icon: CalendarDays,
            },
            { key: 'tasks', label: t('myTasks'), href: '/demo/student#tasks', icon: ListTodo },
            {
              key: 'grades',
              label: t('myGrades'),
              href: '/demo/student#grades',
              icon: GraduationCap,
            },
            {
              key: 'attendance',
              label: t('attendance'),
              href: '/demo/student#attendance',
              icon: UserCheck,
            },
            {
              key: 'profile',
              label: t('wsProfileLink'),
              href: '/demo/student/profile',
              icon: IdCard,
            },
          ]
        : [
            {
              key: 'overview',
              label: t('overview'),
              href: '/demo/dashboard',
              icon: LayoutDashboard,
            },
            {
              key: 'students',
              label: t('students'),
              href: '/demo/dashboard/students',
              icon: Users,
            },
            { key: 'groups', label: t('groups'), href: '/demo/dashboard/groups', icon: Library },
            {
              key: 'schedule',
              label: t('schedule'),
              href: '/demo/dashboard/schedule',
              icon: CalendarDays,
            },
            {
              key: 'exams',
              label: t('exams'),
              href: '/demo/dashboard/exams',
              icon: ClipboardCheck,
            },
            {
              key: 'attendance',
              label: t('attendance'),
              href: '/demo/dashboard/attendance',
              icon: UserCheck,
            },
            { key: 'tasks', label: t('tasks'), href: '/demo/dashboard/tasks', icon: ListTodo },
            {
              key: 'grades',
              label: t('grades'),
              href: '/demo/dashboard/grades',
              icon: GraduationCap,
            },
          ],
  );
  const secondary = computed(() => [
    { key: 'adminDemo', label: t('wsAdminDemo'), href: '/demo/admin', icon: ShieldCheck },
    {
      key: 'other',
      label: t(student ? 'dashboardCta' : 'studentView'),
      href: student ? '/demo/dashboard' : '/demo/student',
      icon: student ? LayoutDashboard : BookOpen,
    },
    { key: 'components', label: t('components'), href: '/demo/components', icon: PanelsTopLeft },
    { key: 'states', label: t('wsStateGallery'), href: '/demo/states', icon: Activity },
  ]);
  const realSecondary = computed(() => {
    const context = page.props.management;
    if (!context) return secondary.value;
    return [];
  });
  const organized = computed<NavigationItem[]>(() => {
    const list = realItems.value ?? items.value;
    const context = page.props.management;
    if (propsGuard()) return list;
    const learningKeys = [
      'resources',
      'reports',
      'exams',
      'assessments',
      'grades',
      'tasks',
      'attendance',
    ];
    const learning = list.filter((item) => learningKeys.includes(item.key));
    const main = list.filter((item) => !learningKeys.includes(item.key) && item.key !== 'account');
    const overview = main.find((item) => item.key === 'overview');
    const rest = main.filter((item) => item.key !== 'overview');
    if (learning.length)
      rest.splice(Math.min(3, rest.length), 0, {
        key: 'learning',
        label: t('uxLearning'),
        href: learning[0]!.href,
        icon: GraduationCap,
        children: learning,
      });
    return [...(overview ? [overview] : []), ...rest];
    function propsGuard() {
      return student || admin || !!context?.admin || !!context?.student_base;
    }
  });
  return { items: organized, secondary: realSecondary };
}
