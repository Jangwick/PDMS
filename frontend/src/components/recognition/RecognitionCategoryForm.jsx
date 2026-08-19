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

export default function RecognitionCategoryForm({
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

      <Field label="Category name" htmlFor="category-name">
        <input
          id="category-name"
          required
          value={form.name}
          onChange={update('name')}
          placeholder="e.g. Teamwork"
          className={fieldClass}
        />
      </Field>

      <Field label="Description" htmlFor="category-description">
        <textarea
          id="category-description"
          rows="2"
          value={form.description}
          onChange={update('description')}
          placeholder="What recognitions in this category mean"
          className={fieldClass}
        />
      </Field>

      <Field label="Default points" htmlFor="category-points">
        <input
          id="category-points"
          type="number"
          min="0"
          value={form.points}
          onChange={update('points')}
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
          {isPending ? 'Saving...' : editingId ? 'Update category' : 'Create category'}
        </button>
      </div>
    </form>
  )
}
