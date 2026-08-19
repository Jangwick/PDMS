function formatValue(value, unit) {
  if (value === null || value === undefined) return '—'
  return `${Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 })}${unit ? ` ${unit}` : ''}`
}

export default function KpiDetails({ kpi, loading, canManage, onMeasure, onEdit }) {
  if (loading || !kpi) {
    return <div className="space-y-3" aria-busy="true">{Array.from({ length: 4 }, (_, index) => <div key={index} className="h-14 animate-pulse rounded-lg bg-slate-100" />)}</div>
  }

  return (
    <div className="space-y-5">
      <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <div className="flex items-center gap-2">
              <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${kpi.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'}`}>{kpi.is_active ? 'Active' : 'Inactive'}</span>
              <span className="text-xs capitalize text-slate-500">{kpi.frequency}</span>
            </div>
            <h3 className="mt-2 text-lg font-bold text-slate-900">{kpi.name}</h3>
            <p className="mt-1 text-sm leading-6 text-slate-600">{kpi.description || 'No description provided.'}</p>
          </div>
          {canManage && <button type="button" onClick={() => onEdit(kpi)} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><i className="fa-regular fa-pen-to-square mr-2" aria-hidden="true" />Edit</button>}
        </div>
        <dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
          <div><dt className="text-xs text-slate-500">Target</dt><dd className="mt-1 font-semibold text-slate-900">{formatValue(kpi.target_value, kpi.unit)}</dd></div>
          <div><dt className="text-xs text-slate-500">Department</dt><dd className="mt-1 font-semibold text-slate-900">{kpi.department?.name || 'Organization-wide'}</dd></div>
          <div><dt className="text-xs text-slate-500">Measurements</dt><dd className="mt-1 font-semibold text-slate-900">{kpi.measurements?.length || 0}</dd></div>
        </dl>
      </div>

      <div className="flex items-center justify-between">
        <div><h3 className="font-semibold text-slate-900">Measurement history</h3><p className="text-xs text-slate-500">Newest measurements appear first.</p></div>
        {canManage && <button type="button" onClick={() => onMeasure(kpi)} className="rounded-lg bg-brand-blue px-3 py-2 text-sm font-semibold text-white hover:bg-blue-900"><i className="fa-solid fa-plus mr-2" aria-hidden="true" />Record</button>}
      </div>

      {kpi.measurements?.length ? (
        <div className="max-h-80 overflow-y-auto rounded-xl border border-slate-200">
          <ul className="divide-y divide-slate-100">
            {kpi.measurements.map((measurement) => (
              <li key={measurement.id} className="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                  <p className="font-semibold text-slate-900">{measurement.employee?.user?.name || 'Unknown employee'}</p>
                  <p className="mt-0.5 text-xs text-slate-500">{new Date(measurement.measured_at).toLocaleDateString()} {measurement.notes ? `· ${measurement.notes}` : ''}</p>
                </div>
                <span className="text-base font-bold text-brand-blue">{formatValue(measurement.measured_value, kpi.unit)}</span>
              </li>
            ))}
          </ul>
        </div>
      ) : (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center"><i className="fa-solid fa-chart-simple text-2xl text-slate-300" aria-hidden="true" /><p className="mt-2 text-sm font-semibold text-slate-700">No measurements yet</p><p className="mt-1 text-xs text-slate-500">Record the first result to begin tracking progress.</p></div>
      )}
    </div>
  )
}
