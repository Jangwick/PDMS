export default function RecognitionCategoryCard({ category, canManage, onEdit, onDelete, onRestore, onGrant, onShowRecipients }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <div className="mb-3 flex items-start justify-between gap-3">
        <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-xl text-blue-600">
          <i className="fa-solid fa-tag" aria-hidden="true" />
        </div>
        {canManage && (
          <div className="flex items-center gap-1">
            {!category.archived_at && (
              <button
                type="button"
                onClick={() => onEdit(category)}
                aria-label="Edit category"
                title="Edit category"
                className="flex h-7 w-7 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
            )}
            {category.archived_at ? (
              <button
                type="button"
                onClick={() => onRestore(category)}
                aria-label="Restore category"
                title="Restore category"
                className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            ) : (
              <button
                type="button"
                onClick={() => onDelete(category)}
                aria-label="Archive category"
                title="Archive category"
                className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            )}
          </div>
        )}
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="text-sm font-semibold text-slate-900">{category.name}</h3>
        {category.archived_at && <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
      </div>
      <p className="mt-1 text-xs text-slate-500">{category.description || 'No description.'}</p>
      <div className="mt-3 flex items-center gap-3">
        {/* Opens the list of everyone recognised in this category. */}
        <button type="button" onClick={() => onShowRecipients(category)} className="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-600 hover:bg-blue-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-200">
          {category.recognitions_count ?? 0} {category.recognitions_count === 1 ? 'recognition' : 'recognitions'}
        </button>
        {category.points > 0 && <span className="text-xs text-slate-500">+{category.points} pts</span>}
      </div>
      {canManage && !category.archived_at && (
        <button type="button" onClick={() => onGrant(category)} className="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
          <i className="fa-solid fa-user-plus" aria-hidden="true" />Grant to an employee
        </button>
      )}
    </article>
  )
}
