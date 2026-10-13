import { kpiAttainment } from '../../lib/performance'

function formatValue(value, unit) {
  if (value === null || value === undefined) return 'Not measured'
  return `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 })}${unit ? ` ${unit}` : ''}`
}

export default function KpiCard({ kpi, source, canManage, onView, onMeasure, onEdit, onDelete, onRestore }) {
  // An automatic KPI has one value per employee: an Admin gets their average
  // for the current period, an employee gets their own value.
  const isTeamView = kpi.current_average !== undefined
  const value = isTeamView ? kpi.current_average : kpi.latest_measurement?.measured_value
  const hasValue = value !== null && value !== undefined
  const valueLabel = isTeamView ? 'Team average' : source ? 'Your value' : 'Latest'
  const lowerIsBetter = kpi.direction === 'lower'
  // Rounded down: 99.8% of a target is not a target met.
  const progress = Math.min(Math.floor(kpiAttainment(kpi, hasValue ? value : null) ?? 0), 100)

  return (
    <article className="group flex min-h-64 flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 items-start gap-3">
          <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-brand-blue">
            <i className="fa-solid fa-gauge-high" aria-hidden="true" />
          </span>
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${kpi.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                {kpi.is_active ? 'Active' : 'Inactive'}
              </span>
              <span className="text-[11px] font-medium capitalize text-slate-400">{kpi.frequency}</span>
              {source && (
                <span title={`Calculated automatically from ${source.module}: ${source.label}`} className="rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700">
                  <i className="fa-solid fa-bolt mr-1" aria-hidden="true" />Auto · {source.module}
                </span>
              )}
              {lowerIsBetter && (
                <span title="This KPI is met by staying at or under its target" className="rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">
                  <i className="fa-solid fa-arrow-down mr-1" aria-hidden="true" />Lower is better
                </span>
              )}
              {kpi.archived_at && (
                <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            <h3 className="mt-2 truncate text-base font-semibold text-slate-900">{kpi.name}</h3>
          </div>
        </div>
        <button type="button" onClick={() => onView(kpi)} aria-label={`View ${kpi.name}`} className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-brand-blue">
          <i className="fa-solid fa-arrow-up-right-from-square text-xs" aria-hidden="true" />
        </button>
      </div>

      <p className="mt-3 line-clamp-2 min-h-10 text-sm leading-5 text-slate-500">{kpi.description || 'No description provided.'}</p>

      <dl className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3">
        <div>
          <dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{lowerIsBetter ? 'Target (at most)' : 'Target'}</dt>
          <dd className="mt-1 text-sm font-bold text-slate-900">{formatValue(kpi.target_value, kpi.unit)}</dd>
        </div>
        <div>
          <dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{valueLabel}</dt>
          <dd className="mt-1 truncate text-sm font-bold text-slate-900">{hasValue ? formatValue(value, kpi.unit) : source ? 'No data yet' : 'Not measured'}</dd>
        </div>
      </dl>

      <div className="mt-4">
        <div className="mb-1.5 flex items-center justify-between text-xs">
          <span className="text-slate-500">Target progress</span>
          <span className="font-semibold text-slate-700">{hasValue ? `${progress}%${isTeamView ? ` · ${kpi.current_count} ${kpi.current_count === 1 ? 'employee' : 'employees'}` : ''}` : 'Awaiting data'}</span>
        </div>
        <div className="h-2 overflow-hidden rounded-full bg-slate-100">
          <div className={`h-full rounded-full transition-all ${progress >= 100 ? 'bg-emerald-500' : 'bg-brand-blue'}`} style={{ width: `${progress}%` }} />
        </div>
      </div>

      <div className="mt-auto flex items-center justify-between border-t border-slate-100 pt-4">
        <span className="truncate text-xs text-slate-500"><i className="fa-regular fa-building mr-1.5" aria-hidden="true" />{kpi.department?.name || 'Organization-wide'}</span>
        {canManage && (
          <div className="flex items-center gap-1">
            {!source && !kpi.archived_at && <button type="button" onClick={() => onMeasure(kpi)} title="Record measurement" aria-label={`Record measurement for ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50"><i className="fa-solid fa-plus" aria-hidden="true" /></button>}
            {!kpi.archived_at && <button type="button" onClick={() => onEdit(kpi)} title="Edit KPI" aria-label={`Edit ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"><i className="fa-regular fa-pen-to-square" aria-hidden="true" /></button>}
            {!kpi.archived_at && <button type="button" onClick={() => onDelete(kpi)} title="Archive KPI" aria-label={`Archive ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"><i className="fa-solid fa-box-archive" aria-hidden="true" /></button>}
            {kpi.archived_at && <button type="button" onClick={() => onRestore(kpi)} title="Restore KPI" aria-label={`Restore ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"><i className="fa-solid fa-rotate-left" aria-hidden="true" /></button>}
          </div>
        )}
      </div>
    </article>
  )
}
