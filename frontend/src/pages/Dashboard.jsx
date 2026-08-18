import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import StatCard from '../components/dashboard/StatCard'
import BreakdownCard from '../components/dashboard/BreakdownCard'
import ActivityRow from '../components/dashboard/ActivityRow'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const statCards = [
  { title: 'Total Employees', key: 'employees', icon: 'fa-users', iconBg: 'bg-brand-dark', iconColor: 'text-white' },
  { title: 'Active Goals', key: 'active_goals', icon: 'fa-bullseye', iconBg: 'bg-brand-blue', iconColor: 'text-white' },
  { title: 'Performance Reviews', key: 'performance_reviews', icon: 'fa-chart-line', iconBg: 'bg-purple-600', iconColor: 'text-white' },
  { title: 'Published Courses', key: 'published_courses', icon: 'fa-book-open', iconBg: 'bg-teal-600', iconColor: 'text-white' },
  { title: 'Trainings', key: 'trainings', icon: 'fa-chalkboard-user', iconBg: 'bg-brand-light-orange', iconColor: 'text-brand-orange' },
  { title: 'Recognitions', key: 'recognitions', icon: 'fa-award', iconBg: 'bg-orange-100', iconColor: 'text-orange-600' },
]

const breakdownItems = [
  { title: 'Goal Status', key: 'goals', empty: 'No goals yet' },
  { title: 'Review Status', key: 'performance_reviews', empty: 'No reviews yet' },
  { title: 'Recognition Status', key: 'recognitions', empty: 'No recognitions yet' },
]

