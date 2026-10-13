import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import {
  Chart as ChartJS,
  ArcElement,
  BarElement,
  CategoryScale,
  LinearScale,
  Tooltip,
  Legend,
} from 'chart.js'
import { Pie, Bar } from 'react-chartjs-2'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'
import { downloadCsv } from '../lib/csv'

ChartJS.register(ArcElement, BarElement, CategoryScale, LinearScale, Tooltip, Legend)

const PALETTE = ['#1e3a8a', '#2563eb', '#f59e0b', '#10b981', '#8b5cf6', '#ef4444', '#06b6d4', '#ec4899']

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

function toPieData(items) {
  if (!items?.length) return { labels: [], datasets: [] }
  return {
    labels: items.map((i) => i.name),
    datasets: [{
      data: items.map((i) => i.value),
      backgroundColor: items.map((_, idx) => PALETTE[idx % PALETTE.length]),
      borderColor: '#fff',
      borderWidth: 2,
    }],
  }
}

function toBarData(items, color) {
  if (!items?.length) return { labels: [], datasets: [] }
  return {
    labels: items.map((i) => i.name),
    datasets: [{
      label: 'Count',
      data: items.map((i) => i.value),
      backgroundColor: color,
      borderRadius: 6,
      maxBarThickness: 50,
    }],
  }
}

const pieOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
}

const barOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { display: false } },
  scales: {
    x: { ticks: { font: { size: 11 } }, grid: { display: false } },
    y: { beginAtZero: true, ticks: { precision: 0, font: { size: 11 } }, grid: { color: '#f1f5f9' } },
  },
}

// Grouped bars (headcount vs vacancies) keep the dataset legend visible.
const groupedBarOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
  scales: {
    x: { ticks: { font: { size: 11 } }, grid: { display: false } },
    y: { beginAtZero: true, ticks: { precision: 0, font: { size: 11 } }, grid: { color: '#f1f5f9' } },
  },
}

const typeColors = {
  goal: 'bg-blue-50 text-blue-600',
  performance_review: 'bg-purple-50 text-purple-600',
  recognition: 'bg-orange-50 text-orange-600',
  course: 'bg-amber-50 text-amber-600',
  training: 'bg-emerald-50 text-emerald-600',
}

const typeLabels = {
  goal: 'Goal',
  performance_review: 'Review',
  recognition: 'Recognition',
  course: 'Course',
  training: 'Training',
}

const reportStats = [
  { title: 'Employees', key: 'employees', subKey: 'active_employees', icon: 'fa-users', tone: 'bg-slate-800 text-white' },
  { title: 'Goals', key: 'goals', subKey: 'active_goals', icon: 'fa-bullseye', tone: 'bg-blue-600 text-white' },
  { title: 'Courses', key: 'courses', subKey: 'published_courses', icon: 'fa-book-open', tone: 'bg-amber-100 text-amber-700' },
  { title: 'Trainings', key: 'trainings', subKey: null, icon: 'fa-chalkboard-user', tone: 'bg-emerald-100 text-emerald-700' },
  { title: 'Recognitions', key: 'recognitions', subKey: 'approved_recognitions', icon: 'fa-award', tone: 'bg-orange-100 text-orange-700' },
  { title: 'Reviews', key: 'performance_reviews', subKey: 'completed_reviews', icon: 'fa-clipboard-check', tone: 'bg-purple-100 text-purple-700' },
  { title: 'KPIs', key: 'kpis', subKey: 'active_kpis', icon: 'fa-gauge-high', tone: 'bg-blue-100 text-blue-700' },
  { title: 'Competencies', key: 'competencies', subKey: null, icon: 'fa-puzzle-piece', tone: 'bg-teal-100 text-teal-700' },
]

function SummaryCard({ label, value, subValue, icon, tone, loading }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex items-center gap-3">
        <span className={`flex h-11 w-11 items-center justify-center rounded-full ${tone}`}>
          <i className={`fa-solid ${icon}`} aria-hidden="true" />
        </span>
        <div>
          <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>
          {loading ? <div className="mt-2 h-6 w-12 animate-pulse rounded bg-slate-100" /> : <p className="text-xl font-bold text-slate-900">{value}</p>}
          {subValue !== null && <p className="text-xs text-slate-400">{subValue} active</p>}
        </div>
      </div>
    </article>
  )
}

