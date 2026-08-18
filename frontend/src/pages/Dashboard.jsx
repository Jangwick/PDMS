import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import StatCard from '../components/dashboard/StatCard'
import BreakdownCard from '../components/dashboard/BreakdownCard'
import ActivityRow from '../components/dashboard/ActivityRow'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const statCards = [
  { title: 'Total Employees', key: 'employees', icon: 'fa-users', iconBg: 'bg-brand-dark', iconColor: 'text-white' },
  { title: 'Active Employees', key: 'active_employees', icon: 'fa-user-check', iconBg: 'bg-emerald-600', iconColor: 'text-white' },
  { title: 'Active Goals', key: 'active_goals', icon: 'fa-bullseye', iconBg: 'bg-brand-blue', iconColor: 'text-white' },
  { title: 'Completed Goals', key: 'completed_goals', icon: 'fa-check-circle', iconBg: 'bg-blue-400', iconColor: 'text-white' },
  { title: 'Performance Reviews', key: 'performance_reviews', icon: 'fa-chart-line', iconBg: 'bg-purple-600', iconColor: 'text-white' },
  { title: 'Completed Reviews', key: 'completed_reviews', icon: 'fa-clipboard-check', iconBg: 'bg-indigo-600', iconColor: 'text-white' },
  { title: 'Published Courses', key: 'published_courses', icon: 'fa-book-open', iconBg: 'bg-teal-600', iconColor: 'text-white' },
  { title: 'Trainings', key: 'trainings', icon: 'fa-chalkboard-user', iconBg: 'bg-brand-light-orange', iconColor: 'text-brand-orange' },
  { title: 'Recognitions', key: 'recognitions', icon: 'fa-award', iconBg: 'bg-orange-100', iconColor: 'text-orange-600' },
  { title: 'Approved Recognitions', key: 'approved_recognitions', icon: 'fa-thumbs-up', iconBg: 'bg-emerald-100', iconColor: 'text-emerald-600' },
  { title: 'Competencies', key: 'competencies', icon: 'fa-layer-group', iconBg: 'bg-pink-100', iconColor: 'text-pink-600' },
  { title: 'Succession Positions', key: 'succession_positions', icon: 'fa-sitemap', iconBg: 'bg-cyan-100', iconColor: 'text-cyan-600' },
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
        <a
          href="/goals"
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2 w-fit"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          Add Goal
          <i className="fa-solid fa-chevron-down text-xs ml-1 opacity-70"></i>
        </a>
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
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-base font-semibold text-slate-800">Average Performance Score</h2>
            <span className="text-2xl font-bold text-slate-800">{isLoading ? '-' : avgScore}</span>
          </div>
          <div className="w-full h-3 bg-slate-100 rounded-full overflow-hidden">
            <div
              className="h-full bg-brand-blue transition-all duration-500"
              style={{ width: `${Math.min(avgScore, 100)}%` }}
            ></div>
          </div>
          <p className="text-xs text-slate-500 mt-2">
            Average across all completed performance reviews (out of 100).
          </p>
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
