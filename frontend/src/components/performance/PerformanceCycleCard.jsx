import { cycleDateRange, cycleStatuses } from '../../lib/performance'

export default function PerformanceCycleCard({ cycle, canManage, onEdit, onDelete, onRestore }) {
  const status = cycleStatuses[cycle.status] || cycleStatuses.planning

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${status.tone}`}>
              {status.label}
            </span>
            {cycle.archived_at && (
              <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
              </span>
            )}
          </div>
          <h3 className="mt-3 truncate text-base font-semibold text-slate-900">{cycle.name}</h3>
        </div>
        {canManage && (
          <div className="flex flex-shrink-0 items-center gap-1">
            {!cycle.archived_at && (
              <button
                type="button"
                onClick={() => onEdit(cycle)}
                aria-label={`Edit ${cycle.name}`}
                title="Edit cycle"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
            )}
            {cycle.archived_at ? (
              <button
                type="button"
                onClick={() => onRestore(cycle)}
                aria-label={`Restore ${cycle.name}`}
                title="Restore cycle"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            ) : (
              <button
                type="button"
                onClick={() => onDelete(cycle)}
                aria-label={`Archive ${cycle.name}`}
                title="Archive cycle"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            )}
          </div>
        )}
      </div>

      <div className="mt-4 grid grid-cols-2 gap-3 border-y border-slate-100 py-3 text-xs">
        <div>
          <p className="font-medium text-slate-400">Start date</p>
          <p className="mt-1 font-semibold text-slate-700">
            {cycle.start_date ? new Date(cycle.start_date).toLocaleDateString() : '-'}
          </p>
        </div>
        <div>
          <p className="font-medium text-slate-400">End date</p>
          <p className="mt-1 font-semibold text-slate-700">
            {cycle.end_date ? new Date(cycle.end_date).toLocaleDateString() : '-'}
          </p>
        </div>
      </div>

      <div className="mt-auto pt-4">
        <p className="text-xs text-slate-500">
          <i className="fa-regular fa-calendar mr-1" aria-hidden="true" />
          {cycleDateRange(cycle)}
        </p>
      </div>
    </article>
  )
}
