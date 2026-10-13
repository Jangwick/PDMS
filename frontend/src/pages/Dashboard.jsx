import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import MainLayout from '../components/layout/MainLayout'
import TrainerDashboard from '../components/trainer/TrainerDashboard'
import StatCard from '../components/dashboard/StatCard'
import BreakdownCard from '../components/dashboard/BreakdownCard'
import ActivityRow from '../components/dashboard/ActivityRow'
import AwardList from '../components/recognition/AwardList'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const statCards = [
  { title: 'Employees', key: 'employees', icon: 'fa-users', iconBg: 'bg-slate-100', iconColor: 'text-slate-700', accent: 'bg-slate-800', helper: 'People in the organization' },
  { title: 'Active goals', key: 'active_goals', icon: 'fa-bullseye', iconBg: 'bg-blue-50', iconColor: 'text-blue-700', accent: 'bg-blue-600', helper: 'Currently being tracked' },
  { title: 'Reviews', key: 'performance_reviews', icon: 'fa-chart-line', iconBg: 'bg-violet-50', iconColor: 'text-violet-700', accent: 'bg-violet-600', helper: 'Across all review cycles' },
  { title: 'Courses', key: 'published_courses', icon: 'fa-book-open', iconBg: 'bg-teal-50', iconColor: 'text-teal-700', accent: 'bg-teal-600', helper: 'Published learning content' },
  { title: 'Trainings', key: 'trainings', icon: 'fa-chalkboard-user', iconBg: 'bg-amber-50', iconColor: 'text-amber-700', accent: 'bg-amber-500', helper: 'Available training programs' },
  { title: 'Recognitions', key: 'recognitions', icon: 'fa-award', iconBg: 'bg-orange-50', iconColor: 'text-orange-700', accent: 'bg-orange-500', helper: 'Recognition moments shared' },
  { title: 'Vacant positions', key: 'vacant_positions', icon: 'fa-user-clock', iconBg: 'bg-red-50', iconColor: 'text-red-700', accent: 'bg-red-500', helper: 'Open seats on job positions' },
]

const breakdownItems = [
  { title: 'Goal Status', key: 'goals', empty: 'No goals yet' },
  { title: 'Review Status', key: 'performance_reviews', empty: 'No reviews yet' },
  { title: 'Recognition Status', key: 'recognitions', empty: 'No recognitions yet' },
]

// Self-service version of the snapshot — same `counts` keys the API now
// scopes to the signed-in employee.
const employeeStatCards = [
  { title: 'My goals', key: 'active_goals', icon: 'fa-bullseye', iconBg: 'bg-blue-50', iconColor: 'text-blue-700', accent: 'bg-blue-600', helper: 'Currently being tracked' },
  { title: 'My reviews', key: 'performance_reviews', icon: 'fa-chart-line', iconBg: 'bg-violet-50', iconColor: 'text-violet-700', accent: 'bg-violet-600', helper: 'Across your review cycles' },
  { title: 'Courses', key: 'enrollments', icon: 'fa-book-open', iconBg: 'bg-teal-50', iconColor: 'text-teal-700', accent: 'bg-teal-600', helper: 'Enrollments so far' },
  { title: 'Sessions attended', key: 'sessions_attended', icon: 'fa-chalkboard-user', iconBg: 'bg-amber-50', iconColor: 'text-amber-700', accent: 'bg-amber-500', helper: 'Present or late' },
  { title: 'Recognitions', key: 'recognitions', icon: 'fa-award', iconBg: 'bg-orange-50', iconColor: 'text-orange-700', accent: 'bg-orange-500', helper: 'Received by you' },
  { title: 'Certificates', key: 'certificates', icon: 'fa-certificate', iconBg: 'bg-emerald-50', iconColor: 'text-emerald-700', accent: 'bg-emerald-600', helper: 'Earned so far' },
]

const quickLinks = [
  { label: 'Manage goals', to: '/goals', icon: 'fa-bullseye' },
  { label: 'Review employees', to: '/employees', icon: 'fa-users' },
  { label: 'Open reports', to: '/reports', icon: 'fa-chart-column' },
]

function getScoreMeta(score) {
  if (score >= 90) return { label: 'Excellent', className: 'bg-emerald-50 text-emerald-700', icon: 'bi-trophy-fill' }
  if (score >= 75) return { label: 'Strong', className: 'bg-blue-50 text-blue-700', icon: 'bi-hand-thumbs-up-fill' }
  if (score >= 60) return { label: 'On track', className: 'bg-amber-50 text-amber-700', icon: 'bi-star-half' }
  if (score > 0) return { label: 'Needs attention', className: 'bg-red-50 text-red-700', icon: 'bi-exclamation-triangle-fill' }
  return { label: 'No score yet', className: 'bg-slate-100 text-slate-600', icon: 'bi-dash-circle' }
}

