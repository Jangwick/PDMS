export default function RecognitionCategoryCard({ category, canManage, onEdit, onDelete }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <div className="mb-3 flex items-start justify-between gap-3">
        <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-xl text-blue-600">
          <i className="fa-solid fa-tag" aria-hidden="true" />
        </div>
        {canManage && (
          <div className="flex items-center gap-1">
            <button
              type="button"
              onClick={() => onEdit(category)}
              aria-label="Edit category"
              title="Edit category"
              className="flex h-7 w-7 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
            >
              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
            </button>
            <button
              type="button"
              onClick={() => onDelete(category)}
              aria-label="Delete category"
              title="Delete category"
              className="flex h-7 w-7 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
            >
              <i className="fa-regular fa-trash-can" aria-hidden="true" />
            </button>
          </div>
        )}
      </div>
      <h3 className="text-sm font-semibold text-slate-900">{category.name}</h3>
      <p className="mt-1 text-xs text-slate-500">{category.description || 'No description.'}</p>
      <div className="mt-3 flex items-center gap-3">
        <span className="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-600">{category.recognitions_count ?? 0} recognitions</span>
        {category.points > 0 && <span className="text-xs text-slate-500">+{category.points} pts</span>}
      </div>
    </article>
  )
}
