import { kpiAttainment } from '../../lib/performance'

function formatValue(value, unit) {
  if (value === null || value === undefined) return '—'
  return `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 })}${unit ? ` ${unit}` : ''}`
}

export default function KpiDetails({ kpi, source, loading, canManage, onMeasure, onEdit, onRecalculate, recalculating, onExplain, explainingMeasurementId, explainError }) {
  if (loading || !kpi) {
    return <div className="space-y-3" aria-busy="true">{Array.from({ length: 4 }, (_, index) => <div key={index} className="h-14 animate-pulse rounded-lg bg-slate-100" />)}</div>
  }

  const lowerIsBetter = kpi.direction === 'lower'
  // An automatic KPI's current value is the row of the current period; older rows are history.
  // A manual KPI has no periods, so each employee's newest row (they arrive newest first) is current.
  const periodStart = kpi.current_period_start ? new Date(kpi.current_period_start).getTime() : null
  const seenEmployees = new Set()
  const measurements = (kpi.measurements || []).map((measurement) => {
    const isCurrent = periodStart !== null
      ? new Date(measurement.measured_at).getTime() === periodStart
      : !seenEmployees.has(measurement.employee_id)
    seenEmployees.add(measurement.employee_id)
    return { ...measurement, isCurrent }
  })

  return (
    <div className="space-y-5">
      <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${kpi.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'}`}>{kpi.is_active ? 'Active' : 'Inactive'}</span>
              <span className="text-xs capitalize text-slate-500">{kpi.frequency}</span>
              {source && <span className="rounded-full bg-violet-100 px-2 py-0.5 text-xs font-semibold text-violet-700"><i className="fa-solid fa-bolt mr-1" aria-hidden="true" />Auto · {source.module}: {source.label}</span>}
              {lowerIsBetter && <span className="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-700"><i className="fa-solid fa-arrow-down mr-1" aria-hidden="true" />Lower is better</span>}
              {kpi.archived_at && <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
            </div>
            <h3 className="mt-2 text-lg font-bold text-slate-900">{kpi.name}</h3>
            <p className="mt-1 text-sm leading-6 text-slate-600">{kpi.description || 'No description provided.'}</p>
          </div>
          {canManage && !kpi.archived_at && <button type="button" onClick={() => onEdit(kpi)} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><i className="fa-regular fa-pen-to-square mr-2" aria-hidden="true" />Edit</button>}
        </div>
        <dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
          <div><dt className="text-xs text-slate-500">{lowerIsBetter ? 'Target (at most)' : 'Target'}</dt><dd className="mt-1 font-semibold text-slate-900">{formatValue(kpi.target_value, kpi.unit)}</dd></div>
          <div><dt className="text-xs text-slate-500">Department</dt><dd className="mt-1 font-semibold text-slate-900">{kpi.department?.name || 'Organization-wide'}</dd></div>
          <div><dt className="text-xs text-slate-500">Measurements</dt><dd className="mt-1 font-semibold text-slate-900">{measurements.length}</dd></div>
        </dl>
      </div>

      <div className="flex items-center justify-between gap-3">
        <div>
          <h3 className="font-semibold text-slate-900">{source ? 'Employee values' : 'Measurement history'}</h3>
          <p className="text-xs text-slate-500">
            {source
              ? `Calculated from ${source.module} records${kpi.current_period_start ? ` for the period starting ${new Date(kpi.current_period_start).toLocaleDateString()}` : ''}. Newest first.`
              : 'Newest measurements appear first.'}
          </p>
        </div>
        {canManage && !kpi.archived_at && (source
          ? <button type="button" onClick={() => onRecalculate(kpi)} disabled={recalculating} className="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"><i className={`fa-solid fa-rotate mr-2 ${recalculating ? 'animate-spin' : ''}`} aria-hidden="true" />{recalculating ? 'Recalculating...' : 'Recalculate'}</button>
          : <button type="button" onClick={() => onMeasure(kpi)} className="shrink-0 rounded-lg bg-brand-blue px-3 py-2 text-sm font-semibold text-white hover:bg-blue-900"><i className="fa-solid fa-plus mr-2" aria-hidden="true" />Record</button>)}
      </div>

      {measurements.length ? (
        <div className="max-h-96 overflow-y-auto rounded-xl border border-slate-200">
          <ul className="divide-y divide-slate-100">
            {measurements.map((measurement) => {
              const explaining = explainingMeasurementId === measurement.id
              const error = explainError?.measurementId === measurement.id ? explainError.message : null
              const attainment = measurement.isCurrent ? kpiAttainment(kpi, measurement.measured_value) : null
              // A straight line through this employee's last few values, worked out on the server.
              const forecast = measurement.isCurrent ? kpi.forecasts?.[measurement.employee_id] : null

              return (
                <li key={measurement.id} className="p-4">
                  <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                      <p className="font-semibold text-slate-900">{measurement.employee?.user?.name || 'Unknown employee'}</p>
                      <p className="mt-0.5 text-xs text-slate-500">{new Date(measurement.measured_at).toLocaleDateString()} {measurement.notes ? `· ${measurement.notes}` : ''}</p>
                    </div>
                    <div className="flex items-center gap-3">
                      {measurement.data_points === 0 ? (
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-500">No activity yet</span>
                      ) : attainment !== null && (
                        <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${attainment >= 100 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}>{lowerIsBetter && attainment >= 100 ? 'Within target' : `${Math.floor(attainment)}% of target`}</span>
                      )}
                      <span className="text-base font-bold text-brand-blue">{formatValue(measurement.measured_value, kpi.unit)}</span>
                    </div>
                  </div>

                  {forecast && (
                    <p className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                      <span className={`rounded-full px-2 py-0.5 font-semibold ${forecast.at_risk ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700'}`}>
                        <i className={`fa-solid ${forecast.at_risk ? 'fa-triangle-exclamation' : 'fa-circle-check'} mr-1`} aria-hidden="true" />{forecast.at_risk ? 'At risk' : 'On course'}
                      </span>
                      <span>
                        <i className={`fa-solid ${forecast.trend_per_period > 0 ? 'fa-arrow-trend-up' : forecast.trend_per_period < 0 ? 'fa-arrow-trend-down' : 'fa-minus'} mr-1.5`} aria-hidden="true" />
                        On the current trend: {formatValue(forecast.projected_next, kpi.unit)} next period ({forecast.trend_per_period > 0 ? '+' : ''}{forecast.trend_per_period} per period, from the last {forecast.periods})
                      </span>
                    </p>
                  )}

                  {measurement.isCurrent && (
                    <div className="mt-3" aria-live="polite">
                      {measurement.ai_insight && (
                        <div className="rounded-lg border border-violet-100 bg-violet-50/60 p-3">
                          <p className="text-[11px] font-semibold uppercase tracking-wide text-violet-700"><i className="fa-solid fa-wand-magic-sparkles mr-1.5" aria-hidden="true" />AI-generated note{measurement.ai_insight_at ? ` · ${new Date(measurement.ai_insight_at).toLocaleDateString()}` : ''}</p>
                          <p className="mt-1.5 whitespace-pre-line text-sm leading-6 text-slate-700">{measurement.ai_insight}</p>
                        </div>
                      )}
                      {error && <p role="alert" className="mt-2 text-xs font-medium text-red-600"><i className="fa-solid fa-circle-exclamation mr-1.5" aria-hidden="true" />{error}</p>}
                      <button type="button" onClick={() => onExplain(kpi, measurement, !!measurement.ai_insight)} disabled={explainingMeasurementId !== null} className="mt-2 inline-flex items-center gap-2 rounded-lg border border-violet-200 bg-white px-3 py-1.5 text-xs font-semibold text-violet-700 hover:bg-violet-50 disabled:opacity-60">
                        <i className={`fa-solid ${explaining ? 'fa-circle-notch animate-spin' : measurement.ai_insight ? 'fa-rotate' : 'fa-wand-magic-sparkles'}`} aria-hidden="true" />
                        {explaining ? 'Writing note...' : measurement.ai_insight ? 'Regenerate' : 'Explain with AI'}
                      </button>
                    </div>
                  )}
                </li>
              )
            })}
          </ul>
        </div>
      ) : (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-chart-simple text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">{source ? 'No data yet' : 'No measurements yet'}</p>
          <p className="mt-1 text-xs text-slate-500">{source ? `Values appear here as soon as there are ${source.module} records to calculate from.` : 'Record the first result to begin tracking progress.'}</p>
        </div>
      )}
    </div>
  )
}
