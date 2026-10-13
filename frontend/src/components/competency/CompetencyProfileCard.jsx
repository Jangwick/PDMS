import { Link } from 'react-router-dom'
import { certifiableLevel, proficiencyLabel, proficiencyTone } from '../../lib/competencies'

export default function CompetencyProfileCard({ profile, canManage, onEdit, onDelete, onRestore, onGrant, onRevoke, granting }) {
  const level = profile.proficiency_level ?? 0

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${proficiencyTone(level)}`}>
              {proficiencyLabel(level)}
            </span>
            {profile.archived_at && (
              <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
              </span>
            )}
          </div>
          <h3 className="mt-3 truncate text-base font-semibold text-slate-900">
            {profile.employee?.user?.name || `Employee #${profile.employee_id}`}
          </h3>
        </div>
        {canManage && (
          <div className="flex flex-shrink-0 items-center gap-1">
            {!profile.archived_at && (
              <button
                type="button"
                onClick={() => onEdit(profile)}
                aria-label={`Edit assessment for ${profile.employee?.user?.name || 'employee'}`}
                title="Edit assessment"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
              </button>
            )}
            {profile.archived_at ? (
              <button
                type="button"
                onClick={() => onRestore(profile)}
                aria-label={`Restore assessment for ${profile.employee?.user?.name || 'employee'}`}
                title="Restore assessment"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            ) : (
              <button
                type="button"
                onClick={() => onDelete(profile)}
                aria-label={`Archive assessment for ${profile.employee?.user?.name || 'employee'}`}
                title="Archive assessment"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            )}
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
        {profile.suggested_level && profile.suggested_level !== profile.proficiency_level && (
          <p className="mt-1 text-xs text-slate-400">Suggested level was {profile.suggested_level}.</p>
        )}

        {/* An Admin decides whether a competent assessment earns a certificate. */}
        {profile.certified_at ? (
          <div className="mt-3 flex flex-wrap items-center gap-2">
            <Link to={`/certificates/competency/${profile.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
              <i className="fa-solid fa-award" aria-hidden="true" />Certificate
            </Link>
            <span className="text-xs text-slate-500">Certified {new Date(profile.certified_at).toLocaleDateString()}</span>
            {canManage && !profile.archived_at && (
              <button type="button" onClick={() => onRevoke(profile)} className="ml-auto rounded-lg px-2 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Revoke</button>
            )}
          </div>
        ) : canManage && !profile.archived_at && level >= certifiableLevel ? (
          <button type="button" onClick={() => onGrant(profile)} disabled={granting} className="mt-3 inline-flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 disabled:opacity-60">
            <i className={`fa-solid ${granting ? 'fa-circle-notch animate-spin' : 'fa-award'}`} aria-hidden="true" />
            {granting ? 'Granting...' : 'Grant certificate'}
          </button>
        ) : canManage && !profile.archived_at ? (
          <p className="mt-3 text-xs text-slate-400">A certificate can be granted from {proficiencyLabel(certifiableLevel)} level.</p>
        ) : null}
      </div>
    </article>
  )
}
