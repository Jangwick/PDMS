import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { readinessLevels, readinessLabel, readinessTone, successorStatusLabel, successorStatusTone } from '../../lib/succession'
import { apiError, basisComponent, basisComponentIcon, basisComponentLabel, basisPeriodLabel, normalizeBasis } from '../../lib/vacancies'

const componentKeys = ['competency_fit', 'performance', 'workforce', 'tenure']

// The four readiness-basis rows for one candidate (ReadinessService output).
function ReadinessBasis({ successor }) {
  const basis = normalizeBasis(successor.basis)
  if (!basis) {
    return <p className="mt-3 text-xs text-slate-500">No readiness basis calculated yet — run a recalculation to score this candidate.</p>
  }

  const period = basisPeriodLabel(basis)
  const source = basis.source ?? basis.components?.workforce?.source
  const score = basis.score ?? null

  return (
    <div className="mt-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3">
      <div className="flex flex-wrap items-center gap-2 text-xs">
        <span className="font-semibold text-slate-700">
          Score {score ?? '—'}/100
          {basis.level && (
            <>
              <span className="mx-1.5 text-slate-300">→</span>
              suggested <span className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ${readinessTone(basis.level)}`}>{readinessLabel(basis.level)}</span>
            </>
          )}
        </span>
        {basis.partial && (
          <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-600" title="Part of the score could not be computed">
            <i className="fa-solid fa-circle-half-stroke" aria-hidden="true" />
            partial — workforce data missing
          </span>
        )}
      </div>

      <ul className="mt-2.5 space-y-1.5">
        {componentKeys.map((key) => {
          const part = basisComponent(basis, key)
          return (
            <li key={key} className="flex items-center gap-2 text-xs text-slate-600">
              <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-white text-slate-400 ring-1 ring-inset ring-slate-200">
                <i className={`fa-solid ${basisComponentIcon(key)}`} aria-hidden="true" />
              </span>
              <span className="min-w-0 flex-1">
                <span className="font-medium text-slate-700">{basisComponentLabel(key)}</span>
                {part.weight !== null && part.weight !== undefined && <span className="ml-1 text-slate-400">({Math.round(part.weight)}%)</span>}
                {part.detail && <span className="ml-1 text-slate-400">— {part.detail}</span>}
              </span>
              <span className="shrink-0 font-semibold tabular-nums text-slate-700">
                {part.missing
                  ? <span className="font-normal italic text-slate-400">{key === 'workforce' ? 'no HR2 data' : 'no data'}</span>
                  : part.score}
              </span>
            </li>
          )
        })}
      </ul>

      {(period || source || successor.basis_calculated_at) && (
        <p className="mt-2.5 border-t border-slate-200 pt-2 text-[11px] text-slate-400">
          {period && <>Period {period}</>}
          {period && (source || successor.basis_calculated_at) && ' · '}
          {source && <>{String(source).replaceAll('_', ' ')}</>}
          {source && successor.basis_calculated_at && ' · '}
          {successor.basis_calculated_at && <>calculated {new Date(successor.basis_calculated_at).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</>}
        </p>
      )}
    </div>
  )
}

// Modal body for one succession position: its successor candidates.
export default function SuccessionCandidates({ position, canManage, onAddCandidate, onDeleteCandidate, onRestoreCandidate, onNotice }) {
  const queryClient = useQueryClient()
  const successors = position.successors || []

  const [basisOpen, setBasisOpen] = useState(new Set())
  // { successorId, level } while an override reason is being typed.
  const [overrideTarget, setOverrideTarget] = useState(null)
  const [overrideReason, setOverrideReason] = useState('')
  const [overrideError, setOverrideError] = useState('')

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['succession-positions'] })

  const updateReadiness = useMutation({
    mutationFn: ({ successorId, payload }) => api.put(`/successors/${successorId}/readiness`, payload),
    onSuccess: () => {
      refresh()
      setOverrideTarget(null)
      setOverrideReason('')
      setOverrideError('')
      onNotice?.('Candidate readiness updated.')
    },
    onError: (err, variables) => {
      const message = apiError(err, 'Failed to update readiness.')
      // The server asks for a reason whenever the pick overrides the computed
      // basis — open the inline editor instead of dropping the request.
      if (/reason/i.test(message) && !variables.payload?.override_reason) {
        setOverrideTarget({ successorId: variables.successorId, level: variables.payload.readiness_level })
        setOverrideError('A reason is required to override the computed level.')
        return
      }
      if (overrideTarget) setOverrideError(message)
      else onNotice?.(message, 'error')
    },
  })

  const recalculate = useMutation({
    mutationFn: (successorId) => api.post(`/successors/${successorId}/recalculate-readiness`),
    onSuccess: () => { refresh(); onNotice?.('Readiness basis recalculated.') },
    onError: (err) => onNotice?.(apiError(err, 'Failed to recalculate the readiness basis.'), 'error'),
  })

  const pickLevel = (successor, level) => {
    if (level === successor.readiness_level) return
    const suggested = normalizeBasis(successor.basis)?.level
    // Picking a different level than the computed one is an override — the
    // admin has to say why (422 when the reason is missing).
    if (suggested && level !== suggested) {
      setOverrideTarget({ successorId: successor.id, level })
      setOverrideReason('')
      setOverrideError('')
      return
    }
    updateReadiness.mutate({ successorId: successor.id, payload: { readiness_level: level } })
  }

  const submitOverride = (event) => {
    event.preventDefault()
    if (!overrideReason.trim()) {
      setOverrideError('A reason is required to override the computed level.')
      return
    }
    updateReadiness.mutate({
      successorId: overrideTarget.successorId,
      payload: { readiness_level: overrideTarget.level, override_reason: overrideReason.trim() },
    })
  }

  const cancelOverride = () => {
    setOverrideTarget(null)
    setOverrideReason('')
    setOverrideError('')
  }

  const toggleBasis = (id) => {
    setBasisOpen((current) => {
      const next = new Set(current)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-500">
          <i className="fa-solid fa-users mr-1.5" aria-hidden="true" />{successors.length} {successors.length === 1 ? 'candidate' : 'candidates'}
          {position.target_date && (
            <>
              <span className="mx-2 text-slate-300">|</span>
              <i className="fa-regular fa-calendar mr-1.5" aria-hidden="true" />Target: {new Date(position.target_date).toLocaleDateString()}
            </>
          )}
        </p>
        {canManage && (
          <button type="button" onClick={() => onAddCandidate(position)} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">
            <i className="fa-solid fa-user-plus" aria-hidden="true" />Add candidate
          </button>
        )}
      </div>

      {successors.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-users text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No successor candidates yet</p>
        </div>
      ) : (
        <ul className="space-y-3">
          {successors.map((successor) => {
            const name = successor.employee?.user?.name || `Employee #${successor.employee_id}`
            const overridden = Boolean(successor.overridden || successor.override_reason)
            const isBasisOpen = basisOpen.has(successor.id)
            const isEditingOverride = overrideTarget?.successorId === successor.id

            return (
              <li key={successor.id} className="rounded-xl border border-slate-200 p-4">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex min-w-0 items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-blue text-sm font-bold text-white">
                      {successor.employee?.user?.name?.charAt(0) || '?'}
                    </div>
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-slate-900">
                        {name}
                        {successor.archived_at && <span className="ml-2 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
                      </p>
                      <p className="truncate text-xs text-slate-500">{successor.employee?.job_position?.title || '-'}</p>
                    </div>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${successorStatusTone(successor.status)}`}>
                      {successorStatusLabel(successor.status)}
                    </span>
                    {successor.match_score > 0 && <span className="text-xs font-semibold text-slate-500">Match: {Number(successor.match_score).toFixed(0)}%</span>}
                    {canManage && !successor.archived_at && (
                      <button type="button" onClick={() => onDeleteCandidate(position, successor)} aria-label={`Remove ${name}`} title="Remove candidate" className="flex h-7 w-7 items-center justify-center rounded-lg text-red-600 hover:bg-red-50">
                        <i className="fa-regular fa-trash-can" aria-hidden="true" />
                      </button>
                    )}
                    {canManage && successor.archived_at && (
                      <button type="button" onClick={() => onRestoreCandidate(position, successor)} aria-label={`Restore ${name}`} title="Restore candidate" className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                        <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                      </button>
                    )}
                  </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center gap-2">
                  <span className="text-xs font-semibold text-slate-500">Readiness</span>
                  {canManage && !successor.archived_at ? (
                    Object.keys(readinessLevels).map((level) => (
                      <button
                        key={level}
                        type="button"
                        onClick={() => pickLevel(successor, level)}
                        aria-pressed={successor.readiness_level === level}
                        className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${successor.readiness_level === level ? readinessTone(level) : 'bg-slate-50 text-slate-600 hover:bg-slate-100'}`}
                      >
                        {readinessLabel(level)}
                      </button>
                    ))
                  ) : (
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${readinessTone(successor.readiness_level)}`}>
                      {readinessLabel(successor.readiness_level)}
                    </span>
                  )}
                  {overridden && (
                    <span
                      className="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-600"
                      title={successor.override_reason || 'Manually overridden'}
                    >
                      <i className="fa-solid fa-user-pen" aria-hidden="true" />
                      overridden
                    </span>
                  )}
                </div>

                {isEditingOverride && (
                  <form onSubmit={submitOverride} className="mt-3 rounded-lg border border-violet-200 bg-violet-50/60 p-3">
                    <label htmlFor={`override-reason-${successor.id}`} className="text-xs font-semibold text-slate-700">
                      Override to {readinessLabel(overrideTarget.level)} — reason required
                    </label>
                    <div className="mt-1.5 flex flex-col gap-2 sm:flex-row">
                      <input
                        id={`override-reason-${successor.id}`}
                        value={overrideReason}
                        onChange={(event) => { setOverrideReason(event.target.value); setOverrideError('') }}
                        placeholder="Why is the computed level being overridden?"
                        maxLength={255}
                        className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                      />
                      <div className="flex shrink-0 gap-2">
                        <button type="button" onClick={cancelOverride} className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                          Cancel
                        </button>
                        <button
                          type="submit"
                          disabled={updateReadiness.isPending}
                          className="inline-flex items-center gap-1.5 rounded-lg bg-brand-blue px-3 py-2 text-xs font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
                        >
                          <i className={`fa-solid ${updateReadiness.isPending ? 'fa-circle-notch animate-spin' : 'fa-check'}`} aria-hidden="true" />
                          Save
                        </button>
                      </div>
                    </div>
                    {overrideError && <p role="alert" className="mt-1.5 text-xs text-red-600">{overrideError}</p>}
                  </form>
                )}

                {!isEditingOverride && overridden && successor.override_reason && (
                  <p className="mt-2 text-xs italic text-slate-400">Override reason: {successor.override_reason}</p>
                )}

                <div className="mt-3 flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    onClick={() => toggleBasis(successor.id)}
                    aria-expanded={isBasisOpen}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                  >
                    <i className={`fa-solid ${isBasisOpen ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
                    Readiness basis
                  </button>
                  {canManage && !successor.archived_at && (
                    <button
                      type="button"
                      onClick={() => recalculate.mutate(successor.id)}
                      disabled={recalculate.isPending}
                      className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-50"
                    >
                      <i className={`fa-solid fa-rotate ${recalculate.isPending ? 'animate-spin' : ''}`} aria-hidden="true" />
                      Recalculate
                    </button>
                  )}
                </div>

                {isBasisOpen && <ReadinessBasis successor={successor} />}
                {successor.notes && <p className="mt-2 text-xs text-slate-500">{successor.notes}</p>}
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
