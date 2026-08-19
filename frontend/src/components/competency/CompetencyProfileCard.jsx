import { proficiencyLabel, proficiencyTone } from '../../lib/competencies'

export default function CompetencyProfileCard({ profile, canManage, onEdit, onDelete }) {
  const level = profile.proficiency_level ?? 0

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${proficiencyTone(level)}`}>
            {proficiencyLabel(level)}
          </span>
          <h3 className="mt-3 truncate text-base font-semibold text-slate-900">
            {profile.employee?.user?.name || `Employee #${profile.employee_id}`}
          </h3>
        </div>
        {canManage && (
          <div className="flex flex-shrink-0 items-center gap-1">
            <button
              type="button"
              onClick={() => onEdit(profile)}
              aria-label={`Edit assessment for ${profile.employee?.user?.name || 'employee'}`}
              title="Edit assessment"
              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
            >
              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
            </button>
            <button
              type="button"
              onClick={() => onDelete(profile)}
              aria-label={`Delete assessment for ${profile.employee?.user?.name || 'employee'}`}
              title="Delete assessment"
              className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
            >
              <i className="fa-regular fa-trash-can" aria-hidden="true" />
            </button>
          </div>
        )}
      </div>

      <p className="mt-2 line-clamp-2 min-h-10 text-sm leading-5 text-slate-500">
        {profile.notes || 'No notes provided.'}
      </p>

      <div className="mt-4 grid grid-cols-2 gap-3 border-y border-slate-100 py-3 text-xs">
        <div>
          <p className="font-medium text-slate-400">Competency</p>
          <p className="mt-1 truncate font-semibold text-slate-700">{profile.competency?.name || '-'}</p>
        </div>
        <div>
          <p className="font-medium text-slate-400">Category</p>
          <p className="mt-1 truncate font-semibold text-slate-700">{profile.competency?.category?.name || '-'}</p>
        </div>
      </div>

      <div className="mt-auto pt-4">
        <p className="text-xs text-slate-400">
          Assessed by <strong className="text-slate-600">{profile.assessor?.name || '-'}</strong>
          {profile.assessed_at && ` · ${new Date(profile.assessed_at).toLocaleDateString()}`}
        </p>
      </div>
    </article>
  )
}
