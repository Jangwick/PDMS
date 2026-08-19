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

export default function LessonForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Lesson title" htmlFor="lesson-title">
        <input
          id="lesson-title"
          required
          value={form.title}
          onChange={update('title')}
          placeholder="e.g. Variables and Data Types"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Duration (minutes)" htmlFor="lesson-duration">
          <input
            id="lesson-duration"
            type="number"
            min="0"
            value={form.duration_minutes}
            onChange={update('duration_minutes')}
            className={fieldClass}
          />
        </Field>

        <Field label="Order index" htmlFor="lesson-order">
          <input
            id="lesson-order"
            type="number"
            min="0"
            value={form.order_index}
            onChange={update('order_index')}
            className={fieldClass}
          />
        </Field>
      </div>

      <Field label="Video URL" htmlFor="lesson-video">
        <input
          id="lesson-video"
          type="url"
          value={form.video_url}
          onChange={update('video_url')}
          placeholder="https://..."
          className={fieldClass}
        />
      </Field>

      <Field label="Content" htmlFor="lesson-content">
        <textarea
          id="lesson-content"
          rows="3"
          value={form.content}
          onChange={update('content')}
          placeholder="Lesson content, notes, or transcript"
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
          disabled={isPending || !form.title}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update lesson' : 'Create lesson'}
        </button>
      </div>
    </form>
  )
}
