// The badges and recognition an employee has been granted, as shown on their profile and dashboard.
export default function AwardList({ awards, empty }) {
  if (!awards?.length) {
    return <div className="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">{empty}</div>
  }

  return (
    <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2">
      {awards.map((award) => {
        const isBadge = !!award.badge

        return (
          <li key={award.id} className="flex items-start gap-3 rounded-lg border border-slate-200 bg-white p-3">
            <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg ${isBadge ? 'bg-amber-50 text-amber-600' : 'bg-blue-50 text-blue-600'}`}>
              <i className={`fa-solid ${isBadge ? award.badge.icon || 'fa-award' : 'fa-tag'}`} aria-hidden="true" />
            </span>
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold text-slate-900">{award.badge?.name || award.category?.name || award.title}</p>
              <p className="text-xs text-slate-500">
                {isBadge ? 'Badge' : 'Recognition'}
                {award.points > 0 && ` · ${award.points} pts`}
                {award.recognized_at && ` · ${new Date(award.recognized_at).toLocaleDateString()}`}
              </p>
              {award.description && <p className="mt-1 line-clamp-2 text-xs text-slate-600">{award.description}</p>}
            </div>
          </li>
        )
      })}
    </ul>
  )
}
