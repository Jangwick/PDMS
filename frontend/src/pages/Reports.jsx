import { useQuery } from '@tanstack/react-query'
import {
  PieChart,
  Pie,
  Cell,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
} from 'recharts'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

const reportStats = [
  { title: 'Employees', key: 'employees', subKey: 'active_employees', icon: 'bi-people-fill', iconBg: 'bg-brand-dark', iconColor: 'text-white' },
  { title: 'Goals', key: 'goals', subKey: 'active_goals', icon: 'bi-bullseye', iconBg: 'bg-brand-blue', iconColor: 'text-white' },
  { title: 'Courses', key: 'courses', subKey: 'published_courses', icon: 'bi-book-fill', iconBg: 'bg-brand-light-orange', iconColor: 'text-brand-orange' },
  { title: 'Trainings', key: 'trainings', subKey: null, icon: 'bi-easel-fill', iconBg: 'bg-emerald-100', iconColor: 'text-emerald-600' },
  { title: 'Recognitions', key: 'recognitions', subKey: 'approved_recognitions', icon: 'bi-award-fill', iconBg: 'bg-orange-100', iconColor: 'text-orange-600' },
  { title: 'Reviews', key: 'performance_reviews', subKey: 'completed_reviews', icon: 'bi-clipboard-check-fill', iconBg: 'bg-purple-100', iconColor: 'text-purple-600' },
  { title: 'KPIs', key: 'kpis', subKey: 'active_kpis', icon: 'bi-speedometer2', iconBg: 'bg-blue-100', iconColor: 'text-brand-blue' },
  { title: 'Competencies', key: 'competencies', subKey: null, icon: 'bi-puzzle-fill', iconBg: 'bg-teal-100', iconColor: 'text-teal-600' },
]

