import { competencyStatuses } from '../../lib/competencies'

export default function CompetencyCard({ competency, canManage, onEdit, onDelete, onRestore }) {
  const status = competency.is_active ? competencyStatuses.active : competencyStatuses.inactive
  const criteriaRows = Array.isArray(competency.level_criteria) ? competency.level_criteria : []
  const levelsText = criteriaRows.length
    ? criteriaRows.map((row) => row.label).join(' · ')
    : competency.proficiency_levels?.join(' · ') || 'Default 5-level scale'

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${status.tone}`}>
              {status.label}
            </span>
            {competency.archived_at && (
              <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
              </span>
            )}
          </div>
          <h3 className="mt-3 truncate text-base font-semibold text-slate-900">{competency.name}</h3>
        </div>
        {canManage && (
          <div className="flex flex-shrink-0 items-center gap-1">
            {!competency.archived_at && (
              <button
                type="button"
                onClick={() => onEdit(competency)}
                aria-label={`Edit ${competency.name}`}
                title="Edit competency"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
            )}
            {competency.archived_at ? (
              <button
                type="button"
                onClick={() => onRestore(competency)}
                aria-label={`Restore ${competency.name}`}
                title="Restore competency"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            ) : (
              <button
                type="button"
                onClick={() => onDelete(competency)}
                aria-label={`Archive ${competency.name}`}
                title="Archive competency"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            )}
          </div>
        )}
      </div>

      <p className="mt-2 line-clamp-2 min-h-10 text-sm leading-5 text-slate-500">
        {competency.description || 'No description provided.'}
      </p>

      <div className="mt-4 grid grid-cols-2 gap-3 border-y border-slate-100 py-3 text-xs">
        <div>
          <p className="font-medium text-slate-400">Category</p>
          <p className="mt-1 truncate font-semibold text-slate-700">{competency.category?.name || '-'}</p>
        </div>
        <div>
          <p className="font-medium text-slate-400">Levels</p>
          <p className="mt-1 truncate font-semibold text-slate-700">{criteriaRows.length || competency.proficiency_levels?.length || 0}</p>
        </div>
      </div>

      <div className="mt-auto pt-4">
        <p className="text-xs text-slate-400">{levelsText}</p>
        {criteriaRows.length > 0 && (
          <details className="mt-2">
            <summary className="cursor-pointer text-xs font-semibold text-brand-blue">Level criteria</summary>
            <table className="mt-2 w-full text-left text-xs">
              <thead>
                <tr className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                  <th className="pb-1.5 pr-2">Level</th>
                  <th className="pb-1.5 pr-2">Label</th>
                  <th className="pb-1.5">Criteria</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {criteriaRows.map((row) => (
                  <tr key={row.level}>
                    <td className="py-1.5 pr-2 font-semibold text-slate-700">{row.level}</td>
                    <td className="py-1.5 pr-2 text-slate-600">{row.label}</td>
                    <td className="py-1.5 text-slate-500">{row.criteria}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </details>
        )}
      </div>
    </article>
  )
}
