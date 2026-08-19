import { useMemo, useState } from 'react'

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

const feedbackTypeOptions = [
  { value: 'positive', label: 'Positive' },
  { value: 'constructive', label: 'Constructive' },
  { value: 'general', label: 'General' },
]

export default function PerformanceFeedbackForm({ review, onSubmit, isPending }) {
  const participants = useMemo(() => {
    const map = new Map()
    if (review?.employee?.user) map.set(review.employee.user.id, review.employee.user)
    if (review?.manager) map.set(review.manager.id, review.manager)
    ;(review?.assessors || []).forEach((assessor) => {
      if (assessor.assessor) map.set(assessor.assessor.id, assessor.assessor)
    })
    return Array.from(map.values())
  }, [review])

  const [form, setForm] = useState({
    to_user_id: participants[0]?.id?.toString() || '',
    feedback_type: 'positive',
    content: '',
    is_anonymous: false,
  })

  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })

  const handleSubmit = (event) => {
    event.preventDefault()
    onSubmit({
      to_user_id: Number(form.to_user_id),
      feedback_type: form.feedback_type,
      content: form.content,
      is_anonymous: form.is_anonymous,
    })
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-4 border-t border-slate-200 pt-4">
      <p className="text-sm font-semibold text-slate-900">Add feedback</p>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="For" htmlFor="feedback-to">
          <select id="feedback-to" required value={form.to_user_id} onChange={update('to_user_id')} className={fieldClass}>
            <option value="">Select recipient</option>
            {participants.map((participant) => (
              <option key={participant.id} value={participant.id}>
                {participant.name}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Feedback type" htmlFor="feedback-type">
          <select id="feedback-type" value={form.feedback_type} onChange={update('feedback_type')} className={fieldClass}>
            {feedbackTypeOptions.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        </Field>
      </div>

      <Field label="Feedback" htmlFor="feedback-content">
        <textarea
          id="feedback-content"
          required
          rows="3"
          value={form.content}
          onChange={update('content')}
          placeholder="Share specific, constructive feedback."
          className={fieldClass}
        />
      </Field>

      <label className="flex items-center gap-2 text-sm text-slate-700">
        <input type="checkbox" checked={form.is_anonymous} onChange={update('is_anonymous')} className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-blue-100" />
        Submit anonymously
      </label>

      <div className="flex justify-end">
        <button
          type="submit"
          disabled={isPending || !form.to_user_id || !form.content}
          className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-paper-plane'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : 'Submit feedback'}
        </button>
      </div>
    </form>
  )
}
