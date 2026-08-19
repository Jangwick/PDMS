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

const reviewStatusOptions = [
  { value: 'pending', label: 'Pending' },
  { value: 'self_review', label: 'Self review' },
  { value: 'manager_review', label: 'Manager review' },
  { value: 'completed', label: 'Completed' },
]

export default function PerformanceReviewForm({
  form,
  setForm,
  formError,
  editingId,
  cycles,
  employees,
  employeesLoading,
  user,
  isPending,
  onSubmit,
  onCancel,
}) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Performance cycle" htmlFor="review-cycle">
          <select
            id="review-cycle"
            required
            value={form.performance_cycle_id}
            onChange={update('performance_cycle_id')}
            className={fieldClass}
          >
            <option value="">Select cycle</option>
            {cycles?.map((cycle) => (
              <option key={cycle.id} value={cycle.id}>
                {cycle.name}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Employee" htmlFor="review-employee">
          <select
            id="review-employee"
            required
            value={form.employee_id}
            onChange={update('employee_id')}
            disabled={employeesLoading}
            className={fieldClass}
          >
            <option value="">Select employee</option>
            {employees?.map((employee) => (
              <option key={employee.id} value={employee.id}>
                {employee.user?.name} ({employee.employee_code})
              </option>
            ))}
          </select>
        </Field>

        <Field label="Status" htmlFor="review-status">
          <select id="review-status" value={form.status} onChange={update('status')} className={fieldClass}>
            {reviewStatusOptions.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Overall score" htmlFor="review-score" hint="Required when status is Completed (0-100)">
          <input
            id="review-score"
            type="number"
            min="0"
            max="100"
            step="0.01"
            value={form.overall_score}
            onChange={update('overall_score')}
            placeholder="0.00"
            className={fieldClass}
          />
        </Field>
      </div>

      <Field label="Manager" htmlFor="review-manager">
        <input
          id="review-manager"
          type="text"
          readOnly
          value={`Manager: ${user?.name || 'Current user'}`}
          className="w-full rounded-lg border border-slate-300 bg-slate-100 px-3 py-2.5 text-sm text-slate-600 outline-none"
        />
      </Field>

      <Field label="Summary" htmlFor="review-summary" hint="Key outcomes, strengths, and growth areas">
        <textarea
          id="review-summary"
          rows="4"
          value={form.summary}
          onChange={update('summary')}
          placeholder="Summary / notes"
          className={fieldClass}
        />
      </Field>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.performance_cycle_id || !form.employee_id}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update review' : 'Create review'}
        </button>
      </div>
    </form>
  )
}
