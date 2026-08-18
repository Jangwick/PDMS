import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const defaultStats = [
  { title: 'Total Employees', key: 'employees', icon: 'fa-users', iconBg: 'bg-brand-dark', iconColor: 'text-white' },
  { title: 'Active Goals', key: 'goals', icon: 'fa-bullseye', iconBg: 'bg-brand-blue', iconColor: 'text-white' },
  { title: 'In Training', key: 'trainings', icon: 'fa-chalkboard-user', iconBg: 'bg-brand-light-orange', iconColor: 'text-brand-orange' },
  { title: 'Recognitions', key: 'recognitions', icon: 'fa-award', iconBg: 'bg-orange-100', iconColor: 'text-orange-600' },
]

export default function Dashboard() {
  const { user } = useAuthStore()

  const { data, isLoading } = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => {
      const { data } = await api.get('/reports/dashboard')
      return data
    },
  })

  const counts = data?.counts || {}
  const activities = data?.recent_activities || []

  const stats = defaultStats.map((s) => ({
    ...s,
    value: counts[s.key] ?? 0,
  }))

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
        <button className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2 w-fit">
          <i className="fa-solid fa-plus text-xs"></i>
          Add New
          <i className="fa-solid fa-chevron-down text-xs ml-1 opacity-70"></i>
        </button>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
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

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div className="flex justify-between items-center mb-4">
          <h2 className="text-base font-semibold text-slate-800">
            Recent Activity
          </h2>
          <a
            href="#"
            className="text-xs text-brand-blue font-medium hover:underline"
          >
            View All
          </a>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">
                <th className="pb-3 pr-4">Employee</th>
                <th className="pb-3 pr-4">Activity</th>
                <th className="pb-3 pr-4">Date</th>
                <th className="pb-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-slate-500">
                    Loading...
                  </td>
                </tr>
              ) : activities.length === 0 ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-slate-500">
                    No recent activity.
                  </td>
                </tr>
              ) : (
                activities.map((item) => (
                  <tr key={item.id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4 font-medium text-slate-800">
                      {item.employee}
                    </td>
                    <td className="py-3 pr-4 text-slate-600">{item.activity}</td>
                    <td className="py-3 pr-4 text-slate-500">{item.date}</td>
                    <td className="py-3">
                      <span
                        className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${item.statusColor}`}
                      >
                        {item.status}
                      </span>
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
