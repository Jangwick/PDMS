import { reviewStatuses, reviewEmployeeName } from '../../lib/performance'

export default function PerformanceReviewCard({ review, canManage, onView, onEdit, onDelete }) {
  const status = reviewStatuses[review.status] || reviewStatuses.pending
  const score = review.overall_score

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${status.tone}`}>
              {status.label}
            </span>
            {score !== null && score !== undefined && (
              <span className="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                Score: {Number(score).toFixed(2)}
              </span>
            )}
          </div>
          <button
            type="button"
            onClick={() => onView(review)}
            className="mt-3 block max-w-full text-left focus:outline-none focus:ring-2 focus:ring-blue-300"
          >
            <h3 className="truncate text-base font-semibold text-slate-900 hover:text-brand-blue">
              {reviewEmployeeName(review)}
            </h3>
          </button>
        </div>
        <div className="flex flex-shrink-0 items-center gap-1">
          <button
            type="button"
            onClick={() => onView(review)}
            aria-label={`View review for ${reviewEmployeeName(review)}`}
            title="View review"
            className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
          >
            <i className="fa-regular fa-eye" aria-hidden="true" />
          </button>
          {canManage && (
            <>
              <button
                type="button"
                onClick={() => onEdit(review)}
                aria-label={`Edit review for ${reviewEmployeeName(review)}`}
                title="Edit review"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
              <button
                type="button"
                onClick={() => onDelete(review)}
                aria-label={`Delete review for ${reviewEmployeeName(review)}`}
                title="Delete review"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
              >
                <i className="fa-regular fa-trash-can" aria-hidden="true" />
              </button>
            </>
          )}
        </div>
      </div>

      <p className="mt-2 line-clamp-2 min-h-10 text-sm leading-5 text-slate-500">
        {review.summary || 'No summary provided.'}
      </p>

      <div className="mt-4 grid grid-cols-2 gap-3 border-y border-slate-100 py-3 text-xs">
        <div>
          <p className="font-medium text-slate-400">Cycle</p>
          <p className="mt-1 truncate font-semibold text-slate-700">{review.cycle?.name || '-'}</p>
        </div>
        <div>
          <p className="font-medium text-slate-400">Manager</p>
          <p className="mt-1 truncate font-semibold text-slate-700">{review.manager?.name || '-'}</p>
        </div>
      </div>

      <div className="mt-auto flex items-center justify-between gap-3 pt-5">
        <span className="text-xs text-slate-400">
          {review.assessors?.length ?? 0} assessors · {review.feedbacks?.length ?? 0} feedback
        </span>
        <button
          type="button"
          onClick={() => onView(review)}
          className="inline-flex items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-brand-blue hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-300"
        >
          <i className="fa-solid fa-magnifying-glass" aria-hidden="true" />
          View details
        </button>
      </div>
    </article>
  )
}
