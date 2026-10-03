import { useState } from 'react'
import { earliestDate } from '../../lib/dates'
import { positionStatuses, urgencyLevels } from '../../lib/succession'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
    </div>
  )
}

export default function SuccessionPositionForm({
  form,
  setForm,
  formError,
  editingId,
  isPending,
  jobPositions,
  onSubmit,
  onCancel,
}) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })
  // The values the form opened with: a record whose date has already passed may keep it.
  const [opened] = useState(form)

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Job position" htmlFor="position-job">
        <select
          id="position-job"
          required
          value={form.job_position_id}
          onChange={update('job_position_id')}
          className={fieldClass}
        >
          <option value="">Select position</option>
          {jobPositions?.map((pos) => (
            <option key={pos.id} value={pos.id}>
              {pos.title}
            </option>
          ))}
        </select>
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Urgency" htmlFor="position-urgency">
          <select id="position-urgency" value={form.urgency} onChange={update('urgency')} className={fieldClass}>
            <option value="">Select urgency</option>
            {Object.entries(urgencyLevels).map(([key, option]) => (
              <option key={key} value={key}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Status" htmlFor="position-status">
          <select id="position-status" value={form.status} onChange={update('status')} className={fieldClass}>
            {Object.entries(positionStatuses).map(([key, option]) => (
              <option key={key} value={key}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Target date" htmlFor="position-target">
          <input
            id="position-target"
            type="date"
            min={earliestDate(opened.target_date)}
            value={form.target_date}
            onChange={update('target_date')}
            className={fieldClass}
          />
        </Field>

        <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:self-end">
          <input
            type="checkbox"
            checked={form.is_critical}
            onChange={update('is_critical')}
            className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
          />
          <div>
            <p className="text-sm font-semibold text-slate-700">Critical position</p>
            <p className="text-xs text-slate-500">Flag as high business impact.</p>
          </div>
        </label>
      </div>

      <Field label="Notes" htmlFor="position-notes">
        <textarea
          id="position-notes"
          rows="3"
          value={form.notes}
          onChange={update('notes')}
          placeholder="Context about the succession plan"
          className={fieldClass}
        />
      </Field>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.job_position_id}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update position' : 'Create position'}
        </button>
      </div>
    </form>
  )
}
