import { useState } from 'react'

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

const assessmentTypeOptions = [
  { value: 'self', label: 'Self' },
  { value: 'manager', label: 'Manager' },
  { value: 'peer', label: 'Peer' },
]

export default function PerformanceAssessorForm({ employees, onSubmit, isPending }) {
  const [form, setForm] = useState({
    assessor_id: '',
    assessment_type: 'peer',
    score: '',
    comments: '',
    completed_at: '',
  })

  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const handleSubmit = (event) => {
    event.preventDefault()
    onSubmit({
      assessor_id: Number(form.assessor_id),
      assessment_type: form.assessment_type,
      score: form.score === '' ? null : Number(form.score),
      comments: form.comments,
      completed_at: form.completed_at || null,
    })
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-4 border-t border-slate-200 pt-4">
      <p className="text-sm font-semibold text-slate-900">Add assessor</p>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Assessor" htmlFor="assessor-user">
          <select id="assessor-user" required value={form.assessor_id} onChange={update('assessor_id')} className={fieldClass}>
            <option value="">Select assessor</option>
            {employees?.map((employee) => (
              <option key={employee.user?.id || employee.id} value={employee.user?.id}>
                {employee.user?.name} ({employee.employee_code})
              </option>
            ))}
          </select>
        </Field>

        <Field label="Assessment type" htmlFor="assessor-type">
          <select id="assessor-type" value={form.assessment_type} onChange={update('assessment_type')} className={fieldClass}>
            {assessmentTypeOptions.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Score" htmlFor="assessor-score" hint="Optional (0-100)">
          <input
            id="assessor-score"
            type="number"
            min="0"
            max="100"
            step="0.01"
            value={form.score}
            onChange={update('score')}
            placeholder="0.00"
            className={fieldClass}
          />
        </Field>

        <Field label="Completed at" htmlFor="assessor-completed">
          <input id="assessor-completed" type="date" value={form.completed_at} onChange={update('completed_at')} className={fieldClass} />
        </Field>
      </div>

      <Field label="Comments" htmlFor="assessor-comments">
        <textarea
          id="assessor-comments"
          rows="3"
          value={form.comments}
          onChange={update('comments')}
          placeholder="Assessment comments and observations."
          className={fieldClass}
        />
      </Field>

      <div className="flex justify-end">
        <button
          type="submit"
          disabled={isPending || !form.assessor_id}
          className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-user-plus'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : 'Add assessor'}
        </button>
      </div>
    </form>
  )
}
