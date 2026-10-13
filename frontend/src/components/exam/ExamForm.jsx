import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { asList } from '../../lib/exams'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, help, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {help && <p className="mt-1 text-xs text-slate-500">{help}</p>}
    </div>
  )
}

// The exam's own settings — the questions live in the builder's question editor.
// Form-state helpers (initialExamForm, examFormFrom, examPayload) live in lib/exams.js.
export default function ExamForm({ form, setForm, formError, editing, isPending, onSubmit, onCancel, examinableType }) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })

  // Trainings only: optional "finish this course first" gate for the exam.
  const { data: coursesData } = useQuery({
    queryKey: ['courses', 'for-exam-prerequisite'],
    queryFn: async () => (await api.get('/courses?per_page=100&archived=0')).data,
    enabled: examinableType === 'training',
    staleTime: 60_000,
  })
  const courses = asList(coursesData)

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Exam title" htmlFor="exam-title">
        <input id="exam-title" required maxLength={255} value={form.title} onChange={update('title')} placeholder="e.g. Safety knowledge check" className={fieldClass} />
      </Field>

      <Field label="Instructions" htmlFor="exam-instructions" help="Shown to the trainee before they start.">
        <textarea id="exam-instructions" rows="3" value={form.instructions} onChange={update('instructions')} placeholder="How many attempts, what is allowed, what happens next" className={fieldClass} />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Field label="Passing score (%)" htmlFor="exam-passing">
          <input id="exam-passing" type="number" required min="1" max="100" value={form.passing_percent} onChange={update('passing_percent')} className={fieldClass} />
        </Field>
        <Field label="Time limit (min)" htmlFor="exam-time" help="Blank means untimed.">
          <input id="exam-time" type="number" min="1" value={form.time_limit_minutes} onChange={update('time_limit_minutes')} className={fieldClass} />
        </Field>
        <Field label="Max attempts" htmlFor="exam-attempts" help="Blank means unlimited.">
          <input id="exam-attempts" type="number" min="1" value={form.max_attempts} onChange={update('max_attempts')} className={fieldClass} />
        </Field>
      </div>

      <fieldset className="rounded-lg border border-slate-200 p-4">
        <legend className="px-1 text-xs font-semibold text-slate-700">Availability window</legend>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label="Opens" htmlFor="exam-from">
            <input id="exam-from" type="datetime-local" value={form.available_from} onChange={update('available_from')} className={fieldClass} />
          </Field>
          <Field label="Closes" htmlFor="exam-until">
            <input id="exam-until" type="datetime-local" min={form.available_from || undefined} value={form.available_until} onChange={update('available_until')} className={fieldClass} />
          </Field>
        </div>
        <p className="mt-2 text-xs text-slate-500">Blank on a side means no limit on that side — the exam is open the moment it is published until it closes.</p>
      </fieldset>

      {examinableType === 'training' && (
        <Field label="Prerequisite course" htmlFor="exam-prereq" help="Employees must finish this course before they can start the exam.">
          <select id="exam-prereq" value={form.prerequisite_course_id ?? ''} onChange={update('prerequisite_course_id')} className={fieldClass}>
            <option value="">None — attendance is enough</option>
            {courses.map((course) => <option key={course.id} value={course.id}>{course.title}</option>)}
          </select>
        </Field>
      )}

      <div className="space-y-2">
        <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
          <input type="checkbox" checked={form.shuffle_questions} onChange={update('shuffle_questions')} className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue" />
          <span>
            <span className="block text-sm font-semibold text-slate-700">Shuffle questions</span>
            <span className="block text-xs text-slate-500">Each attempt sees the questions in its own order.</span>
          </span>
        </label>
        <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
          <input type="checkbox" checked={form.is_published} onChange={update('is_published')} className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue" />
          <span>
            <span className="block text-sm font-semibold text-slate-700">Published</span>
            <span className="block text-xs text-slate-500">Eligible employees can take it. A published exam needs at least one question.</span>
          </span>
        </label>
      </div>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.title || !form.passing_percent}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editing ? 'Update exam' : 'Create exam'}
        </button>
      </div>
    </form>
  )
}
