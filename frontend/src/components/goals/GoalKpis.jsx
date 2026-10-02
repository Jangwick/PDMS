import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { kpiAttainment } from '../../lib/performance'

const formatValue = (value, unit) => `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 })}${unit ? ` ${unit}` : ''}`

// The KPIs that are calculated from goals, shown where the goals are managed: creating a goal or
// updating its progress moves these numbers. An Admin sees the team average, an employee their own value.
export default function GoalKpis({ canManage }) {
  const { data, isLoading } = useQuery({
    // Under the "kpis" key so anything that refreshes KPIs refreshes this too.
    queryKey: ['kpis', 'fed-by-goals'],
    // ponytail: reads the first 100 KPIs and keeps the goal ones; add a server filter if there are ever more.
    queryFn: async () => (await api.get('/kpis?per_page=100&is_active=1')).data,
    staleTime: 0,
  })

  const kpis = (data?.data || []).filter((kpi) => String(kpi.source).startsWith('goals.'))

  if (isLoading) return <div className="h-24 animate-pulse rounded-xl border border-slate-200 bg-white" aria-busy="true" />
  // Employees with no goal KPI have nothing to see here; an Admin is told how to connect one.
  if (kpis.length === 0 && !canManage) return null

  return (
    <section aria-labelledby="goal-kpis-heading" className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 id="goal-kpis-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-bolt mr-2 text-violet-600" aria-hidden="true" />KPIs fed by these goals</h2>
          <p className="mt-0.5 text-xs text-slate-500">Calculated automatically from goal progress. Creating a goal or updating its progress changes these numbers.</p>
        </div>
        <Link to="/performance" className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:text-blue-700">Open KPIs<i className="fa-solid fa-arrow-right" aria-hidden="true" /></Link>
      </div>

      {kpis.length === 0 ? (
        <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500">No KPI is calculated from goals yet. In Performance, open the KPIs tab and use “Suggest KPIs” or “Create KPI” with a Goals data source.</p>
      ) : (
        <ul className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
          {kpis.map((kpi) => {
            const isTeam = kpi.current_average !== undefined
            const value = isTeam ? kpi.current_average : kpi.latest_measurement?.measured_value
            const hasValue = value !== null && value !== undefined
            const progress = Math.min(Math.floor(kpiAttainment(kpi, hasValue ? value : null) ?? 0), 100)

            return (
              <li key={kpi.id} className="rounded-lg border border-slate-200 p-3">
                <div className="flex items-start justify-between gap-2">
                  <p className="min-w-0 truncate text-sm font-semibold text-slate-900">{kpi.name}</p>
                  <span className="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{kpi.department?.name || 'Everyone'}</span>
                </div>
                <p className="mt-1 text-xs text-slate-500">
                  {hasValue
                    ? `${isTeam ? `Team average of ${kpi.current_count} ${kpi.current_count === 1 ? 'employee' : 'employees'}` : 'Your value'}: ${formatValue(value, kpi.unit)}`
                    : 'No goals to measure yet'}
                  {' · '}target {formatValue(kpi.target_value, kpi.unit)}
                </p>
                <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100} aria-label={`${kpi.name}: ${progress}% of target`}>
                  <div className={`h-full rounded-full ${progress >= 100 ? 'bg-emerald-500' : 'bg-brand-blue'}`} style={{ width: `${progress}%` }} />
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </section>
  )
}
