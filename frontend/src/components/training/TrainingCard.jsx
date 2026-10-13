export default function TrainingCard({ training, canManage, canManageExams, onView, onEdit, onDelete, onRestore, onAddSession, onExams }) {
  const sessions = training.sessions || []
  const attendeeCount = sessions.reduce((total, session) => total + (session.attendances?.length || 0), 0)

  return (
    <article className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-base font-semibold text-slate-900">{training.title}</h3>
              <span
                className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                  training.is_mandatory ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-600'
                }`}
              >
                {training.is_mandatory ? 'Mandatory' : 'Optional'}
              </span>
              {training.archived_at && (
                <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            <p className="mt-1 line-clamp-2 text-sm text-slate-500">{training.description || 'No description provided.'}</p>
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-chalkboard-user" aria-hidden="true" />
                {training.trainer_account?.name || training.trainer || 'TBD'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-location-dot" aria-hidden="true" />
                {training.location || 'TBD'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-calendar-days" aria-hidden="true" />
                {sessions.length} {sessions.length === 1 ? 'session' : 'sessions'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-users" aria-hidden="true" />
                {attendeeCount} attendance {attendeeCount === 1 ? 'record' : 'records'}
              </span>
            </div>
          </div>

          <div className="flex items-center gap-1">
            <button
              type="button"
              onClick={() => onView(training)}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <i className="fa-solid fa-users" aria-hidden="true" />
              Sessions &amp; attendees
            </button>
            {canManageExams && !training.archived_at && (
              <button
                type="button"
                onClick={() => onExams(training)}
                aria-label={`Exams for ${training.title}`}
                title="Exams"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-violet-600 hover:bg-violet-50"
              >
                <i className="fa-solid fa-file-circle-question" aria-hidden="true" />
              </button>
            )}
            {canManage && !training.archived_at && (
              <>
                <button
                  type="button"
                  onClick={() => onAddSession(training)}
                  aria-label={`Add session for ${training.title}`}
                  title="Add session"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-solid fa-circle-plus" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onEdit(training)}
                  aria-label={`Edit ${training.title}`}
                  title="Edit training"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onDelete(training)}
                  aria-label={`Archive ${training.title}`}
                  title="Archive training"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                >
                  <i className="fa-solid fa-box-archive" aria-hidden="true" />
                </button>
              </>
            )}
            {canManage && training.archived_at && (
              <button
                type="button"
                onClick={() => onRestore(training)}
                aria-label={`Restore ${training.title}`}
                title="Restore training"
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
