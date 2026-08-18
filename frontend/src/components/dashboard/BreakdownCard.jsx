const statusColors = {
  emerald: 'bg-emerald-50 text-emerald-600',
  amber: 'bg-amber-50 text-amber-600',
  blue: 'bg-blue-50 text-brand-blue',
  red: 'bg-red-50 text-brand-red',
  slate: 'bg-slate-100 text-slate-600',
}

function resolveColor(status) {
  const colors = {
    active: 'emerald',
    completed: 'emerald',
    approved: 'emerald',
    published: 'emerald',
    pending: 'amber',
    draft: 'amber',
    scheduled: 'amber',
    self_review: 'blue',
    manager_review: 'blue',
    in_progress: 'blue',
    cancelled: 'red',
    rejected: 'red',
    terminated: 'red',
  }
  return colors[status] || 'slate'
}

export default function BreakdownCard({ title, breakdown, empty, isLoading }) {
  const total = Object.values(breakdown).reduce((sum, count) => sum + (count || 0), 0)

  return (
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
      <h2 className="text-base font-semibold text-slate-800 mb-4">{title}</h2>
      {isLoading ? (
        <p className="text-sm text-slate-500">Loading...</p>
      ) : total === 0 ? (
        <p className="text-sm text-slate-500">{empty}</p>
      ) : (
        <div className="space-y-3">
          {Object.entries(breakdown).map(([status, count]) => {
            const percentage = total > 0 ? Math.round(((count || 0) / total) * 100) : 0
            const colorKey = resolveColor(status)
            const colorClass = statusColors[colorKey] || statusColors.slate
            const bgClass = colorClass.split(' ')[0]
            return (
              <div key={status}>
                <div className="flex justify-between text-sm mb-1">
                  <span className="capitalize text-slate-700">{status.replace('_', ' ')}</span>
                  <span className="font-medium text-slate-800">{count || 0}</span>
                </div>
                <div className="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                  <div
                    className={`h-full ${bgClass} transition-all duration-500`}
                    style={{ width: `${percentage}%` }}
                  ></div>
                </div>
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
