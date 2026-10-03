import { useState } from 'react'
import { earliestDate, laterDate, todayDate } from '../../lib/dates'
import { sessionStatuses } from '../../lib/trainings'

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

export default function SessionForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })
  // The values the form opened with: a record whose date has already passed may keep it.
  const [opened] = useState(form)
  // Past days are blocked; earlier today is not, so a session that already began today can be entered.
  const startOfToday = `${todayDate()}T00:00`

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Start" htmlFor="session-start">
          <input
            id="session-start"
            type="datetime-local"
            required
            min={earliestDate(opened.start_time, startOfToday)}
            value={form.start_time}
            onChange={update('start_time')}
            className={fieldClass}
          />
        </Field>

        <Field label="End" htmlFor="session-end">
          <input
            id="session-end"
            type="datetime-local"
            required
            min={laterDate(form.start_time, earliestDate(opened.end_time, startOfToday))}
            value={form.end_time}
            onChange={update('end_time')}
            className={fieldClass}
          />
        </Field>

        <Field label="Capacity" htmlFor="session-capacity">
          <input
            id="session-capacity"
            type="number"
            min="0"
            value={form.capacity}
            onChange={update('capacity')}
            placeholder="Unlimited if blank"
            className={fieldClass}
          />
        </Field>

        <Field label="Status" htmlFor="session-status">
          <select id="session-status" value={form.status} onChange={update('status')} className={fieldClass}>
            {Object.entries(sessionStatuses).map(([key, option]) => (
              <option key={key} value={key}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>
      </div>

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
          disabled={isPending || !form.start_time || !form.end_time}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update session' : 'Create session'}
        </button>
      </div>
    </form>
  )
}