function ActivitySkeleton() {
  return Array.from({ length: 4 }, (_, index) => (
    <tr key={index}>
      <td colSpan="5" className="py-3">
        <div className="h-9 animate-pulse rounded-lg bg-slate-100" />
      </td>
    </tr>
  ))
}

export default function Dashboard() {
  const { user, roles } = useAuthStore()
  const roleNames = (Array.isArray(roles) ? roles : []).map((role) => (typeof role === 'string' ? role : role?.name))
  // A trainer without Admin rights gets their own dashboard instead of this one.
  const isTrainerOnly = roleNames.includes('Trainer') && !roleNames.includes('Admin')
  // The hero shortcuts are management actions — hide them from employees.
  const isEmployeeOnly = roleNames.includes('Employee') && !roleNames.includes('Admin') && !roleNames.includes('Trainer')

  const { data, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => {
      const { data } = await api.get('/reports/dashboard')
      return data
    },
    enabled: !isTrainerOnly,
  })

  // What the signed-in person themselves has been granted.
  const { data: myAwards } = useQuery({
    queryKey: ['recognitions', 'mine'],
    queryFn: async () => (await api.get('/recognitions?mine=1&status=approved&per_page=12')).data,
    enabled: !isTrainerOnly,
  })
  const awards = myAwards?.data || []

  const counts = data?.counts || {}
  const breakdowns = data?.breakdowns || {}
  const activities = data?.recent_activities || []
  const avgScore = Number(data?.avg_performance_score ?? 0)
  const scoreMeta = getScoreMeta(avgScore)
  const scoreProgress = Math.min(100, Math.max(0, avgScore))
  const firstName = user?.name?.split(' ')[0] || 'User'
  const today = new Intl.DateTimeFormat('en', { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date())

  if (isTrainerOnly) return <TrainerDashboard />

  return (
    <MainLayout>
      <div className="space-y-6">
        <section className="overflow-hidden rounded-xl bg-brand-dark text-white shadow-sm" aria-labelledby="dashboard-title">
          <div className="grid gap-6 px-5 py-6 sm:px-7 lg:grid-cols-[1fr_auto] lg:items-center">
            <div>
              <p className="text-xs font-semibold uppercase tracking-[0.18em] text-blue-200">{isEmployeeOnly ? 'Your overview' : 'Organization overview'}</p>
              <h1 id="dashboard-title" className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">Welcome back, {firstName}</h1>
              <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-300">{isEmployeeOnly ? 'Track your goals, learning, and performance from one place.' : 'Monitor performance, development, and workforce activity from one place.'}</p>
              <p className="mt-4 flex items-center gap-2 text-xs font-medium text-slate-400">
                <i className="fa-regular fa-calendar" aria-hidden="true" />
                {today}
              </p>
            </div>
            {!isEmployeeOnly && (
              <nav className="flex flex-wrap gap-2" aria-label="Dashboard shortcuts">
                {quickLinks.map((item) => (
                  <Link key={item.to} to={item.to} className="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3.5 py-2.5 text-xs font-semibold text-white transition hover:border-white/25 hover:bg-white/15 focus:outline-none focus:ring-2 focus:ring-blue-300">
                    <i className={`fa-solid ${item.icon}`} aria-hidden="true" />
                    {item.label}
                  </Link>
                ))}
              </nav>
            )}
          </div>
        </section>

        {isError && (
          <div className="flex flex-col gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 sm:flex-row sm:items-center sm:justify-between" role="alert">
            <div className="flex items-start gap-3">
              <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
              <div>
                <p className="font-semibold">Dashboard data could not be loaded</p>
                <p className="mt-0.5 text-red-700">{error?.response?.data?.message || 'Please check the connection and try again.'}</p>
              </div>
            </div>
            <button type="button" onClick={() => refetch()} className="inline-flex items-center justify-center gap-2 rounded-lg border border-red-300 bg-white px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-red-300">
              <i className={`fa-solid fa-rotate-right ${isFetching ? 'animate-spin' : ''}`} aria-hidden="true" />
              Try again
            </button>
          </div>
        )}

        <section aria-labelledby="overview-heading">
          <div className="mb-3 flex items-end justify-between gap-4">
            <div>
              <h2 id="overview-heading" className="text-base font-semibold text-slate-900">{isEmployeeOnly ? 'Your snapshot' : 'Workforce snapshot'}</h2>
              <p className="mt-0.5 text-xs text-slate-500">{isEmployeeOnly ? 'Your goals, learning, and recognition' : 'Key indicators across the organization'}</p>
            </div>
            {isFetching && !isLoading && <span className="text-xs font-medium text-slate-400">Refreshing data...</span>}
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {(isEmployeeOnly ? employeeStatCards : statCards).map(({ key, ...stat }) => <StatCard key={key} {...stat} value={counts[key] ?? data?.[key] ?? 0} isLoading={isLoading} />)}
          </div>
        </section>

        <section aria-label="Performance overview">
          <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div className="flex items-start justify-between gap-4">
              <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Performance health</p>
                <h2 className="mt-1 text-base font-semibold text-slate-900">{isEmployeeOnly ? 'Your average review score' : 'Average review score'}</h2>
              </div>
              <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${scoreMeta.className}`}>
                <i className={`bi ${scoreMeta.icon}`} aria-hidden="true" />
                {scoreMeta.label}
              </span>
            </div>

            <div className="mt-6 flex flex-col items-center gap-5 sm:flex-row">
              <div className="relative h-32 w-32 flex-shrink-0">
                <svg viewBox="0 0 128 128" className="h-full w-full -rotate-90" aria-hidden="true">
                  <circle cx="64" cy="64" r="52" fill="none" stroke="#e2e8f0" strokeWidth="10" />
                  <circle cx="64" cy="64" r="52" fill="none" stroke="#1e3a8a" strokeWidth="10" strokeLinecap="round" strokeDasharray={2 * Math.PI * 52} strokeDashoffset={2 * Math.PI * 52 * (1 - scoreProgress / 100)} className="transition-all duration-700" />
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center">
                  <span className="text-3xl font-bold text-slate-900">{isLoading ? '—' : avgScore.toFixed(1)}</span>
                  <span className="text-xs font-medium text-slate-400">out of 100</span>
                </div>
              </div>
              <div className="grid w-full grid-cols-3 gap-2">
                {[
                  ['Completed', counts.completed_reviews],
                  ['Pending', counts.pending_reviews],
                  ['Total', counts.performance_reviews],
                ].map(([label, value]) => (
                  <div key={label} className="rounded-lg border border-slate-100 bg-slate-50 px-2 py-3 text-center">
                    <p className="text-lg font-bold tabular-nums text-slate-900">{isLoading ? '—' : value ?? 0}</p>
                    <p className="mt-1 text-[11px] font-medium text-slate-500">{label}</p>
                  </div>
                ))}
              </div>
            </div>
          </article>
        </section>

        {awards.length > 0 && (
          <section aria-labelledby="my-awards-heading" className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="mb-3 flex items-center justify-between gap-3">
              <div>
                <h2 id="my-awards-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-award mr-2 text-amber-500" aria-hidden="true" />Your badges and recognition</h2>
                <p className="mt-0.5 text-xs text-slate-500">{myAwards.summary?.total_points ?? 0} points from {myAwards.total ?? awards.length} {(myAwards.total ?? awards.length) === 1 ? 'award' : 'awards'}</p>
              </div>
              <Link to="/recognitions" className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:text-blue-700">All recognition<i className="fa-solid fa-arrow-right" aria-hidden="true" /></Link>
            </div>
            <AwardList awards={awards} />
          </section>
        )}

        <section aria-labelledby="distribution-heading">
          <div className="mb-3">
            <h2 id="distribution-heading" className="text-base font-semibold text-slate-900">Status distributions</h2>
            <p className="mt-0.5 text-xs text-slate-500">Progress across {isEmployeeOnly ? 'your ' : ''}goals, reviews, and recognition</p>
          </div>
          <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
            {breakdownItems.map((item) => (
              <BreakdownCard key={item.key} title={item.title} breakdown={breakdowns[item.key] || {}} empty={item.empty} isLoading={isLoading} />
            ))}
          </div>
        </section>

        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="activity-heading">
          <header className="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6">
            <div>
              <h2 id="activity-heading" className="text-base font-semibold text-slate-900">Recent activity</h2>
              <p className="mt-0.5 text-xs text-slate-500">{isEmployeeOnly ? 'Your latest updates' : 'Latest updates across performance and development'}</p>
            </div>
            {!isEmployeeOnly && (
              <Link to="/reports" className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-300">
                View reports
                <i className="fa-solid fa-arrow-right" aria-hidden="true" />
              </Link>
            )}
          </header>
          <div className="overflow-x-auto px-5 pb-2 sm:px-6">
            <table className="w-full min-w-[760px] text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                  <th className="py-3 pr-4">Type</th>
                  <th className="py-3 pr-4">Employee</th>
                  <th className="py-3 pr-4">Activity</th>
                  <th className="py-3 pr-4">Date</th>
                  <th className="py-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {isLoading ? (
                  <ActivitySkeleton />
                ) : activities.length === 0 ? (
                  <tr><td colSpan="5" className="py-12 text-center"><i className="fa-regular fa-clock text-xl text-slate-300" aria-hidden="true" /><p className="mt-2 text-sm font-medium text-slate-600">No recent activity</p><p className="mt-1 text-xs text-slate-400">New updates will appear here.</p></td></tr>
                ) : (
                  activities.map((item) => <ActivityRow key={item.id} item={item} />)
                )}
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </MainLayout>
  )
}
