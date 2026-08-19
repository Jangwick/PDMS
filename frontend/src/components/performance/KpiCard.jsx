function formatValue(value, unit) {
  if (value === null || value === undefined) return 'Not measured'
  return `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 })}${unit ? ` ${unit}` : ''}`
}

export default function KpiCard({ kpi, canManage, onView, onMeasure, onEdit, onDelete }) {
  const latest = kpi.latest_measurement
  const progress = latest && Number(kpi.target_value) > 0
    ? Math.min(Math.round((Number(latest.measured_value) / Number(kpi.target_value)) * 100), 100)
    : 0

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
          <dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Target</dt>
          <dd className="mt-1 text-sm font-bold text-slate-900">{formatValue(kpi.target_value, kpi.unit)}</dd>
        </div>
        <div>
          <dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Latest</dt>
          <dd className="mt-1 truncate text-sm font-bold text-slate-900">{formatValue(latest?.measured_value, kpi.unit)}</dd>
        </div>
      </dl>

      <div className="mt-4">
        <div className="mb-1.5 flex items-center justify-between text-xs">
          <span className="text-slate-500">Target progress</span>
          <span className="font-semibold text-slate-700">{latest ? `${progress}%` : 'Awaiting data'}</span>
        </div>
        <div className="h-2 overflow-hidden rounded-full bg-slate-100">
          <div className={`h-full rounded-full transition-all ${progress >= 100 ? 'bg-emerald-500' : 'bg-brand-blue'}`} style={{ width: `${progress}%` }} />
        </div>
      </div>

      <div className="mt-auto flex items-center justify-between border-t border-slate-100 pt-4">
        <span className="truncate text-xs text-slate-500"><i className="fa-regular fa-building mr-1.5" aria-hidden="true" />{kpi.department?.name || 'Organization-wide'}</span>
        {canManage && (
          <div className="flex items-center gap-1">
            <button type="button" onClick={() => onMeasure(kpi)} title="Record measurement" aria-label={`Record measurement for ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50"><i className="fa-solid fa-plus" aria-hidden="true" /></button>
            <button type="button" onClick={() => onEdit(kpi)} title="Edit KPI" aria-label={`Edit ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"><i className="fa-regular fa-pen-to-square" aria-hidden="true" /></button>
            <button type="button" onClick={() => onDelete(kpi)} title="Delete KPI" aria-label={`Delete ${kpi.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-red-500 hover:bg-red-50"><i className="fa-regular fa-trash-can" aria-hidden="true" /></button>
          </div>
        )}
      </div>
    </article>
  )
}
