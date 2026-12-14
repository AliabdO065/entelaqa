import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
export function useTableSort() {
  const page = usePage();
  const query = computed(() => new URLSearchParams(page.url.split('?')[1] ?? ''));
  const sort = computed(() => query.value.get('sort') ?? '');
  const direction = computed(() => (query.value.get('direction') === 'asc' ? 'asc' : 'desc'));
  function ordering() {
    return sort.value ? { sort: sort.value, direction: direction.value } : {};
  }
  function toggle(column: string) {
    const params = Object.fromEntries(query.value.entries());
    delete params.page;
    params.sort = column;
    params.direction = sort.value === column && direction.value === 'asc' ? 'desc' : 'asc';
    router.get(page.url.split('?')[0]!, params, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    });
  }
  return { sort, direction, ordering, toggle };
}
