import { api } from './api'

/**
 * Maps each route to the queries that its page needs.
 * When the user hovers a sidebar link, we prefetch all
 * queries for that route so the page loads instantly on click.
 *
 * IMPORTANT: queryKey and queryFn must exactly match what the
 * page's useQuery uses, otherwise the cache won't be used.
 */
const routeQueries = {
  '/dashboard': [
    { key: ['dashboard'], fn: () => api.get('/reports/dashboard').then((r) => r.data) },
  ],
  '/employees': [
    { key: ['employees'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
    { key: ['departments-select'], fn: () => api.get('/departments?per_page=100').then((r) => r.data.data) },
    { key: ['job-positions-select'], fn: () => api.get('/job-positions?per_page=100').then((r) => r.data.data) },
  ],
  '/goals': [
    { key: ['goals'], fn: () => api.get('/goals').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/kpi': [
    { key: ['kpis'], fn: () => api.get('/kpis').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/performance': [
    { key: ['performance-reviews'], fn: () => api.get('/performance-reviews?per_page=100').then((r) => r.data) },
    { key: ['performance-cycles'], fn: () => api.get('/performance-cycles?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/competencies': [
    { key: ['competencies'], fn: () => api.get('/competencies?per_page=100').then((r) => r.data) },
    { key: ['competency-categories'], fn: () => api.get('/competency-categories?per_page=100').then((r) => r.data) },
    { key: ['competency-profiles'], fn: () => api.get('/competency-profiles?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/learning': [
    { key: ['courses'], fn: () => api.get('/courses?per_page=100').then((r) => r.data) },
    { key: ['enrollments'], fn: () => api.get('/enrollments?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/training': [
    { key: ['trainings'], fn: () => api.get('/trainings?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/succession': [
    { key: ['succession-positions'], fn: () => api.get('/succession-positions?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/recognitions': [
    { key: ['recognitions'], fn: () => api.get('/recognitions?per_page=100').then((r) => r.data) },
    { key: ['badges'], fn: () => api.get('/badges?per_page=100').then((r) => r.data) },
    { key: ['recognition-categories'], fn: () => api.get('/recognition-categories?per_page=100').then((r) => r.data) },
    { key: ['employees-select'], fn: () => api.get('/employees?per_page=100').then((r) => r.data) },
  ],
  '/reports': [
    { key: ['reports', 'dashboard'], fn: () => api.get('/reports/dashboard').then((r) => r.data) },
    { key: ['reports', 'charts'], fn: () => api.get('/reports/charts').then((r) => r.data) },
  ],
}

export function prefetchRoute(queryClient, path) {
  const queries = routeQueries[path]
  if (!queries) return

  for (const { key, fn } of queries) {
    queryClient.prefetchQuery({ queryKey: key, queryFn: fn, staleTime: 5 * 60 * 1000 })
  }
}
