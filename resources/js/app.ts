import '../css/app.css';
import { createInertiaApp, usePage } from '@inertiajs/vue3';
import type { WorkspaceBrand } from '@/types/branding';
import type { PortfolioData } from '@/types/portfolio';
import { createApp, h, type DefineComponent } from 'vue';
import { initializePreferences, usePreferences } from '@/composables/usePreferences';

const { t, locale } = usePreferences();

void createInertiaApp({
  title: (title) => {
    const page = usePage<{ workspaceBrand?: WorkspaceBrand | null; portfolio?: PortfolioData }>();
    const name =
      page.props?.workspaceBrand?.name[locale.value] ??
      (page.component === 'PortfolioPublic'
        ? page.props?.portfolio?.name[locale.value]
        : undefined) ??
      t('brand');
    return title === name ? title : title + ' · ' + name;
  },
  resolve: (name) => {
    const pages = import.meta.glob<{ default: DefineComponent }>('./pages/*.vue');
    const page = pages[`./pages/${name}.vue`];
    if (!page) throw new Error(`Unknown page: ${name}`);
    return page().then((module) => module.default);
  },
  setup({ el, App, props, plugin }) {
    initializePreferences(props.initialPage.props.locale === 'en' ? 'en' : 'ar');
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el);
  },
  progress: { color: '#655CF6' },
});