const typeColors = {
  goal: 'bg-blue-50 text-brand-blue',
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

const PIE_COLORS = ['#1e3a8a', '#2563eb', '#f59e0b', '#10b981', '#8b5cf6', '#ef4444', '#06b6d4', '#ec4899']

function ChartCard({ title, children, height = 280 }) {
  return (
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
      <h3 className="text-sm font-semibold text-slate-800 mb-4">{title}</h3>
      <div style={{ height }}>
        {children}
      </div>
    </div>
  )
}

function EmptyChart() {
  return (
    <div className="flex items-center justify-center h-full text-sm text-slate-400">
      No data available
    </div>
  )
}

export default function Reports() {
  const { data: dashboard, isLoading: dashLoading } = useQuery({
    queryKey: ['reports', 'dashboard'],
    queryFn: async () => {
      const { data } = await api.get('/reports/dashboard')
      return data
    },
  })

  const { data: charts, isLoading: chartsLoading } = useQuery({
    queryKey: ['reports', 'charts'],
    queryFn: async () => {
      const { data } = await api.get('/reports/charts')
      return data
    },
  })

  const counts = dashboard?.counts || {}
  const activities = dashboard?.recent_activities || []
  const avgScore = dashboard?.avg_performance_score || 0

  const stats = reportStats.map((s) => ({
    ...s,
    value: counts[s.key] ?? 0,
    subValue: s.subKey ? counts[s.subKey] ?? 0 : null,
  }))

  const empByDept = charts?.employees_by_department || []
  const recByCategory = charts?.recognitions_by_category || []
  const recByStatus = charts?.recognitions_by_status || {}
  const trainingByStatus = charts?.training_sessions_by_status || {}
  const coursesByPub = charts?.courses_by_publication || []
  const successionReadiness = charts?.succession_readiness || []
  const enrollmentStats = charts?.enrollment_stats || []
  const perfDist = charts?.performance_distribution || []

  // Convert status objects to arrays for charts
  const recByStatusArr = Object.entries(recByStatus).map(([name, value]) => ({ name, value }))
  const trainingByStatusArr = Object.entries(trainingByStatus).map(([name, value]) => ({ name, value }))

  return (
    <MainLayout>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-slate-800">Reports & Analytics</h1>
        <p className="text-sm text-slate-500 mt-1">
          Organization-wide overview, trends, and insights.
        </p>
      </div>

      {/* Stat Cards */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        {stats.map((stat, index) => (
          <div key={index} className="bg-white rounded-xl p-4 border border-slate-200 shadow-sm flex items-center gap-3">
            <div className={`w-11 h-11 rounded-full flex items-center justify-center flex-shrink-0 ${stat.iconBg} ${stat.iconColor}`}>
              <i className={`bi ${stat.icon} text-lg`}></i>
            </div>
            <div className="min-w-0">
              <p className="text-xs font-medium text-slate-500 truncate">{stat.title}</p>
              <h3 className="text-xl font-bold text-slate-800">
                {dashLoading ? '-' : stat.value}
              </h3>
              {stat.subValue !== null && (
                <p className="text-xs text-slate-400">
                  {stat.subValue} active
                </p>
              )}
            </div>
          </div>
        ))}
      </div>

      {/* Avg Performance Score Banner */}
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 flex items-center gap-4">
          <div className="w-12 h-12 rounded-full bg-blue-50 text-brand-blue flex items-center justify-center flex-shrink-0">
            <i className="bi bi-graph-up-arrow text-lg"></i>
          </div>
          <div>
            <p className="text-xs font-medium text-slate-500 mb-1">Avg. Performance Score</p>
            <h3 className="text-2xl font-bold text-slate-800">{dashLoading ? '-' : avgScore}</h3>
          </div>
        </div>
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 flex items-center gap-4">
          <div className="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center flex-shrink-0">
            <i className="bi bi-trophy-fill text-lg"></i>
          </div>
          <div>
            <p className="text-xs font-medium text-slate-500 mb-1">Approved Recognitions</p>
            <h3 className="text-2xl font-bold text-slate-800">{dashLoading ? '-' : counts.approved_recognitions ?? 0}</h3>
          </div>
        </div>
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 flex items-center gap-4">
          <div className="w-12 h-12 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center flex-shrink-0">
            <i className="bi bi-lightning-charge-fill text-lg"></i>
          </div>
          <div>
            <p className="text-xs font-medium text-slate-500 mb-1">Critical Succession Positions</p>
            <h3 className="text-2xl font-bold text-slate-800">{dashLoading ? '-' : counts.succession_positions ?? 0}</h3>
          </div>
        </div>
      </div>

      {/* Charts Row 1 */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <ChartCard title="Employees by Department">
          {chartsLoading || empByDept.length === 0 ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={empByDept}
                  dataKey="value"
                  nameKey="name"
                  cx="50%"
                  cy="50%"
                  outerRadius={90}
                  label={(entry) => `${entry.name}: ${entry.value}`}
                >
                  {empByDept.map((_, index) => (
                    <Cell key={index} fill={PIE_COLORS[index % PIE_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          )}
        </ChartCard>

        <ChartCard title="Recognitions by Category">
          {chartsLoading || recByCategory.length === 0 ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={recByCategory} margin={{ top: 5, right: 10, left: 0, bottom: 5 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="#f1f5f9" />
                <XAxis dataKey="name" tick={{ fontSize: 11 }} interval={0} angle={-15} textAnchor="end" height={60} />
                <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                <Tooltip />
                <Bar dataKey="value" fill="#f59e0b" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </ChartCard>
      </div>

      {/* Charts Row 2 */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <ChartCard title="Recognitions by Status" height={240}>
          {chartsLoading || recByStatusArr.length === 0 ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={recByStatusArr}
                  dataKey="value"
                  nameKey="name"
                  cx="50%"
                  cy="50%"
                  outerRadius={70}
                  label={(entry) => `${entry.name}: ${entry.value}`}
                >
                  {recByStatusArr.map((_, index) => (
                    <Cell key={index} fill={PIE_COLORS[index % PIE_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          )}
        </ChartCard>

        <ChartCard title="Training Sessions by Status" height={240}>
          {chartsLoading || trainingByStatusArr.length === 0 ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={trainingByStatusArr}
                  dataKey="value"
                  nameKey="name"
                  cx="50%"
                  cy="50%"
                  outerRadius={70}
                  label={(entry) => `${entry.name}: ${entry.value}`}
                >
                  {trainingByStatusArr.map((_, index) => (
                    <Cell key={index} fill={PIE_COLORS[index % PIE_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          )}
        </ChartCard>

        <ChartCard title="Courses by Publication" height={240}>
          {chartsLoading || coursesByPub.length === 0 ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={coursesByPub}
                  dataKey="value"
                  nameKey="name"
                  cx="50%"
                  cy="50%"
                  outerRadius={70}
                  label={(entry) => `${entry.name}: ${entry.value}`}
                >
                  {coursesByPub.map((_, index) => (
                    <Cell key={index} fill={PIE_COLORS[index % PIE_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          )}
        </ChartCard>
      </div>

      {/* Charts Row 3 */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <ChartCard title="Succession Readiness Distribution">
          {chartsLoading || successionReadiness.length === 0 ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={successionReadiness} margin={{ top: 5, right: 10, left: 0, bottom: 5 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="#f1f5f9" />
                <XAxis dataKey="name" tick={{ fontSize: 11 }} />
                <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                <Tooltip />
                <Bar dataKey="value" fill="#8b5cf6" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </ChartCard>

        <ChartCard title="Performance Score Distribution">
          {chartsLoading || perfDist.every((d) => d.value === 0) ? (
            <EmptyChart />
          ) : (
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={perfDist} margin={{ top: 5, right: 10, left: 0, bottom: 5 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="#f1f5f9" />
                <XAxis dataKey="name" tick={{ fontSize: 10 }} interval={0} angle={-15} textAnchor="end" height={60} />
                <YAxis allowDecimals={false} tick={{ fontSize: 11 }} />
                <Tooltip />
                <Bar dataKey="value" fill="#2563eb" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </ChartCard>
      </div>

      {/* Enrollment Stats */}
      {enrollmentStats.length > 0 && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
          <ChartCard title="Course Enrollment Status">
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={enrollmentStats}
                  dataKey="value"
                  nameKey="name"
                  cx="50%"
                  cy="50%"
                  outerRadius={90}
                  label={(entry) => `${entry.name}: ${entry.value}`}
                >
                  {enrollmentStats.map((_, index) => (
                    <Cell key={index} fill={PIE_COLORS[index % PIE_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip />
              </PieChart>
            </ResponsiveContainer>
          </ChartCard>
        </div>
      )}

      {/* Recent Activity */}
      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-slate-800 mb-4">Recent Activity</h2>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">
                <th className="pb-3 pr-4">Type</th>
                <th className="pb-3 pr-4">Description</th>
                <th className="pb-3 pr-4">Employee</th>
                <th className="pb-3">Date</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {dashLoading ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : activities.length === 0 ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-slate-500">No recent activity.</td>
                </tr>
              ) : (
                activities.map((item, index) => (
                  <tr key={index} className="hover:bg-slate-50">
                    <td className="py-3 pr-4">
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${typeColors[item.type] || 'bg-slate-100 text-slate-600'}`}>
                        {typeLabels[item.type] || item.type}
                      </span>
                    </td>
                    <td className="py-3 pr-4 text-slate-600">{item.description}</td>
                    <td className="py-3 pr-4 text-slate-500">{item.employee || '-'}</td>
                    <td className="py-3 text-slate-500">
                      {item.created_at ? new Date(item.created_at).toLocaleString() : '-'}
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
