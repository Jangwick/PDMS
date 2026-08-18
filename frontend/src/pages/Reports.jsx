import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

const reportStats = [
  {
    title: 'Employees',
    key: 'employees',
    icon: 'fa-users',
    iconBg: 'bg-brand-dark',
    iconColor: 'text-white',
  },
  {
    title: 'Goals',
    key: 'goals',
    icon: 'fa-bullseye',
    iconBg: 'bg-brand-blue',
    iconColor: 'text-white',
  },
  {
    title: 'Courses',
    key: 'courses',
    icon: 'fa-book-open',
    iconBg: 'bg-brand-light-orange',
    iconColor: 'text-brand-orange',
  },
  {
    title: 'Trainings',
    key: 'trainings',
    icon: 'fa-chalkboard-user',
    iconBg: 'bg-emerald-100',
    iconColor: 'text-emerald-600',
  },
  {
    title: 'Recognitions',
    key: 'recognitions',
    icon: 'fa-award',
    iconBg: 'bg-orange-100',
    iconColor: 'text-orange-600',
  },
]

const typeColors = {
  goal: 'bg-blue-50 text-brand-blue',
  performance_review: 'bg-purple-50 text-purple-600',
  recognition: 'bg-orange-50 text-orange-600',
}

const typeLabels = {
  goal: 'Goal',
  performance_review: 'Performance Review',
  recognition: 'Recognition',
}

export default function Reports() {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['reports', 'dashboard'],
    queryFn: async () => {
      const { data } = await api.get('/reports/dashboard')
      return data
    },
  })

  const counts = data?.counts || {}
  const activities = data?.recent_activities || []
  const avgScore = data?.avg_performance_score || 0

  const stats = reportStats.map((s) => ({
    ...s,
    value: counts[s.key] ?? 0,
  }))

  return (
    <MainLayout>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-slate-800">Reports</h1>
        <p className="text-sm text-slate-500 mt-1">
          Organization-wide overview and recent activity.
        </p>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4 mb-6">
        {stats.map((stat, index) => (
          <div
            key={index}
            className="bg-white rounded-xl p-4 border border-slate-200 shadow-sm flex items-center gap-4"
          >
            <div
              className={`w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 ${stat.iconBg} ${stat.iconColor}`}
            >
              <i className={`fa-solid ${stat.icon} text-lg`}></i>
            </div>
            <div>
              <p className="text-xs font-medium text-slate-500 mb-1">
                {stat.title}
              </p>
              <h3 className="text-2xl font-bold text-slate-800">
                {isLoading ? '-' : stat.value}
              </h3>
            </div>
          </div>
        ))}
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 flex items-center gap-4">
          <div className="w-12 h-12 rounded-full bg-blue-50 text-brand-blue flex items-center justify-center flex-shrink-0">
            <i className="fa-solid fa-chart-line text-lg"></i>
          </div>
          <div>
            <p className="text-xs font-medium text-slate-500 mb-1">
              Avg. Performance Score
            </p>
            <h3 className="text-2xl font-bold text-slate-800">
              {isLoading ? '-' : avgScore}
            </h3>
          </div>
        </div>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div className="flex justify-between items-center mb-4">
          <h2 className="text-base font-semibold text-slate-800">
            Recent Activity
          </h2>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">
                <th className="pb-3 pr-4">Type</th>
                <th className="pb-3 pr-4">Description</th>
                <th className="pb-3">Date</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="3" className="py-6 text-center text-slate-500">
                    Loading...
                  </td>
                </tr>
              ) : isError ? (
                <tr>
                  <td colSpan="3" className="py-6 text-center text-red-500">
                    {error?.response?.data?.message || 'Error loading reports.'}
                  </td>
                </tr>
              ) : activities.length === 0 ? (
                <tr>
                  <td colSpan="3" className="py-6 text-center text-slate-500">
                    No recent activity.
                  </td>
                </tr>
              ) : (
                activities.map((item, index) => (
                  <tr key={index} className="hover:bg-slate-50">
                    <td className="py-3 pr-4">
                      <span
                        className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                          typeColors[item.type] || 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {typeLabels[item.type] || item.type}
                      </span>
                    </td>
                    <td className="py-3 pr-4 text-slate-600">
                      {item.description}
                    </td>
                    <td className="py-3 text-slate-500">
                      {item.created_at
                        ? new Date(item.created_at).toLocaleString()
                        : '-'}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </MainLayout>
  )
}
