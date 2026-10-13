import { api } from './api'

/**
 * Maps each route to the queries that its page needs.
 * When the user hovers a sidebar link, we prefetch all
 * queries for that route so the page loads instantly on click.
 *
 * IMPORTANT: queryKey and queryFn must exactly match what the
 * page's useQuery uses, otherwise the cache won't be used.
 *
 * Pages now use server-side pagination with page state starting at 1.
 * Prefetch uses page=1 to warm the cache for the initial page load.
 */
const routeQueries = {
  '/dashboard': [
    { key: ['dashboard'], fn: () => api.get('/reports/dashboard').then((r) => r.data) },
  ],
  '/employees': [
    { key: ['employees', 1], fn: () => api.get('/employees?page=1').then((r) => r.data) },
    { key: ['departments-select'], fn: () => api.get('/departments?per_page=100').then((r) => r.data.data) },
    { key: ['job-positions-select'], fn: () => api.get('/job-positions?per_page=100').then((r) => r.data.data) },
  ],
  '/goals': [
    { key: ['goals', 1, '', { status: '', employee_id: '', deadline: '' }], fn: () => api.get('/goals?page=1').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/performance': [
    { key: ['performance-reviews', 1, '', { status: '', performance_cycle_id: '' }], fn: () => api.get('/performance-reviews?page=1').then((r) => r.data) },
    { key: ['performance-cycles', 1, '', { status: '' }], fn: () => api.get('/performance-cycles?page=1').then((r) => r.data) },
    { key: ['kpis', 1, '', { department_id: '', is_active: '', frequency: '' }], fn: () => api.get('/kpis?page=1&per_page=12').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/competencies': [
    { key: ['competencies', 1, '', { competency_category_id: '', is_active: '' }], fn: () => api.get('/competencies?page=1').then((r) => r.data) },
    { key: ['competency-categories', 1, ''], fn: () => api.get('/competency-categories?page=1').then((r) => r.data) },
    { key: ['competency-profiles', 1, '', { employee_id: '', competency_id: '', proficiency_level: '' }], fn: () => api.get('/competency-profiles?page=1').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/learning': [
    { key: ['learning-courses', 1, '', '', { is_published: '' }], fn: () => api.get('/courses?page=1').then((r) => r.data) },
    { key: ['learning-enrollments', 1, '', { employee_id: '', course_id: '', status: '' }], fn: () => api.get('/learning/enrollments?page=1').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/training': [
    { key: ['trainings', 1, '', { is_mandatory: '' }], fn: () => api.get('/trainings?page=1').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/succession': [
    { key: ['succession-positions', 1, '', '', '', { is_critical: '' }], fn: () => api.get('/succession-positions?page=1').then((r) => r.data) },
    { key: ['job-positions'], fn: () => api.get('/job-positions?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/recognitions': [
    { key: ['recognitions', 1, '', '', { from_employee_id: '', to_employee_id: '', recognition_category_id: '', badge_id: '' }], fn: () => api.get('/recognitions?page=1').then((r) => r.data) },
    { key: ['badges', 1, ''], fn: () => api.get('/badges?page=1').then((r) => r.data) },
    { key: ['recognition-categories', 1, ''], fn: () => api.get('/recognition-categories?page=1').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/reports': [
    { key: ['reports', 'dashboard', { department_id: '', date_from: '', date_to: '' }], fn: () => api.get('/reports/dashboard').then((r) => r.data) },
    { key: ['reports', 'charts', { department_id: '', date_from: '', date_to: '' }], fn: () => api.get('/reports/charts').then((r) => r.data) },
    { key: ['departments-select'], fn: () => api.get('/departments?per_page=100').then((r) => r.data) },
  ],
  '/settings': [
    { key: ['user'], fn: () => api.get('/user').then((r) => r.data) },
  ],
  '/users': [
    { key: ['users', 1, '', '0'], fn: () => api.get('/users?page=1&archived=0').then((r) => r.data) },
  ],
  '/audit-logs': [
    { key: ['audit-logs', { search: '', user_id: '', action: '', entity_type: '', status: '', date_from: '', date_to: '' }, 1], fn: () => api.get('/audit-logs?per_page=15&page=1').then((r) => r.data) },
  ],
}

export function prefetchRoute(queryClient, path) {
  const queries = routeQueries[path]
  if (!queries) return

  for (const { key, fn } of queries) {
    queryClient.prefetchQuery({ queryKey: key, queryFn: fn, staleTime: 30 * 1000 })
  }
}