function ChartCard({ title, children, height = 280 }) {
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <h3 className="mb-4 text-sm font-semibold text-slate-800">{title}</h3>
      <div style={{ height }}>{children}</div>
    </div>
  )
}

function EmptyChart() {
  return <div className="flex h-full items-center justify-center text-sm text-slate-400">No data available</div>
}

export default function Reports() {
  const queryClient = useQueryClient()
  const [departmentId, setDepartmentId] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')

  const params = useMemo(() => {
    const query = new URLSearchParams()
    if (departmentId) query.set('department_id', departmentId)
    if (dateFrom) query.set('date_from', dateFrom)
    if (dateTo) query.set('date_to', dateTo)
    return query.toString()
  }, [departmentId, dateFrom, dateTo])

  const {
    data: dashboard,
    isLoading: dashLoading,
    isError: dashError,
    error: dashErrorObj,
    refetch: refetchDashboard,
    dataUpdatedAt,
  } = useQuery({
    queryKey: ['reports', 'dashboard', { department_id: departmentId, date_from: dateFrom, date_to: dateTo }],
    queryFn: async () => (await api.get(`/reports/dashboard${params ? `?${params}` : ''}`)).data,
  })

  const {
    data: charts,
    isLoading: chartsLoading,
    isError: chartsError,
    error: chartsErrorObj,
    refetch: refetchCharts,
  } = useQuery({
    queryKey: ['reports', 'charts', { department_id: departmentId, date_from: dateFrom, date_to: dateTo }],
    queryFn: async () => (await api.get(`/reports/charts${params ? `?${params}` : ''}`)).data,
  })

  const { data: departments } = useQuery({
    queryKey: ['departments-select'],
    queryFn: async () => (await api.get('/departments?per_page=100')).data,
  })

  const departmentList = asList(departments)

  const counts = dashboard?.counts || {}
  const activities = dashboard?.recent_activities || []
  const avgScore = dashboard?.avg_performance_score || 0

  const stats = reportStats.map((s) => ({ ...s, value: counts[s.key] ?? 0, subValue: s.subKey ? counts[s.subKey] ?? 0 : null }))

  const empByDept = charts?.employees_by_department || []
  const recByCategory = charts?.recognitions_by_category || []
  const recByStatus = charts?.recognitions_by_status || {}
  const trainingByStatus = charts?.training_sessions_by_status || {}
  const coursesByPub = charts?.courses_by_publication || []
  const successionReadiness = charts?.succession_readiness || []
  const enrollmentStats = charts?.enrollment_stats || []
  const perfDist = charts?.performance_distribution || []
  const positionsVacancies = asList(charts?.positions_vacancies)

  const recByStatusArr = Object.entries(recByStatus).map(([name, value]) => ({ name, value }))
  const trainingByStatusArr = Object.entries(trainingByStatus).map(([name, value]) => ({ name, value }))

  const refreshAll = () => {
    queryClient.invalidateQueries({ queryKey: ['reports'] })
  }

  const clearFilters = () => {
    setDepartmentId('')
    setDateFrom('')
    setDateTo('')
  }

  const lastUpdated = dataUpdatedAt ? new Date(dataUpdatedAt).toLocaleTimeString() : '-'

  // Everything on the page, with the filters it was read under, as one sheet.
  const exportCsv = () => {
    const chart = (section, items) => items.map((item) => [section, item.name, item.value, ''])

    downloadCsv(`Reports ${new Date().toISOString().slice(0, 10)}.csv`, [
      ['Section', 'Item', 'Value', 'Date'],
      ['Filters', 'Department', departmentList.find((dept) => String(dept.id) === departmentId)?.name || 'All departments', ''],
      ['Filters', 'From', dateFrom || 'Any', ''],
      ['Filters', 'To', dateTo || 'Any', ''],
      ...stats.flatMap((stat) => [
        ['Summary', stat.title, stat.value, ''],
        ...(stat.subValue !== null ? [['Summary', `${stat.title} (active)`, stat.subValue, '']] : []),
      ]),
      ['Highlights', 'Avg. performance score', avgScore, ''],
      ['Highlights', 'Approved recognitions', counts.approved_recognitions ?? 0, ''],
      ['Highlights', 'Critical succession positions', counts.succession_positions ?? 0, ''],
      ...chart('Employees by department', empByDept),
      ...chart('Recognitions by category', recByCategory),
      ...chart('Recognitions by status', recByStatusArr),
      ...chart('Training sessions by status', trainingByStatusArr),
      ...chart('Courses by publication', coursesByPub),
      ...chart('Course enrollment status', enrollmentStats),
      ...chart('Succession readiness', successionReadiness),
      ...chart('Performance score distribution', perfDist),
      ...positionsVacancies.flatMap((item) => {
        const label = item.label ?? item.title ?? item.name ?? `#${item.id}`
        return [
          ['Positions and vacancies', `${label} — headcount`, item.headcount ?? 0, ''],
          ['Positions and vacancies', `${label} — vacancies`, item.vacancies ?? 0, ''],
        ]
      }),
      ...activities.map((item) => [
        'Recent activity',
        `${typeLabels[item.type] || item.type}: ${item.description}`,
        item.employee || '',
        item.created_at ? new Date(item.created_at).toLocaleString() : '',
      ]),
    ])
  }

  const errorMessage = (errorObj) => errorObj?.response?.data?.message || 'Please try again.'

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Analytics</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Reports & Analytics</h1>
            <p className="mt-1 text-sm text-slate-500">Organization-wide overview, trends, and insights.</p>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <p className="text-xs text-slate-500">Last updated: {lastUpdated}</p>
            <button
              type="button"
              onClick={exportCsv}
              disabled={dashLoading || chartsLoading || dashError || chartsError}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
            >
              <i className="fa-solid fa-file-arrow-down" aria-hidden="true" />
              Export CSV
            </button>
            <button
              type="button"
              onClick={() => { refreshAll(); refetchDashboard(); refetchCharts() }}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
              <i className="fa-solid fa-rotate" aria-hidden="true" />
              Refresh
            </button>
          </div>
        </header>

        <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
              <label className="text-xs font-semibold text-slate-700">Department</label>
              <select
                value={departmentId}
                onChange={(event) => setDepartmentId(event.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All departments</option>
                {departmentList.map((dept) => (
                  <option key={dept.id} value={dept.id}>
                    {dept.name}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">From</label>
              <input
                type="date"
                value={dateFrom}
                onChange={(event) => setDateFrom(event.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              />
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">To</label>
              <input
                type="date"
                value={dateTo}
                onChange={(event) => setDateTo(event.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              />
            </div>
            <div className="flex items-end">
              <button
                type="button"
                onClick={clearFilters}
                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear filters
              </button>
            </div>
          </div>
        </div>

        {dashError || chartsError ? (
          <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
            <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
            <h3 className="mt-3 font-semibold text-slate-900">Could not load reports</h3>
            <p className="mt-1 text-sm text-slate-500">{errorMessage(dashErrorObj || chartsErrorObj)}</p>
            <button type="button" onClick={() => { refetchDashboard(); refetchCharts() }} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
          </div>
        ) : (
          <>
            <section aria-label="Summary" className="grid grid-cols-2 gap-3 md:grid-cols-4">
              {stats.map((stat, index) => (
                <SummaryCard
                  key={index}
                  label={stat.title}
                  value={dashLoading ? '-' : stat.value}
                  subValue={dashLoading ? null : stat.subValue}
                  icon={stat.icon}
                  tone={stat.tone}
                  loading={dashLoading}
                />
              ))}
            </section>

            <section aria-label="Highlights" className="grid grid-cols-1 gap-4 md:grid-cols-3">
              <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div className="flex items-center gap-4">
                  <span className="flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-blue-600">
                    <i className="fa-solid fa-arrow-trend-up" aria-hidden="true" />
                  </span>
                  <div>
                    <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Avg. Performance Score</p>
                    <p className="text-2xl font-bold text-slate-900">{dashLoading ? '-' : avgScore}</p>
                  </div>
                </div>
              </article>
              <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div className="flex items-center gap-4">
                  <span className="flex h-12 w-12 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                    <i className="fa-solid fa-trophy" aria-hidden="true" />
                  </span>
                  <div>
                    <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Approved Recognitions</p>
                    <p className="text-2xl font-bold text-slate-900">{dashLoading ? '-' : counts.approved_recognitions ?? 0}</p>
                  </div>
                </div>
              </article>
              <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div className="flex items-center gap-4">
                  <span className="flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                    <i className="fa-solid fa-bolt" aria-hidden="true" />
                  </span>
                  <div>
                    <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical Succession Positions</p>
                    <p className="text-2xl font-bold text-slate-900">{dashLoading ? '-' : counts.succession_positions ?? 0}</p>
                  </div>
                </div>
              </article>
            </section>

            <section aria-label="Charts" className="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <ChartCard title="Employees by Department">
                {chartsLoading || empByDept.length === 0 ? <EmptyChart /> : <Pie data={toPieData(empByDept)} options={pieOptions} />}
              </ChartCard>

              <ChartCard title="Recognitions by Category">
                {chartsLoading || recByCategory.length === 0 ? <EmptyChart /> : <Bar data={toBarData(recByCategory, '#f59e0b')} options={barOptions} />}
              </ChartCard>

              <ChartCard title="Recognitions by Status" height={240}>
                {chartsLoading || recByStatusArr.length === 0 ? <EmptyChart /> : <Pie data={toPieData(recByStatusArr)} options={pieOptions} />}
              </ChartCard>

              <ChartCard title="Training Sessions by Status" height={240}>
                {chartsLoading || trainingByStatusArr.length === 0 ? <EmptyChart /> : <Pie data={toPieData(trainingByStatusArr)} options={pieOptions} />}
              </ChartCard>

              <ChartCard title="Courses by Publication" height={240}>
                {chartsLoading || coursesByPub.length === 0 ? <EmptyChart /> : <Pie data={toPieData(coursesByPub)} options={pieOptions} />}
              </ChartCard>

              <ChartCard title="Course Enrollment Status" height={240}>
                {chartsLoading || enrollmentStats.length === 0 ? <EmptyChart /> : <Pie data={toPieData(enrollmentStats)} options={pieOptions} />}
              </ChartCard>
            </section>

            <section aria-label="Distribution" className="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <ChartCard title="Succession Readiness Distribution">
                {chartsLoading || successionReadiness.length === 0 ? <EmptyChart /> : <Bar data={toBarData(successionReadiness, '#8b5cf6')} options={barOptions} />}
              </ChartCard>

              <ChartCard title="Performance Score Distribution">
                {chartsLoading || perfDist.every((d) => d.value === 0) ? <EmptyChart /> : <Bar data={toBarData(perfDist, '#2563eb')} options={barOptions} />}
              </ChartCard>

              <ChartCard title="Positions and Vacancies">
                {chartsLoading || positionsVacancies.length === 0 ? <EmptyChart /> : (
                  <Bar
                    data={{
                      labels: positionsVacancies.map((item) => item.label ?? item.title ?? item.name ?? `#${item.id}`),
                      datasets: [
                        { label: 'Headcount', data: positionsVacancies.map((item) => item.headcount ?? 0), backgroundColor: '#1e3a8a', borderRadius: 6, maxBarThickness: 50 },
                        { label: 'Vacancies', data: positionsVacancies.map((item) => item.vacancies ?? 0), backgroundColor: '#ef4444', borderRadius: 6, maxBarThickness: 50 },
                      ],
                    }}
                    options={groupedBarOptions}
                  />
                )}
              </ChartCard>
            </section>

            <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
              <h2 className="mb-4 text-base font-semibold text-slate-900">Recent Activity</h2>
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="border-b border-slate-200 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                      <th className="pb-3 pr-4">Type</th>
                      <th className="pb-3 pr-4">Description</th>
                      <th className="pb-3 pr-4">Employee</th>
                      <th className="pb-3">Date</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {dashLoading ? (
                      <tr><td colSpan="4" className="py-6 text-center text-slate-500">Loading...</td></tr>
                    ) : activities.length === 0 ? (
                      <tr><td colSpan="4" className="py-6 text-center text-slate-500">No recent activity.</td></tr>
                    ) : (
                      activities.map((item, index) => (
                        <tr key={item.id || index} className="hover:bg-slate-50">
                          <td className="py-3 pr-4">
                            <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${typeColors[item.type] || 'bg-slate-100 text-slate-600'}`}>
                              {typeLabels[item.type] || item.type}
                            </span>
                          </td>
                          <td className="py-3 pr-4 text-slate-600">{item.description}</td>
                          <td className="py-3 pr-4 text-slate-500">{item.employee || '-'}</td>
                          <td className="py-3 text-slate-500">{item.created_at ? new Date(item.created_at).toLocaleString() : '-'}</td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </section>
          </>
        )}
      </div>
    </MainLayout>
  )
}
