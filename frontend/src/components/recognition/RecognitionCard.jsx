import { recognitionStatusLabel, recognitionStatusTone, formatDate } from '../../lib/recognition'

export default function RecognitionCard({
  recognition,
  canManage,
  onEdit,
  onDelete,
  onRestore,
  onApprove,
  onReject,
}) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex min-w-0 flex-1 gap-3">
          <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-brand-blue text-sm font-bold text-white">
            {recognition.to_employee?.user?.name?.charAt(0) || '?'}
          </div>
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-sm font-semibold text-slate-900">{recognition.title}</h3>
              <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${recognitionStatusTone(recognition.status)}`}>
                {recognitionStatusLabel(recognition.status)}
              </span>
              {recognition.category && (
                <span className="inline-flex rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-600">
                  {recognition.category.name}
                </span>
              )}
              {recognition.badge && (
                <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-600">
                  <i className={`fa-solid ${recognition.badge.icon || 'fa-award'}`} aria-hidden="true" />
                  {recognition.badge.name}
                </span>
              )}
              {recognition.archived_at && (
                <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            {recognition.description && <p className="mt-1 text-sm text-slate-500">{recognition.description}</p>}
            <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
              <span><i className="fa-solid fa-arrow-right mr-1" aria-hidden="true" /> From {recognition.from_employee?.user?.name || 'Unknown'}</span>
              <span><i className="fa-solid fa-user mr-1" aria-hidden="true" /> To {recognition.to_employee?.user?.name || 'Unknown'}</span>
              <span><i className="fa-solid fa-star mr-1" aria-hidden="true" /> {recognition.points || 0} pts</span>
              <span><i className="fa-regular fa-calendar mr-1" aria-hidden="true" /> {formatDate(recognition.recognized_at)}</span>
              {recognition.approver && <span><i className="fa-solid fa-check-circle mr-1" aria-hidden="true" /> By {recognition.approver.name}</span>}
            </div>
          </div>
        </div>

        <div className="flex items-center gap-1">
          {canManage && !recognition.archived_at && recognition.status === 'pending' && (
            <>
              <button
                type="button"
                onClick={() => onApprove(recognition)}
                aria-label="Approve"
                title="Approve"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50"
              >
                <i className="fa-solid fa-check-circle" aria-hidden="true" />
              </button>
              <button
                type="button"
                onClick={() => onReject(recognition)}
                aria-label="Reject"
                title="Reject"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
              >
                <i className="fa-solid fa-xmark-circle" aria-hidden="true" />
              </button>
            </>
          )}
          {canManage && !recognition.archived_at && (
            <>
              <button
                type="button"
                onClick={() => onEdit(recognition)}
                aria-label="Edit recognition"
                title="Edit recognition"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
              <button
                type="button"
                onClick={() => onDelete(recognition)}
                aria-label="Archive recognition"
                title="Archive recognition"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            </>
          )}
          {canManage && recognition.archived_at && (
            <button
              type="button"
              onClick={() => onRestore(recognition)}
              aria-label="Restore recognition"
              title="Restore recognition"
              className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
            >
              <i className="fa-solid fa-rotate-left" aria-hidden="true" />
            </button>
          )}
        </div>
      </div>
    </article>
  )
}
