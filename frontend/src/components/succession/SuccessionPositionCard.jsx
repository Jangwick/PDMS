import { useState } from 'react'
import {
  positionStatusLabel,
  positionStatusTone,
  urgencyLabel,
  urgencyTone,
  readinessLabel,
  readinessTone,
  successorStatusLabel,
  successorStatusTone,
} from '../../lib/succession'

export default function SuccessionPositionCard({
  position,
  canManage,
  onEdit,
  onDelete,
  onAddCandidate,
  onEditCandidate,
  onDeleteCandidate,
}) {
  const [expanded, setExpanded] = useState(false)
  const successors = position.successors || []

  return (
    <article className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-base font-semibold text-slate-900">{position.job_position?.title || 'Unknown Position'}</h3>
              {position.is_critical && (
                <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-600">
                  <i className="fa-solid fa-triangle-exclamation" aria-hidden="true" />
                  Critical
                </span>
              )}
              <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${urgencyTone(position.urgency)}`}>
                {urgencyLabel(position.urgency) || 'No urgency'}
              </span>
              <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${positionStatusTone(position.status)}`}>
                {positionStatusLabel(position.status)}
              </span>
            </div>
            {position.notes && <p className="mt-1 text-sm text-slate-500">{position.notes}</p>}
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              {position.target_date && (
                <span className="inline-flex items-center gap-1">
                  <i className="fa-regular fa-calendar" aria-hidden="true" />
                  Target: {new Date(position.target_date).toLocaleDateString()}
                </span>
              )}
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-users" aria-hidden="true" />
                {successors.length} {successors.length === 1 ? 'candidate' : 'candidates'}
              </span>
            </div>
          </div>

          <div className="flex items-center gap-1">
            <button
              type="button"
              onClick={() => setExpanded((prev) => !prev)}
              aria-label={expanded ? 'Hide candidates' : 'View candidates'}
              title={expanded ? 'Hide candidates' : 'View candidates'}
              className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100"
            >
              <i className={`fa-solid ${expanded ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
            </button>
            {canManage && (
              <>
                <button
                  type="button"
                  onClick={() => onAddCandidate(position)}
                  aria-label="Add candidate"
                  title="Add candidate"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-solid fa-user-plus" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onEdit(position)}
                  aria-label="Edit position"
                  title="Edit position"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onDelete(position)}
                  aria-label="Delete position"
                  title="Delete position"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                >
                  <i className="fa-regular fa-trash-can" aria-hidden="true" />
                </button>
              </>
            )}
          </div>
        </div>
      </div>

      {expanded && (
        <div className="border-t border-slate-100 bg-slate-50 p-4">
          {successors.length === 0 ? (
            <p className="py-4 text-center text-sm text-slate-500">No successor candidates yet.</p>
          ) : (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {successors.map((successor) => (
                <div key={successor.id} className="rounded-lg border border-slate-200 bg-white p-4">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-center gap-3">
                      <div className="flex h-10 w-10 items-center justify-center rounded-full bg-brand-blue text-sm font-bold text-white">
                        {successor.employee?.user?.name?.charAt(0) || '?'}
                      </div>
                      <div>
                        <p className="text-sm font-semibold text-slate-900">{successor.employee?.user?.name || `Employee #${successor.employee_id}`}</p>
                        <p className="text-xs text-slate-500">{successor.employee?.job_position?.title || '-'}</p>
                      </div>
                    </div>
                    {canManage && (
                      <button
                        type="button"
                        onClick={() => onDeleteCandidate(position, successor)}
                        aria-label="Remove candidate"
                        title="Remove candidate"
                        className="flex h-7 w-7 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                      >
                        <i className="fa-regular fa-trash-can" aria-hidden="true" />
                      </button>
                    )}
                  </div>
                  <div className="mt-3 flex flex-wrap items-center gap-2">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${readinessTone(successor.readiness_level)}`}>
                      {readinessLabel(successor.readiness_level)}
                    </span>
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${successorStatusTone(successor.status)}`}>
                      {successorStatusLabel(successor.status)}
                    </span>
                    {successor.match_score > 0 && (
                      <span className="text-xs font-semibold text-slate-500">Match: {Number(successor.match_score).toFixed(0)}%</span>
                    )}
                  </div>
                  {canManage && (
                    <div className="mt-3 flex gap-2">
                      {Object.keys(readinessLevels).map((level) => (
                        <button
                          key={level}
                          type="button"
                          onClick={() => onEditCandidate(successor, level)}
                          className={`rounded-full px-2 py-0.5 text-xs font-semibold ${successor.readiness_level === level ? readinessTone(level) : 'bg-slate-50 text-slate-600 hover:bg-slate-100'}`}
                        >
                          {readinessLabel(level)}
                        </button>
                      ))}
                    </div>
                  )}
                  {successor.notes && <p className="mt-2 text-xs text-slate-500">{successor.notes}</p>}
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </article>
  )
}
