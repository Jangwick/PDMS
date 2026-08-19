export default function CompetencyCategoryCard({ category, canManage, onEdit, onDelete }) {
  const count = category.competencies_count ?? category.competencies?.length ?? 0

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <h3 className="truncate text-base font-semibold text-slate-900">{category.name}</h3>
        </div>
        {canManage && (
          <div className="flex flex-shrink-0 items-center gap-1">
            <button
              type="button"
              onClick={() => onEdit(category)}
              aria-label={`Edit ${category.name}`}
              title="Edit category"
              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
            >
              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
            </button>
            <button
              type="button"
              onClick={() => onDelete(category)}
              aria-label={`Delete ${category.name}`}
              title="Delete category"
              className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
            >
              <i className="fa-regular fa-trash-can" aria-hidden="true" />
            </button>
          </div>
        )}
      </div>

      <p className="mt-2 line-clamp-2 min-h-10 text-sm leading-5 text-slate-500">
        {category.description || 'No description provided.'}
      </p>

      <div className="mt-auto flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
        <span className="text-xs text-slate-400">
          <strong className="text-slate-700">{count}</strong> {count === 1 ? 'competency' : 'competencies'}
        </span>
        {count > 0 && (
          <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-600">
            Has items
          </span>
        )}
      </div>
    </article>
  )
}
