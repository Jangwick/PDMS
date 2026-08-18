const statusConfig = {
  active: { color: 'emerald', hex: '#10b981', text: 'text-emerald-600', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  completed: { color: 'emerald', hex: '#10b981', text: 'text-emerald-600', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  approved: { color: 'emerald', hex: '#10b981', text: 'text-emerald-600', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  published: { color: 'emerald', hex: '#10b981', text: 'text-emerald-600', soft: 'bg-emerald-50', dot: 'bg-emerald-500' },
  pending: { color: 'amber', hex: '#f59e0b', text: 'text-amber-600', soft: 'bg-amber-50', dot: 'bg-amber-500' },
  draft: { color: 'amber', hex: '#f59e0b', text: 'text-amber-600', soft: 'bg-amber-50', dot: 'bg-amber-500' },
  scheduled: { color: 'amber', hex: '#f59e0b', text: 'text-amber-600', soft: 'bg-amber-50', dot: 'bg-amber-500' },
  self_review: { color: 'blue', hex: '#2563eb', text: 'text-brand-blue', soft: 'bg-blue-50', dot: 'bg-brand-blue' },
  manager_review: { color: 'blue', hex: '#2563eb', text: 'text-brand-blue', soft: 'bg-blue-50', dot: 'bg-brand-blue' },
  in_progress: { color: 'blue', hex: '#2563eb', text: 'text-brand-blue', soft: 'bg-blue-50', dot: 'bg-brand-blue' },
  ongoing: { color: 'blue', hex: '#2563eb', text: 'text-brand-blue', soft: 'bg-blue-50', dot: 'bg-brand-blue' },
  cancelled: { color: 'red', hex: '#ef4444', text: 'text-red-600', soft: 'bg-red-50', dot: 'bg-red-500' },
  rejected: { color: 'red', hex: '#ef4444', text: 'text-red-600', soft: 'bg-red-50', dot: 'bg-red-500' },
  terminated: { color: 'red', hex: '#ef4444', text: 'text-red-600', soft: 'bg-red-50', dot: 'bg-red-500' },
}

const cardThemes = {
  'Goal Status': { icon: 'bi-bullseye', accent: 'from-brand-blue to-blue-600', softBg: 'bg-blue-50', iconText: 'text-brand-blue' },
  'Review Status': { icon: 'bi-clipboard-check', accent: 'from-purple-500 to-purple-700', softBg: 'bg-purple-50', iconText: 'text-purple-600' },
  'Recognition Status': { icon: 'bi-award', accent: 'from-amber-500 to-orange-600', softBg: 'bg-amber-50', iconText: 'text-amber-600' },
}

function getConfig(status) {
  return statusConfig[status] || { color: 'slate', hex: '#94a3b8', text: 'text-slate-600', soft: 'bg-slate-100', dot: 'bg-slate-400' }
}

function DonutChart({ entries, total }) {
  const radius = 50
  const circumference = 2 * Math.PI * radius
  let offset = 0

  return (
    <div className="relative flex-shrink-0">
      <svg width="130" height="130" viewBox="0 0 130 130" className="-rotate-90">
        {/* Background ring */}
        <circle cx="65" cy="65" r={radius} fill="none" stroke="#f1f5f9" strokeWidth="14" />
        {/* Segments */}
        {entries.map(([status, count]) => {
          const cfg = getConfig(status)
          const fraction = total > 0 ? count / total : 0
          const dashLength = fraction * circumference
          const segment = (
            <circle
              key={status}
              cx="65"
              cy="65"
              r={radius}
              fill="none"
              stroke={cfg.hex}
              strokeWidth="14"
              strokeDasharray={`${dashLength} ${circumference - dashLength}`}
              strokeDashoffset={-offset}
              className="transition-all duration-500"
            >
              <title>{`${status}: ${count}`}</title>
            </circle>
          )
          offset += dashLength
          return segment
        })}
      </svg>
      {/* Center label */}
      <div className="absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-2xl font-bold text-slate-800">{total}</span>
        <span className="text-[10px] text-slate-400 font-medium uppercase tracking-wide">total</span>
      </div>
    </div>
  )
}

export default function BreakdownCard({ title, breakdown, empty, isLoading }) {
  const entries = Object.entries(breakdown).filter(([, count]) => count > 0)
  const total = entries.reduce((sum, [, count]) => sum + (count || 0), 0)
  const theme = cardThemes[title] || { icon: 'bi-bar-chart', accent: 'from-slate-500 to-slate-700', softBg: 'bg-slate-100', iconText: 'text-slate-600' }

  return (
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden hover:shadow-md transition-shadow">
      {/* Gradient header strip */}
      <div className={`h-1.5 bg-gradient-to-r ${theme.accent}`}></div>

      <div className="p-5">
        {/* Title row with icon */}
        <div className="flex items-center gap-3 mb-5">
          <div className={`w-10 h-10 rounded-lg ${theme.softBg} ${theme.iconText} flex items-center justify-center`}>
            <i className={`bi ${theme.icon} text-lg`}></i>
          </div>
          <h2 className="text-sm font-semibold text-slate-800">{title}</h2>
        </div>

        {isLoading ? (
          <div className="flex items-center justify-center py-8">
            <div className="w-32 h-32 rounded-full bg-slate-100 animate-pulse"></div>
          </div>
        ) : total === 0 ? (
          <div className="flex flex-col items-center justify-center py-8 text-center">
            <div className={`w-12 h-12 rounded-full ${theme.softBg} ${theme.iconText} flex items-center justify-center mb-3`}>
              <i className={`bi ${theme.icon} text-xl opacity-50`}></i>
            </div>
            <p className="text-sm text-slate-400">{empty}</p>
          </div>
        ) : (
          <div className="flex items-center gap-5">
            {/* Donut chart */}
            <DonutChart entries={entries} total={total} />

            {/* Legend with actual counts */}
            <div className="flex-1 space-y-2.5 min-w-0">
              {entries.map(([status, count]) => {
                const cfg = getConfig(status)
                const percentage = total > 0 ? Math.round((count / total) * 100) : 0
                return (
                  <div key={status} className="flex items-center gap-2.5">
                    <div className={`w-3 h-3 rounded-full ${cfg.dot} flex-shrink-0`}></div>
                    <div className="flex-1 min-w-0">
                      <span className="text-sm capitalize text-slate-700 truncate block leading-tight">{status.replace('_', ' ')}</span>
                      <span className="text-xs text-slate-400">{percentage}%</span>
                    </div>
                    <span className={`inline-flex items-center justify-center min-w-[2rem] h-7 px-2.5 rounded-lg text-sm font-bold ${cfg.soft} ${cfg.text} flex-shrink-0`}>
                      {count}
                    </span>
                  </div>
                )
              })}
            </div>
          </div>
        )}
      </div>
    </div>
  )
}
