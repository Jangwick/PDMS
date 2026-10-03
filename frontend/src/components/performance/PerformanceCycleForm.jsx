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

const cycleStatusOptions = [
  { value: 'planning', label: 'Planning' },
  { value: 'active', label: 'Active' },
  { value: 'closed', label: 'Closed' },
]

export default function PerformanceCycleForm({
  form,
  setForm,
  formError,
  editingId,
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

      <Field label="Cycle name" htmlFor="cycle-name" hint="E.g. Q3 2026 Performance Review">
        <input
          id="cycle-name"
          required
          maxLength={255}
          value={form.name}
          onChange={update('name')}
          placeholder="Cycle name"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Start date" htmlFor="cycle-start-date">
          <input id="cycle-start-date" required type="date" value={form.start_date} onChange={update('start_date')} className={fieldClass} />
        </Field>
        <Field label="End date" htmlFor="cycle-end-date">
          <input id="cycle-end-date" required type="date" min={form.start_date || undefined} value={form.end_date} onChange={update('end_date')} className={fieldClass} />
        </Field>
      </div>

      <Field label="Status" htmlFor="cycle-status">
        <select id="cycle-status" value={form.status} onChange={update('status')} className={fieldClass}>
          {cycleStatusOptions.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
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
          disabled={isPending}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update cycle' : 'Create cycle'}
        </button>
      </div>
    </form>
  )
}
