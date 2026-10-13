import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function asCourseList(payload) {
  return Array.isArray(payload) ? payload : (payload?.data ?? [])
}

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

export default function TrainingForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel, trainerOptions = null, competencyOptions = null }) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })

  // The course this training's sessions/exams belong to in Learning Management.
  const { data: coursesData } = useQuery({
    queryKey: ['courses', 'for-training-link'],
    queryFn: async () => (await api.get('/courses?per_page=100&archived=0')).data,
    staleTime: 60_000,
  })
  const courses = asCourseList(coursesData)

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Training title" htmlFor="training-title">
        <input
          id="training-title"
          required
          maxLength={255}
          value={form.title}
          onChange={update('title')}
          placeholder="e.g. Workplace Safety 101"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        {trainerOptions ? (
          <Field label="Trainer (account)" htmlFor="training-trainer-account">
            <select
              id="training-trainer-account"
              value={form.trainer_id}
              onChange={update('trainer_id')}
              className={fieldClass}
            >
              <option value="">No trainer account</option>
              {trainerOptions.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.name}
                </option>
              ))}
            </select>
          </Field>
        ) : (
          <Field label="Trainer" htmlFor="training-trainer">
            <input
              id="training-trainer"
              value={form.trainer}
              onChange={update('trainer')}
              placeholder="Trainer name"
              className={fieldClass}
            />
          </Field>
        )}

        <Field label="Linked course" htmlFor="training-course">
          <select
            id="training-course"
            value={form.course_id ?? ''}
            onChange={update('course_id')}
            className={fieldClass}
          >
            <option value="">None</option>
            {courses.map((course) => (
              <option key={course.id} value={course.id}>{course.title}</option>
            ))}
          </select>
        </Field>

        {competencyOptions && (
          <Field label="Develops competency" htmlFor="training-competency">
            <select
              id="training-competency"
              value={form.competency_id ?? ''}
              onChange={update('competency_id')}
              className={fieldClass}
            >
              <option value="">None — keyword matching only</option>
              {competencyOptions.map((option) => (
                <option key={option.id} value={option.id}>{option.name}</option>
              ))}
            </select>
          </Field>
        )}

        <Field label="Location" htmlFor="training-location">
          <input
            id="training-location"
            value={form.location}
            onChange={update('location')}
            placeholder="Location or online link"
            className={fieldClass}
          />
        </Field>
      </div>

      {trainerOptions && (
        <Field label="Trainer (external / no account)" htmlFor="training-trainer">
          <input
            id="training-trainer"
            value={form.trainer}
            onChange={update('trainer')}
            placeholder="Name of a trainer without an account"
            className={fieldClass}
          />
        </Field>
      )}

      <Field label="Description" htmlFor="training-description">
        <textarea
          id="training-description"
          rows="3"
          value={form.description}
          onChange={update('description')}
          placeholder="What the training covers"
          className={fieldClass}
        />
      </Field>

      <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
        <input
          type="checkbox"
          checked={form.is_mandatory}
          onChange={update('is_mandatory')}
          className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
        />
        <div>
          <p className="text-sm font-semibold text-slate-700">Mandatory training</p>
          <p className="text-xs text-slate-500">Require attendance for this training.</p>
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
          {isPending ? 'Saving...' : editingId ? 'Update training' : 'Create training'}
        </button>
      </div>
    </form>
  )
}
