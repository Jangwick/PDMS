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

export default function CompetencyForm({
  form,
  setForm,
  formError,
  editingId,
  categories,
  isPending,
  onSubmit,
  onCancel,
}) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Competency name" htmlFor="competency-name" hint="E.g. Project management">
        <input
          id="competency-name"
          required
          maxLength={255}
          value={form.name}
          onChange={update('name')}
          placeholder="Competency name"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Category" htmlFor="competency-category">
          <select
            id="competency-category"
            required
            value={form.competency_category_id}
            onChange={update('competency_category_id')}
            className={fieldClass}
          >
            <option value="">Select category</option>
            {categories?.map((cat) => (
              <option key={cat.id} value={cat.id}>
                {cat.name}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Status" htmlFor="competency-active">
          <select
            id="competency-active"
            value={form.is_active ? 'true' : 'false'}
            onChange={(event) => setForm({ ...form, is_active: event.target.value === 'true' })}
            className={fieldClass}
          >
            <option value="true">Active</option>
            <option value="false">Inactive</option>
          </select>
        </Field>
      </div>

      <Field label="Description" htmlFor="competency-description">
        <textarea
          id="competency-description"
          rows="3"
          value={form.description}
          onChange={update('description')}
          placeholder="What this competency measures"
          className={fieldClass}
        />
      </Field>

      <Field
        label="Proficiency levels"
        htmlFor="competency-levels"
        hint="Labels for each level, comma-separated. Leave blank to use the default 5-level scale."
      >
        <input
          id="competency-levels"
          type="text"
          value={Array.isArray(form.proficiency_levels) ? form.proficiency_levels.join(', ') : form.proficiency_levels}
          onChange={(event) =>
            setForm({
              ...form,
              proficiency_levels: event.target.value
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean),
            })
          }
          placeholder="Beginner, Intermediate, Advanced"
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
          disabled={isPending || !form.competency_category_id}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update competency' : 'Create competency'}
        </button>
      </div>
    </form>
  )
}
