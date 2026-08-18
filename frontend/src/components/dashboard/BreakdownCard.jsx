const statusConfig = {
  active: { color: 'emerald', bar: 'bg-emerald-500', text: 'text-emerald-600', soft: 'bg-emerald-50', ring: 'ring-emerald-200', dot: 'bg-emerald-500' },
  completed: { color: 'emerald', bar: 'bg-emerald-500', text: 'text-emerald-600', soft: 'bg-emerald-50', ring: 'ring-emerald-200', dot: 'bg-emerald-500' },
  approved: { color: 'emerald', bar: 'bg-emerald-500', text: 'text-emerald-600', soft: 'bg-emerald-50', ring: 'ring-emerald-200', dot: 'bg-emerald-500' },
  published: { color: 'emerald', bar: 'bg-emerald-500', text: 'text-emerald-600', soft: 'bg-emerald-50', ring: 'ring-emerald-200', dot: 'bg-emerald-500' },
  pending: { color: 'amber', bar: 'bg-amber-500', text: 'text-amber-600', soft: 'bg-amber-50', ring: 'ring-amber-200', dot: 'bg-amber-500' },
  draft: { color: 'amber', bar: 'bg-amber-500', text: 'text-amber-600', soft: 'bg-amber-50', ring: 'ring-amber-200', dot: 'bg-amber-500' },
  scheduled: { color: 'amber', bar: 'bg-amber-500', text: 'text-amber-600', soft: 'bg-amber-50', ring: 'ring-amber-200', dot: 'bg-amber-500' },
  self_review: { color: 'blue', bar: 'bg-brand-blue', text: 'text-brand-blue', soft: 'bg-blue-50', ring: 'ring-blue-200', dot: 'bg-brand-blue' },
  manager_review: { color: 'blue', bar: 'bg-brand-blue', text: 'text-brand-blue', soft: 'bg-blue-50', ring: 'ring-blue-200', dot: 'bg-brand-blue' },
  in_progress: { color: 'blue', bar: 'bg-brand-blue', text: 'text-brand-blue', soft: 'bg-blue-50', ring: 'ring-blue-200', dot: 'bg-brand-blue' },
  ongoing: { color: 'blue', bar: 'bg-brand-blue', text: 'text-brand-blue', soft: 'bg-blue-50', ring: 'ring-blue-200', dot: 'bg-brand-blue' },
  cancelled: { color: 'red', bar: 'bg-red-500', text: 'text-red-600', soft: 'bg-red-50', ring: 'ring-red-200', dot: 'bg-red-500' },
  rejected: { color: 'red', bar: 'bg-red-500', text: 'text-red-600', soft: 'bg-red-50', ring: 'ring-red-200', dot: 'bg-red-500' },
  terminated: { color: 'red', bar: 'bg-red-500', text: 'text-red-600', soft: 'bg-red-50', ring: 'ring-red-200', dot: 'bg-red-500' },
}

const cardThemes = {
  'Goal Status': { icon: 'bi-bullseye', accent: 'from-brand-blue to-blue-600', softBg: 'bg-blue-50', iconText: 'text-brand-blue' },
  'Review Status': { icon: 'bi-clipboard-check', accent: 'from-purple-500 to-purple-700', softBg: 'bg-purple-50', iconText: 'text-purple-600' },
  'Recognition Status': { icon: 'bi-award', accent: 'from-amber-500 to-orange-600', softBg: 'bg-amber-50', iconText: 'text-amber-600' },
}

function getConfig(status) {
  return statusConfig[status] || { color: 'slate', bar: 'bg-slate-400', text: 'text-slate-600', soft: 'bg-slate-100', ring: 'ring-slate-200', dot: 'bg-slate-400' }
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
        {/* Title row with icon and total */}
        <div className="flex items-center justify-between mb-5">
          <div className="flex items-center gap-3">
            <div className={`w-10 h-10 rounded-lg ${theme.softBg} ${theme.iconText} flex items-center justify-center`}>
              <i className={`bi ${theme.icon} text-lg`}></i>
            </div>
            <h2 className="text-sm font-semibold text-slate-800">{title}</h2>
          </div>
          <div className="text-right">
            <span className="text-2xl font-bold text-slate-800">{isLoading ? '-' : total}</span>
            <span className="text-xs text-slate-400 ml-1">total</span>
          </div>
        </div>

        {isLoading ? (
          <div className="space-y-3">
            {[1, 2].map((i) => (
              <div key={i} className="animate-pulse">
                <div className="h-4 bg-slate-100 rounded w-1/2 mb-2"></div>
                <div className="h-2 bg-slate-100 rounded-full"></div>
              </div>
            ))}
          </div>
        ) : total === 0 ? (
          <div className="flex flex-col items-center justify-center py-8 text-center">
            <div className={`w-12 h-12 rounded-full ${theme.softBg} ${theme.iconText} flex items-center justify-center mb-3`}>
              <i className={`bi ${theme.icon} text-xl opacity-50`}></i>
            </div>
            <p className="text-sm text-slate-400">{empty}</p>
          </div>
        ) : (
          <>
            {/* Segmented progress bar */}
            <div className="flex h-2.5 rounded-full overflow-hidden bg-slate-100 mb-5">
              {entries.map(([status, count]) => {
                const cfg = getConfig(status)
                const pct = total > 0 ? (count / total) * 100 : 0
                return (
                  <div
                    key={status}
                    className={`${cfg.bar} transition-all duration-500`}
                    style={{ width: `${pct}%` }}
                    title={`${status}: ${count}`}
                  ></div>
                )
              })}
            </div>

            {/* Status items */}
            <div className="space-y-3">
              {entries.map(([status, count]) => {
                const cfg = getConfig(status)
                const percentage = total > 0 ? Math.round((count / total) * 100) : 0
                return (
                  <div key={status} className="flex items-center gap-3">
                    <div className={`w-2.5 h-2.5 rounded-full ${cfg.dot} flex-shrink-0`}></div>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center justify-between mb-1">
                        <span className="text-sm capitalize text-slate-700 truncate">{status.replace('_', ' ')}</span>
                        <div className="flex items-center gap-2 flex-shrink-0">
                          <span className={`text-xs font-medium ${cfg.text}`}>{percentage}%</span>
                          <span className={`inline-flex items-center justify-center min-w-[1.75rem] h-6 px-2 rounded-md text-xs font-semibold ${cfg.soft} ${cfg.text}`}>
                            {count}
                          </span>
                        </div>
                      </div>
                      <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                        <div
                          className={`h-full ${cfg.bar} rounded-full transition-all duration-500`}
                          style={{ width: `${percentage}%` }}
                        ></div>
                      </div>
                    </div>
                  </div>
                )
              })}
            </div>
          </>
        )}
      </div>
    </div>
  )
}
