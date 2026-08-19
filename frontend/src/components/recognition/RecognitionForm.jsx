import { recognitionStatuses } from '../../lib/recognition'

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

export default function RecognitionForm({
  form,
  setForm,
  formError,
  editingId,
  isPending,
  employees,
  categories,
  badges,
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
        <Field label="From (recognizer)" htmlFor="recognition-from">
          <select
            id="recognition-from"
            required
            value={form.from_employee_id}
            onChange={update('from_employee_id')}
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

        <Field label="To (recognized)" htmlFor="recognition-to">
          <select
            id="recognition-to"
            required
            value={form.to_employee_id}
            onChange={update('to_employee_id')}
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

        <Field label="Category" htmlFor="recognition-category">
          <select id="recognition-category" value={form.recognition_category_id} onChange={update('recognition_category_id')} className={fieldClass}>
            <option value="">Category (optional)</option>
            {categories?.map((cat) => (
              <option key={cat.id} value={cat.id}>
                {cat.name} {cat.points ? `(+${cat.points})` : ''}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Badge" htmlFor="recognition-badge">
          <select id="recognition-badge" value={form.badge_id} onChange={update('badge_id')} className={fieldClass}>
            <option value="">Badge (optional)</option>
            {badges?.map((b) => (
              <option key={b.id} value={b.id}>
                {b.name} {b.points ? `(+${b.points})` : ''}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Status" htmlFor="recognition-status">
          <select id="recognition-status" value={form.status} onChange={update('status')} className={fieldClass}>
            {Object.entries(recognitionStatuses).map(([key, option]) => (
              <option key={key} value={key}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Recognized at" htmlFor="recognition-at">
          <input
            id="recognition-at"
            type="datetime-local"
            value={form.recognized_at}
            onChange={update('recognized_at')}
            className={fieldClass}
          />
        </Field>
      </div>

      <Field label="Title" htmlFor="recognition-title">
        <input
          id="recognition-title"
          required
          value={form.title}
          onChange={update('title')}
          placeholder="What are you recognizing?"
          className={fieldClass}
        />
      </Field>

      <Field label="Description" htmlFor="recognition-description">
        <textarea
          id="recognition-description"
          rows="3"
          value={form.description}
          onChange={update('description')}
          placeholder="Why this recognition is deserved"
          className={fieldClass}
        />
      </Field>

      <Field label="Points" htmlFor="recognition-points">
        <input
          id="recognition-points"
          type="number"
          min="0"
          value={form.points}
          onChange={update('points')}
          placeholder="Optional override points"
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
          disabled={isPending || !form.title || !form.from_employee_id || !form.to_employee_id}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update recognition' : 'Create recognition'}
        </button>
      </div>
    </form>
  )
}
