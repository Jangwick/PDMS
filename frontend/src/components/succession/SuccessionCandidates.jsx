import { readinessLevels, readinessLabel, readinessTone, successorStatusLabel, successorStatusTone } from '../../lib/succession'

// Modal body for one succession position: its successor candidates.
export default function SuccessionCandidates({ position, canManage, onAddCandidate, onEditCandidate, onDeleteCandidate, onRestoreCandidate }) {
  const successors = position.successors || []

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-500">
          <i className="fa-solid fa-users mr-1.5" aria-hidden="true" />{successors.length} {successors.length === 1 ? 'candidate' : 'candidates'}
          {position.target_date && (
            <>
              <span className="mx-2 text-slate-300">|</span>
              <i className="fa-regular fa-calendar mr-1.5" aria-hidden="true" />Target: {new Date(position.target_date).toLocaleDateString()}
            </>
          )}
        </p>
        {canManage && (
          <button type="button" onClick={() => onAddCandidate(position)} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">
            <i className="fa-solid fa-user-plus" aria-hidden="true" />Add candidate
          </button>
        )}
      </div>

      {successors.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-users text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No successor candidates yet</p>
        </div>
      ) : (
        <ul className="space-y-3">
          {successors.map((successor) => {
            const name = successor.employee?.user?.name || `Employee #${successor.employee_id}`

            return (
              <li key={successor.id} className="rounded-xl border border-slate-200 p-4">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex min-w-0 items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-blue text-sm font-bold text-white">
                      {successor.employee?.user?.name?.charAt(0) || '?'}
                    </div>
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-slate-900">
                        {name}
                        {successor.archived_at && <span className="ml-2 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
                      </p>
                      <p className="truncate text-xs text-slate-500">{successor.employee?.job_position?.title || '-'}</p>
                    </div>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${successorStatusTone(successor.status)}`}>
                      {successorStatusLabel(successor.status)}
                    </span>
                    {successor.match_score > 0 && <span className="text-xs font-semibold text-slate-500">Match: {Number(successor.match_score).toFixed(0)}%</span>}
                    {canManage && !successor.archived_at && (
                      <button type="button" onClick={() => onDeleteCandidate(position, successor)} aria-label={`Remove ${name}`} title="Remove candidate" className="flex h-7 w-7 items-center justify-center rounded-lg text-red-600 hover:bg-red-50">
                        <i className="fa-regular fa-trash-can" aria-hidden="true" />
                      </button>
                    )}
                    {canManage && successor.archived_at && (
                      <button type="button" onClick={() => onRestoreCandidate(position, successor)} aria-label={`Restore ${name}`} title="Restore candidate" className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                        <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                      </button>
                    )}
                  </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center gap-2">
                  <span className="text-xs font-semibold text-slate-500">Readiness</span>
                  {canManage && !successor.archived_at ? (
                    Object.keys(readinessLevels).map((level) => (
                      <button
                        key={level}
                        type="button"
                        onClick={() => onEditCandidate(successor, level)}
                        aria-pressed={successor.readiness_level === level}
                        className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${successor.readiness_level === level ? readinessTone(level) : 'bg-slate-50 text-slate-600 hover:bg-slate-100'}`}
                      >
                        {readinessLabel(level)}
                      </button>
                    ))
                  ) : (
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${readinessTone(successor.readiness_level)}`}>
                      {readinessLabel(successor.readiness_level)}
                    </span>
                  )}
                </div>
                {successor.notes && <p className="mt-2 text-xs text-slate-500">{successor.notes}</p>}
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
