import { useState } from 'react'
import { earliestDate, laterDate } from '../../lib/dates'
import { courseCategories, courseSessionDays, formatDuration, minutesBetween } from '../../lib/learning'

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

export default function CourseForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel, trainerOptions = null, competencyOptions = null }) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })
  const dailyMinutes = minutesBetween(form.session_start_time, form.session_end_time)
  const sessionDays = courseSessionDays(form).length
  // The values the form opened with: a record whose date has already passed may keep it.
  const [opened] = useState(form)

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

      {competencyOptions && (
        <Field label="Develops competency" htmlFor="course-competency">
          <select id="course-competency" value={form.competency_id ?? ''} onChange={update('competency_id')} className={fieldClass}>
            <option value="">None — keyword matching only</option>
            {competencyOptions.map((option) => (
              <option key={option.id} value={option.id}>
                {option.name}
              </option>
            ))}
          </select>
          <p className="mt-1 text-xs text-slate-400">Weak review scores on this competency will recommend this course.</p>
        </Field>
      )}

      {trainerOptions && (
        <Field label="Trainer (account)" htmlFor="course-trainer">
          <select id="course-trainer" value={form.trainer_id} onChange={update('trainer_id')} className={fieldClass}>
            <option value="">No trainer account</option>
            {trainerOptions.map((option) => (
              <option key={option.id} value={option.id}>
                {option.name}
              </option>
            ))}
          </select>
        </Field>
      )}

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

      <fieldset className="rounded-lg border border-slate-200 p-4">
        <legend className="px-1 text-xs font-semibold text-slate-700">Schedule</legend>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label="Start date" htmlFor="course-start">
            <input id="course-start" type="date" min={earliestDate(opened.start_date)} value={form.start_date} onChange={update('start_date')} className={fieldClass} />
          </Field>
          <Field label="End date" htmlFor="course-end">
            <input id="course-end" type="date" min={laterDate(form.start_date, earliestDate(opened.end_date))} required={!!form.start_date} value={form.end_date} onChange={update('end_date')} className={fieldClass} />
          </Field>
          <Field label="Daily session from" htmlFor="course-session-start">
            <input id="course-session-start" type="time" value={form.session_start_time} onChange={update('session_start_time')} className={fieldClass} />
          </Field>
          <Field label="Daily session to" htmlFor="course-session-end">
            <input id="course-session-end" type="time" min={form.session_start_time || undefined} required={!!form.session_start_time} value={form.session_end_time} onChange={update('session_end_time')} className={fieldClass} />
          </Field>
        </div>
        {/* The duration is not typed in: it follows from the daily session times. */}
        <p className="mt-3 text-sm text-slate-700" aria-live="polite">
          <i className="fa-solid fa-clock mr-2 text-slate-400" aria-hidden="true" />
          <span className="font-semibold">Duration: </span>
          {dailyMinutes
            ? `${formatDuration(dailyMinutes)} a day${sessionDays > 1 ? `, ${formatDuration(dailyMinutes * sessionDays)} over ${sessionDays} days` : ''}`
            : 'set the daily session times and it is worked out for you'}
        </p>
        <p className="mt-2 text-xs text-slate-500">
          A session is scheduled automatically for every day from the start date to the end date, at this time. Certificates can be granted once the last session is over.
        </p>
      </fieldset>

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
