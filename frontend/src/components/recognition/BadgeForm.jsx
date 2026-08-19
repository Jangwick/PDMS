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

export default function BadgeForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel }) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: field === 'points' ? event.target.value : event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Badge name" htmlFor="badge-name">
        <input
          id="badge-name"
          required
          value={form.name}
          onChange={update('name')}
          placeholder="e.g. Star Performer"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Icon class" htmlFor="badge-icon">
          <input
            id="badge-icon"
            value={form.icon}
            onChange={update('icon')}
            placeholder="e.g. fa-star"
            className={fieldClass}
          />
        </Field>

        <Field label="Points" htmlFor="badge-points">
          <input
            id="badge-points"
            type="number"
            min="0"
            value={form.points}
            onChange={update('points')}
            className={fieldClass}
          />
        </Field>
      </div>

      <Field label="Description" htmlFor="badge-description">
        <textarea
          id="badge-description"
          rows="2"
          value={form.description}
          onChange={update('description')}
          placeholder="What this badge represents"
          className={fieldClass}
        />
      </Field>

      <Field label="Criteria" htmlFor="badge-criteria">
        <textarea
          id="badge-criteria"
          rows="2"
          value={form.criteria}
          onChange={update('criteria')}
          placeholder="How this badge is earned"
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
          disabled={isPending || !form.name}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update badge' : 'Create badge'}
        </button>
      </div>
    </form>
  )
}
