import { readinessLevels, successorStatuses } from '../../lib/succession'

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

export default function SuccessorForm({ form, setForm, formError, isPending, employees, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Employee" htmlFor="successor-employee">
        <select
          id="successor-employee"
          required
          value={form.employee_id}
          onChange={update('employee_id')}
          className={fieldClass}
        >
          <option value="">Select employee</option>
          {employees?.map((emp) => (
            <option key={emp.id} value={emp.id}>
              {emp.user?.name} ({emp.employee_code})
            </option>
          ))}
        </select>
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Readiness level" htmlFor="successor-readiness">
          <select
            id="successor-readiness"
            required
            value={form.readiness_level}
            onChange={update('readiness_level')}
            className={fieldClass}
          >
            <option value="">Select readiness</option>
            {Object.entries(readinessLevels).map(([key, option]) => (
              <option key={key} value={key}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Status" htmlFor="successor-status">
          <select id="successor-status" value={form.status} onChange={update('status')} className={fieldClass}>
            {Object.entries(successorStatuses).map(([key, option]) => (
              <option key={key} value={key}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>
      </div>

      <Field label="Notes" htmlFor="successor-notes">
        <textarea
          id="successor-notes"
          rows="2"
          value={form.notes}
          onChange={update('notes')}
          placeholder="Notes about this candidate"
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
          disabled={isPending || !form.employee_id || !form.readiness_level}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-user-plus'}`} aria-hidden="true" />
          {isPending ? 'Adding...' : 'Add candidate'}
        </button>
      </div>
    </form>
  )
}
