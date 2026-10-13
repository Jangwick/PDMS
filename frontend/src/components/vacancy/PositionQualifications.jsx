import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import {
  apiError,
  asList,
  initialQualificationForm,
  qualificationPayload,
  qualificationTypeIcon,
  qualificationTypeLabel,
  qualificationTypes,
} from '../../lib/vacancies'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

// What the row is called in the list: the linked record's name when the
// server expanded it, else the free-text description, else the type.
function qualificationLabel(qualification) {
  return (
    qualification.label ||
    qualification.competency?.name ||
    qualification.skill?.name ||
    qualification.training?.title ||
    qualification.description ||
    qualificationTypeLabel(qualification.type)
  )
}

// The reference pickers a qualification type needs; competency covers both
// "competency" and "certification" rows (PositionFitService reads it off the
// employee's competency profile either way).
function refFieldFor(type) {
  if (type === 'competency' || type === 'certification') return { key: 'competency_id', list: 'competencies', label: 'Competency' }
  if (type === 'skill') return { key: 'skill_id', list: 'skills', label: 'Skill' }
  if (type === 'training') return { key: 'training_id', list: 'trainings', label: 'Training' }
  return null
}

function refOptionLabel(item) {
  return item?.name || item?.title || `#${item?.id}`
}

// The qualifications block inside an expanded vacancy card: the current list,
// archive/restore, and the Admin "add" form.
export default function PositionQualifications({ position, canManage, references, onNotice }) {
  const queryClient = useQueryClient()
  const [formOpen, setFormOpen] = useState(false)
  const [form, setForm] = useState(initialQualificationForm)
  const [formError, setFormError] = useState('')

  const { data: qualificationsData, isLoading } = useQuery({
    queryKey: ['vacancies', 'qualifications', position.id],
    queryFn: async () => (await api.get(`/job-positions/${position.id}/qualifications`)).data,
  })

  // The dedicated endpoint wins once loaded; the list payload's `qualifications` is the fallback.
  const qualifications = qualificationsData === undefined ? asList(position.qualifications) : asList(qualificationsData)

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['vacancies'] })
    queryClient.invalidateQueries({ queryKey: ['qualified', position.id] })
  }

  const addQualification = useMutation({
    mutationFn: (payload) => api.post(`/job-positions/${position.id}/qualifications`, payload),
    onSuccess: () => {
      refresh()
      setForm(initialQualificationForm)
      setFormError('')
      setFormOpen(false)
      onNotice?.('Qualification added.')
    },
    onError: (err) => setFormError(apiError(err, 'Failed to add the qualification.')),
  })

  const archiveQualification = useMutation({
    mutationFn: (id) => api.post(`/position-qualifications/${id}/archive`),
    onSuccess: () => { refresh(); onNotice?.('Qualification archived.') },
    onError: (err) => onNotice?.(apiError(err, 'Failed to archive the qualification.'), 'error'),
  })

  const restoreQualification = useMutation({
    mutationFn: (id) => api.post(`/position-qualifications/${id}/restore`),
    onSuccess: () => { refresh(); onNotice?.('Qualification restored.') },
    onError: (err) => onNotice?.(apiError(err, 'Failed to restore the qualification.'), 'error'),
  })

  const update = (field) => (event) =>
    setForm((current) => ({ ...current, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value }))

  const refField = refFieldFor(form.type)
  const refOptions = refField ? asList(references?.[refField.list]) : []

  const submit = (event) => {
    event.preventDefault()
    setFormError('')
    addQualification.mutate(qualificationPayload(form))
  }

  return (
    <div>
      <div className="flex items-center justify-between gap-3">
        <h4 className="text-xs font-semibold uppercase tracking-wider text-slate-500">
          <i className="fa-solid fa-list-check mr-1.5" aria-hidden="true" />
          Qualifications
        </h4>
        {canManage && (
          <button
            type="button"
            onClick={() => { setFormOpen((open) => !open); setFormError('') }}
            aria-expanded={formOpen}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <i className={`fa-solid ${formOpen ? 'fa-xmark' : 'fa-plus'}`} aria-hidden="true" />
            {formOpen ? 'Close form' : 'Add qualification'}
          </button>
        )}
      </div>

      {isLoading ? (
        <div className="mt-3 space-y-2" aria-label="Loading qualifications">
          {Array.from({ length: 2 }, (_, index) => <div key={index} className="h-9 animate-pulse rounded-lg bg-slate-100" />)}
        </div>
      ) : qualifications.length === 0 ? (
        <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500">
          No qualifications defined — every employee scores a fit of 100% until requirements are added.
        </p>
      ) : (
        <div className="mt-3 overflow-x-auto">
          <table className="w-full min-w-[560px] text-left text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                <th className="py-2 pr-4">Qualification</th>
                <th className="py-2 pr-4">Min. level</th>
                <th className="py-2 pr-4">Requirement</th>
                {canManage && <th className="py-2 text-right">Actions</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {qualifications.map((qualification) => (
                <tr key={qualification.id} className={qualification.archived_at ? 'opacity-60' : ''}>
                  <td className="py-2.5 pr-4">
                    <span className="inline-flex items-center gap-2">
                      <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                        <i className={`fa-solid ${qualificationTypeIcon(qualification.type)} text-xs`} aria-hidden="true" />
                      </span>
                      <span>
                        <span className="block font-medium text-slate-800">{qualificationLabel(qualification)}</span>
                        <span className="block text-[11px] capitalize text-slate-400">{qualificationTypeLabel(qualification.type)}</span>
                      </span>
                    </span>
                    {qualification.archived_at && (
                      <span className="ml-2 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                        <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                      </span>
                    )}
                  </td>
                  <td className="py-2.5 pr-4 text-slate-600">
                    {qualification.min_level ? (
                      qualification.type === 'experience' ? `${qualification.min_level} yrs` : `Level ${qualification.min_level}`
                    ) : (
                      <span className="text-slate-400">—</span>
                    )}
                  </td>
                  <td className="py-2.5 pr-4">
                    {qualification.is_required ? (
                      <span className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-brand-blue">Required</span>
                    ) : (
                      <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                        Optional · weight {qualification.weight ?? 1}
                      </span>
                    )}
                  </td>
                  {canManage && (
                    <td className="py-2.5 text-right">
                      {qualification.archived_at ? (
                        <button
                          type="button"
                          onClick={() => restoreQualification.mutate(qualification.id)}
                          disabled={restoreQualification.isPending}
                          aria-label={`Restore ${qualificationLabel(qualification)}`}
                          title="Restore qualification"
                          className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-50"
                        >
                          <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                        </button>
                      ) : (
                        <button
                          type="button"
                          onClick={() => archiveQualification.mutate(qualification.id)}
                          disabled={archiveQualification.isPending}
                          aria-label={`Archive ${qualificationLabel(qualification)}`}
                          title="Archive qualification"
                          className="ml-auto flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-50"
                        >
                          <i className="fa-solid fa-box-archive" aria-hidden="true" />
                        </button>
                      )}
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {canManage && formOpen && (
        <form onSubmit={submit} className="mt-4 space-y-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
          {formError && (
            <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
              <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
              {formError}
            </div>
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Field label="Type" htmlFor={`qual-type-${position.id}`}>
              <select
                id={`qual-type-${position.id}`}
                value={form.type}
                onChange={(event) => setForm((current) => ({ ...current, type: event.target.value, competency_id: '', skill_id: '', training_id: '' }))}
                className={fieldClass}
              >
                {Object.entries(qualificationTypes).map(([key, option]) => (
                  <option key={key} value={key}>{option.label}</option>
                ))}
              </select>
            </Field>

            {refField && (
              <Field label={refField.label} htmlFor={`qual-ref-${position.id}`}>
                <select
                  id={`qual-ref-${position.id}`}
                  value={form[refField.key]}
                  onChange={update(refField.key)}
                  className={fieldClass}
                >
                  <option value="">Select {refField.label.toLowerCase()} (optional)</option>
                  {refOptions.map((item) => (
                    <option key={item.id} value={item.id}>{refOptionLabel(item)}</option>
                  ))}
                </select>
              </Field>
            )}

            <Field
              label={form.type === 'experience' ? 'Years required' : 'Minimum level'}
              htmlFor={`qual-level-${position.id}`}
              hint={form.type === 'experience' ? 'Checked against the employee record.' : 'Levels run 1–5; blank means any recorded level counts.'}
            >
              <input
                id={`qual-level-${position.id}`}
                type="number"
                min={form.type === 'experience' ? 0 : 1}
                max={form.type === 'experience' ? 50 : 5}
                value={form.min_level}
                onChange={update('min_level')}
                className={fieldClass}
              />
            </Field>

            <Field label="Weight" htmlFor={`qual-weight-${position.id}`} hint="Optional items add weighted points (1–5) to the fit score.">
              <select id={`qual-weight-${position.id}`} value={form.weight} onChange={update('weight')} className={fieldClass}>
                {[1, 2, 3, 4, 5].map((weight) => (
                  <option key={weight} value={weight}>{weight}</option>
                ))}
              </select>
            </Field>
          </div>

          <Field label="Description" htmlFor={`qual-desc-${position.id}`} hint="Shown when there is no linked record, and to whoever reviews manual checks.">
            <input
              id={`qual-desc-${position.id}`}
              maxLength={255}
              value={form.description}
              onChange={update('description')}
              placeholder={refField ? 'Optional — defaults to the linked record’s name' : 'Describe the requirement'}
              className={fieldClass}
            />
          </Field>

          <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-white p-3">
            <input
              type="checkbox"
              checked={form.is_required}
              onChange={update('is_required')}
              className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
            />
            <span>
              <span className="block text-sm font-semibold text-slate-700">Required</span>
              <span className="block text-xs text-slate-500">Required items are pass/fail gates on the fit score.</span>
            </span>
          </label>

          <div className="flex justify-end gap-2 border-t border-slate-200 pt-3">
            <button
              type="button"
              onClick={() => { setFormOpen(false); setForm(initialQualificationForm); setFormError('') }}
              className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={addQualification.isPending}
              className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-3 py-2 text-xs font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${addQualification.isPending ? 'fa-circle-notch animate-spin' : 'fa-plus'}`} aria-hidden="true" />
              {addQualification.isPending ? 'Adding...' : 'Add qualification'}
            </button>
          </div>
        </form>
      )}
    </div>
  )
}