export default function Dashboard() {
  const { user } = useAuthStore()

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => {
      const { data } = await api.get('/reports/dashboard')
      return data
    },
  })

  const counts = data?.counts || {}
  const breakdowns = data?.breakdowns || {}
  const activities = data?.recent_activities || []
  const avgScore = data?.avg_performance_score ?? 0

  return (
    <MainLayout>
      <div className="flex flex-col md:flex-row md:justify-between md:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800 flex items-center gap-2">
            Welcome back, {user?.name?.split(' ')[0] || 'User'}!
          </h1>
          <p className="text-sm text-slate-500 mt-1">
            Here's what is happening in your organization today.
          </p>
        </div>
      </div>

      {isError && (
        <div className="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 text-red-600 text-sm flex items-center gap-2">
          <i className="fa-solid fa-circle-exclamation"></i>
          {error?.response?.data?.message || 'Failed to load dashboard data.'}
        </div>
      )}

      <section className="mb-6" aria-label="Overview statistics">
        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
          {statCards.map((stat) => (
            <StatCard
              key={stat.key}
              title={stat.title}
              value={counts[stat.key] ?? 0}
              icon={stat.icon}
              iconBg={stat.iconBg}
              iconColor={stat.iconColor}
              isLoading={isLoading}
            />
          ))}
        </div>
      </section>

      <section className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6" aria-label="Breakdowns and performance">
        {breakdownItems.map((item) => (
          <BreakdownCard
            key={item.key}
            title={item.title}
            breakdown={breakdowns[item.key] || {}}
            empty={item.empty}
            isLoading={isLoading}
          />
        ))}
      </section>

      <section className="mb-6" aria-label="Performance score">
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          {/* Gradient header strip */}
          <div className="h-1.5 bg-gradient-to-r from-brand-blue via-purple-500 to-emerald-500"></div>

          <div className="p-6">
            <div className="flex flex-col md:flex-row md:items-center gap-6">
              {/* Circular gauge */}
              <div className="relative flex-shrink-0 mx-auto md:mx-0">
                <svg width="140" height="140" viewBox="0 0 140 140" className="-rotate-90">
                  <circle cx="70" cy="70" r="60" fill="none" stroke="#f1f5f9" strokeWidth="12" />
                  <circle
                    cx="70"
                    cy="70"
                    r="60"
                    fill="none"
                    stroke="url(#scoreGradient)"
                    strokeWidth="12"
                    strokeLinecap="round"
                    strokeDasharray={2 * Math.PI * 60}
                    strokeDashoffset={2 * Math.PI * 60 * (1 - Math.min(avgScore, 100) / 100)}
                    className="transition-all duration-700"
                  />
                  <defs>
                    <linearGradient id="scoreGradient" x1="0%" y1="0%" x2="100%" y2="100%">
                      <stop offset="0%" stopColor="#2563eb" />
                      <stop offset="50%" stopColor="#8b5cf6" />
                      <stop offset="100%" stopColor="#10b981" />
                    </linearGradient>
                  </defs>
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center">
                  <span className="text-3xl font-bold text-slate-800">
                    {isLoading ? '-' : avgScore}
                  </span>
                  <span className="text-xs text-slate-400 font-medium">out of 100</span>
                </div>
              </div>

              {/* Score details */}
              <div className="flex-1 text-center md:text-left">
                <h2 className="text-base font-semibold text-slate-800 mb-1">Average Performance Score</h2>
                <p className="text-sm text-slate-500 mb-4">
                  Average across all completed performance reviews.
                </p>

                {/* Rating badge */}
                <div className="flex items-center justify-center md:justify-start gap-2 mb-4">
                  {(() => {
                    const score = avgScore
                    let rating, color, icon
                    if (score >= 90) { rating = 'Excellent'; color = 'bg-emerald-100 text-emerald-700'; icon = 'bi-trophy-fill' }
                    else if (score >= 75) { rating = 'Good'; color = 'bg-blue-100 text-brand-blue'; icon = 'bi-hand-thumbs-up-fill' }
                    else if (score >= 60) { rating = 'Fair'; color = 'bg-amber-100 text-amber-700'; icon = 'bi-star-half' }
                    else if (score > 0) { rating = 'Needs Improvement'; color = 'bg-red-100 text-red-700'; icon = 'bi-exclamation-triangle-fill' }
                    else { rating = 'No Data'; color = 'bg-slate-100 text-slate-500'; icon = 'bi-dash-circle' }
                    return (
                      <span className={`inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold ${color}`}>
                        <i className={`bi ${icon}`}></i>
                        {rating}
                      </span>
                    )
                  })()}
                </div>

                {/* Stats row */}
                <div className="grid grid-cols-3 gap-3">
                  <div className="bg-slate-50 rounded-lg p-3 text-center">
                    <p className="text-xs text-slate-500 mb-1">Completed</p>
                    <p className="text-lg font-bold text-slate-800">
                      {isLoading ? '-' : counts.completed_reviews ?? 0}
                    </p>
                  </div>
                  <div className="bg-slate-50 rounded-lg p-3 text-center">
                    <p className="text-xs text-slate-500 mb-1">Pending</p>
                    <p className="text-lg font-bold text-slate-800">
                      {isLoading ? '-' : counts.pending_reviews ?? 0}
                    </p>
                  </div>
                  <div className="bg-slate-50 rounded-lg p-3 text-center">
                    <p className="text-xs text-slate-500 mb-1">Total</p>
                    <p className="text-lg font-bold text-slate-800">
                      {isLoading ? '-' : counts.performance_reviews ?? 0}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section className="bg-white rounded-xl border border-slate-200 shadow-sm p-5" aria-label="Recent activity">
        <div className="flex justify-between items-center mb-4">
          <h2 className="text-base font-semibold text-slate-800">Recent Activity</h2>
          <a href="#" className="text-xs text-brand-blue font-medium hover:underline">
            View All
          </a>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">
                <th className="pb-3 pr-4">Type</th>
                <th className="pb-3 pr-4">Employee</th>
                <th className="pb-3 pr-4">Activity</th>
                <th className="pb-3 pr-4">Date</th>
                <th className="pb-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : activities.length === 0 ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">No recent activity.</td>
                </tr>
              ) : (
                activities.map((item) => <ActivityRow key={item.id} item={item} />)
              )}
            </tbody>
          </table>
        </div>
      </section>
    </MainLayout>
  )
}
