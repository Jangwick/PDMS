import { positionStatusLabel, positionStatusTone, urgencyLabel, urgencyTone } from '../../lib/succession'

export default function SuccessionPositionCard({ position, canManage, onView, onEdit, onDelete, onRestore, onAddCandidate, onEditStaffing }) {
  const successors = position.successors || []

  return (
    <article className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-base font-semibold text-slate-900">{position.job_position?.title || 'Unknown Position'}</h3>
              {position.is_critical && (
                <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-600">
                  <i className="fa-solid fa-triangle-exclamation" aria-hidden="true" />
                  Critical
                </span>
              )}
              <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${urgencyTone(position.urgency)}`}>
                {urgencyLabel(position.urgency) || 'No urgency'}
              </span>
              <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${positionStatusTone(position.status)}`}>
                {positionStatusLabel(position.status)}
              </span>
              {position.archived_at && (
                <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            {position.notes && <p className="mt-1 text-sm text-slate-500">{position.notes}</p>}
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              {position.target_date && (
                <span className="inline-flex items-center gap-1">
                  <i className="fa-regular fa-calendar" aria-hidden="true" />
                  Target: {new Date(position.target_date).toLocaleDateString()}
                </span>
              )}
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-users" aria-hidden="true" />
                {successors.length} {successors.length === 1 ? 'candidate' : 'candidates'}
              </span>
            </div>
          </div>

          <div className="flex items-center gap-1">
            <button
              type="button"
              onClick={() => onView(position)}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <i className="fa-solid fa-users" aria-hidden="true" />
              Candidates
            </button>
            {canManage && !position.archived_at && (
              <>
                <button
                  type="button"
                  onClick={() => onAddCandidate(position)}
                  aria-label="Add candidate"
                  title="Add candidate"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-solid fa-user-plus" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onEdit(position)}
                  aria-label="Edit position"
                  title="Edit position"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                </button>
                {onEditStaffing && position.job_position && (
                  <button
                    type="button"
                    onClick={() => onEditStaffing(position)}
                    aria-label="Edit staffing details"
                    title="Edit staffing details (headcount, vacancies)"
                    className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                  >
                    <i className="fa-solid fa-user-clock" aria-hidden="true" />
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => onDelete(position)}
                  aria-label="Archive position"
                  title="Archive position"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                >
                  <i className="fa-solid fa-box-archive" aria-hidden="true" />
                </button>
              </>
            )}
            {canManage && position.archived_at && (
              <button
                type="button"
                onClick={() => onRestore(position)}
                aria-label="Restore position"
                title="Restore position"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            )}
          </div>
        </div>
      </div>
    </article>
  )
}
