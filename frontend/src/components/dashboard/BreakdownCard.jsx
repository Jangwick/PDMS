const statusConfig = {
  active: { hex: '#059669', text: 'text-emerald-700', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  completed: { hex: '#059669', text: 'text-emerald-700', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  approved: { hex: '#059669', text: 'text-emerald-700', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  published: { hex: '#059669', text: 'text-emerald-700', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  pending: { hex: '#d97706', text: 'text-amber-700', soft: 'bg-amber-50', dot: 'bg-amber-500' },
  draft: { hex: '#d97706', text: 'text-amber-700', soft: 'bg-amber-50', dot: 'bg-amber-500' },
  scheduled: { hex: '#d97706', text: 'text-amber-700', soft: 'bg-amber-50', dot: 'bg-amber-500' },
  self_review: { hex: '#2563eb', text: 'text-blue-700', soft: 'bg-blue-50', dot: 'bg-blue-500' },
  manager_review: { hex: '#2563eb', text: 'text-blue-700', soft: 'bg-blue-50', dot: 'bg-blue-500' },
  in_progress: { hex: '#2563eb', text: 'text-blue-700', soft: 'bg-blue-50', dot: 'bg-blue-500' },
  ongoing: { hex: '#2563eb', text: 'text-blue-700', soft: 'bg-blue-50', dot: 'bg-blue-500' },
  cancelled: { hex: '#dc2626', text: 'text-red-700', soft: 'bg-red-50', dot: 'bg-red-500' },
  rejected: { hex: '#dc2626', text: 'text-red-700', soft: 'bg-red-50', dot: 'bg-red-500' },
  terminated: { hex: '#dc2626', text: 'text-red-700', soft: 'bg-red-50', dot: 'bg-red-500' },
}

const cardThemes = {
  'Goal Status': { icon: 'bi-bullseye', softBg: 'bg-blue-50', iconText: 'text-blue-700' },
  'Review Status': { icon: 'bi-clipboard-check', softBg: 'bg-violet-50', iconText: 'text-violet-700' },
  'Recognition Status': { icon: 'bi-award', softBg: 'bg-orange-50', iconText: 'text-orange-700' },
}

function getConfig(status) {
  return statusConfig[status] || { hex: '#94a3b8', text: 'text-slate-700', soft: 'bg-slate-100', dot: 'bg-slate-400' }
}

function DonutChart({ entries, total }) {
  const radius = 42
  const circumference = 2 * Math.PI * radius
  let offset = 0

  return (
    <div className="relative flex-shrink-0" role="img" aria-label={`${total} total items`}>
      <svg width="108" height="108" viewBox="0 0 108 108" className="-rotate-90" aria-hidden="true">
        <circle cx="54" cy="54" r={radius} fill="none" stroke="#e2e8f0" strokeWidth="11" />
        {entries.map(([status, count]) => {
          const cfg = getConfig(status)
          const dashLength = (count / total) * circumference
          const segment = (
            <circle
              key={status}
              cx="54"
              cy="54"
              r={radius}
              fill="none"
              stroke={cfg.hex}
              strokeWidth="11"
              strokeDasharray={`${dashLength} ${circumference - dashLength}`}
              strokeDashoffset={-offset}
            />
          )
          offset += dashLength
          return segment
        })}
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-xl font-bold text-slate-900">{total}</span>
        <span className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Total</span>
      </div>
    </div>
  )
}

export default function BreakdownCard({ title, breakdown, empty, isLoading }) {
  const entries = Object.entries(breakdown).filter(([, count]) => count > 0)
  const total = entries.reduce((sum, [, count]) => sum + Number(count || 0), 0)
  const theme = cardThemes[title] || { icon: 'bi-bar-chart', softBg: 'bg-slate-100', iconText: 'text-slate-700' }

  return (
    <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <header className="flex items-center gap-3 border-b border-slate-100 pb-4">
        <div className={`flex h-9 w-9 items-center justify-center rounded-lg ${theme.softBg} ${theme.iconText}`}>
          <i className={`bi ${theme.icon}`} aria-hidden="true" />
        </div>
        <div>
          <h3 className="text-sm font-semibold text-slate-900">{title}</h3>
          <p className="text-xs text-slate-500">Current distribution</p>
        </div>
      </header>

      {isLoading ? (
        <div className="mt-5 flex items-center gap-5" aria-label={`Loading ${title}`}>
          <div className="h-24 w-24 animate-pulse rounded-full bg-slate-100" />
          <div className="flex-1 space-y-3">
            <div className="h-4 animate-pulse rounded bg-slate-100" />
            <div className="h-4 animate-pulse rounded bg-slate-100" />
            <div className="h-4 animate-pulse rounded bg-slate-100" />
          </div>
        </div>
      ) : total === 0 ? (
        <div className="flex min-h-32 flex-col items-center justify-center text-center">
          <i className={`bi ${theme.icon} text-2xl ${theme.iconText}`} aria-hidden="true" />
          <p className="mt-2 text-sm text-slate-500">{empty}</p>
        </div>
      ) : (
        <div className="mt-5 flex items-center gap-5">
          <DonutChart entries={entries} total={total} />
          <div className="min-w-0 flex-1 space-y-2.5">
            {entries.map(([status, count]) => {
              const cfg = getConfig(status)
              const percentage = Math.round((count / total) * 100)
              return (
                <div key={status} className="flex items-center gap-2 text-xs">
                  <span className={`h-2.5 w-2.5 flex-shrink-0 rounded-full ${cfg.dot}`} aria-hidden="true" />
                  <span className="min-w-0 flex-1 truncate capitalize text-slate-600">{status.replaceAll('_', ' ')}</span>
                  <span className="font-semibold tabular-nums text-slate-900">{count}</span>
                  <span className="w-8 text-right tabular-nums text-slate-400">{percentage}%</span>
                </div>
              )
            })}
          </div>
        </div>
      )}
    </article>
  )
}
