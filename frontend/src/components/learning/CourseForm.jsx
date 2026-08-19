import { courseCategories } from '../../lib/learning'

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

export default function CourseForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel }) {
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

      <Field label="Course title" htmlFor="course-title">
        <input
          id="course-title"
          required
          maxLength={255}
          value={form.title}
          onChange={update('title')}
          placeholder="e.g. Advanced React Patterns"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Category" htmlFor="course-category">
          <select id="course-category" value={form.category} onChange={update('category')} className={fieldClass}>
            <option value="">Select category</option>
            {courseCategories.map((cat) => (
              <option key={cat} value={cat}>
                {cat}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Duration (minutes)" htmlFor="course-duration">
          <input
            id="course-duration"
            type="number"
            min="0"
            value={form.duration_minutes}
            onChange={update('duration_minutes')}
            placeholder="Total course duration"
            className={fieldClass}
          />
        </Field>
      </div>

      <Field label="Description" htmlFor="course-description">
        <textarea
          id="course-description"
          rows="3"
          value={form.description}
          onChange={update('description')}
          placeholder="What learners will gain"
          className={fieldClass}
        />
      </Field>

      <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
        <input
          type="checkbox"
          checked={form.is_published}
          onChange={update('is_published')}
          className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
        />
        <div>
          <p className="text-sm font-semibold text-slate-700">Published</p>
          <p className="text-xs text-slate-500">Make this course visible to employees.</p>
        </div>
      </label>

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
          disabled={isPending || !form.title}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update course' : 'Create course'}
        </button>
      </div>
    </form>
  )
}
