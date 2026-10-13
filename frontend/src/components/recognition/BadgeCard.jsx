export default function BadgeCard({ badge, canManage, onEdit, onDelete, onRestore, onGrant, onShowRecipients }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <div className="mb-3 flex items-start justify-between gap-3">
        <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-amber-50 text-2xl text-amber-600">
          <i className={`fa-solid ${badge.icon || 'fa-award'}`} aria-hidden="true" />
        </div>
        {canManage && (
          <div className="flex items-center gap-1">
            {!badge.archived_at && (
              <button
                type="button"
                onClick={() => onEdit(badge)}
                aria-label="Edit badge"
                title="Edit badge"
                className="flex h-7 w-7 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
            )}
            {badge.archived_at ? (
              <button
                type="button"
                onClick={() => onRestore(badge)}
                aria-label="Restore badge"
                title="Restore badge"
                className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            ) : (
              <button
                type="button"
                onClick={() => onDelete(badge)}
                aria-label="Archive badge"
                title="Archive badge"
                className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            )}
          </div>
        )}
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="text-sm font-semibold text-slate-900">{badge.name}</h3>
        {badge.archived_at && <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
      </div>
      <p className="mt-1 text-xs text-slate-500">{badge.description || 'No description.'}</p>
      {badge.criteria && <p className="mt-2 text-xs italic text-slate-400">Criteria: {badge.criteria}</p>}
      <div className="mt-3 flex items-center gap-2">
        <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-600">
          <i className="fa-solid fa-star" aria-hidden="true" />
          {badge.points || 0} pts
        </span>
        {/* Opens the list of everyone who holds this badge. */}
        <button type="button" onClick={() => onShowRecipients(badge)} className="rounded text-xs font-medium text-brand-blue underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-200">
          {badge.recognitions_count ?? badge.recognitions?.length ?? 0} awarded
        </button>
      </div>
      {canManage && !badge.archived_at && (
        <button type="button" onClick={() => onGrant(badge)} className="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
          <i className="fa-solid fa-user-plus" aria-hidden="true" />Grant to an employee
        </button>
      )}
    </article>
  )
}
