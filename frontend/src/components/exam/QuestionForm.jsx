import { initialQuestionForm, questionOptionKey, questionTypes } from '../../lib/exams'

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

// The editor for one question: its type picker decides which answer shape shows.
// Form-state helpers (initialQuestionForm, questionFormFrom, questionPayload,
// questionFormError) live in lib/exams.js.
export default function QuestionForm({ form, setForm, formError, editing, isPending, onSubmit, onCancel }) {
  const update = (field, value) => setForm({ ...form, [field]: value })
  const withOptions = form.type === 'multiple_choice' || form.type === 'multiple_select'

  const setOption = (index, text) => update('options', form.options.map((current, i) => (i === index ? text : current)))
  const addOption = () => update('options', [...form.options, ''])
  const removeOption = (index) => {
    setForm((current) => ({
      ...current,
      options: current.options.filter((_, i) => i !== index),
      correctIndex: current.correctIndex === index ? 0 : current.correctIndex > index ? current.correctIndex - 1 : current.correctIndex,
      correctIndexes: current.correctIndexes.filter((i) => i !== index).map((i) => (i > index ? i - 1 : i)),
    }))
  }

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-[2fr_1fr]">
        <Field label="Question type" htmlFor="question-type">
          <select
            id="question-type"
            value={form.type}
            onChange={(event) => setForm({ ...initialQuestionForm, type: event.target.value, prompt: form.prompt, points: form.points, explanation: form.explanation })}
            disabled={!!editing}
            className={`${fieldClass} disabled:bg-slate-50`}
          >
            {Object.entries(questionTypes).map(([key, option]) => (
              <option key={key} value={key}>{option.label}</option>
            ))}
          </select>
          {editing && <p className="mt-1 text-xs text-slate-500">The type of a saved question cannot change.</p>}
        </Field>
        <Field label="Points" htmlFor="question-points">
          <input id="question-points" type="number" min="0" step="0.5" value={form.points} onChange={(event) => update('points', event.target.value)} className={fieldClass} />
        </Field>
      </div>

      <p className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">
        <i className={`fa-solid ${questionTypes[form.type]?.icon} mr-1.5`} aria-hidden="true" />
        {questionTypes[form.type]?.hint}
      </p>

      <Field label="Question" htmlFor="question-prompt">
        <textarea id="question-prompt" required rows="3" value={form.prompt} onChange={(event) => update('prompt', event.target.value)} placeholder="What you are asking" className={fieldClass} />
      </Field>

      {withOptions && (
        <fieldset className="rounded-lg border border-slate-200 p-4">
          <legend className="px-1 text-xs font-semibold text-slate-700">Options</legend>
          <p className="mb-3 text-xs text-slate-500">
            {form.type === 'multiple_choice' ? 'Mark the single correct option.' : 'Check every correct option — the answer scores only when all and only the right ones are picked.'}
          </p>
          <div className="space-y-2">
            {form.options.map((text, index) => (
              <div key={index} className="flex items-center gap-2">
                <input
                  type={form.type === 'multiple_select' ? 'checkbox' : 'radio'}
                  name="question-correct"
                  checked={form.type === 'multiple_select' ? form.correctIndexes.includes(index) : form.correctIndex === index}
                  onChange={() => {
                    if (form.type === 'multiple_select') {
                      update('correctIndexes', form.correctIndexes.includes(index)
                        ? form.correctIndexes.filter((i) => i !== index)
                        : [...form.correctIndexes, index])
                    } else {
                      update('correctIndex', index)
                    }
                  }}
                  aria-label={`Option ${questionOptionKey(index)} is correct`}
                  className={`h-4 w-4 shrink-0 border-slate-300 text-brand-blue focus:ring-brand-blue ${form.type === 'multiple_select' ? 'rounded' : ''}`}
                />
                <span className="w-5 shrink-0 text-sm font-semibold text-slate-500">{questionOptionKey(index)}.</span>
                <input
                  type="text"
                  value={text}
                  onChange={(event) => setOption(index, event.target.value)}
                  placeholder={`Option ${questionOptionKey(index)}`}
                  aria-label={`Option ${questionOptionKey(index)} text`}
                  className={`${fieldClass} mt-0 min-w-0 flex-1`}
                />
                <button
                  type="button"
                  onClick={() => removeOption(index)}
                  disabled={form.options.length <= 2}
                  aria-label={`Remove option ${questionOptionKey(index)}`}
                  className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-40"
                >
                  <i className="fa-solid fa-xmark" aria-hidden="true" />
                </button>
              </div>
            ))}
          </div>
          <button type="button" onClick={addOption} disabled={form.options.length >= 8} className="mt-3 inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
            <i className="fa-solid fa-plus" aria-hidden="true" />Add option
          </button>
        </fieldset>
      )}

      {form.type === 'true_false' && (
        <Field label="Correct answer" htmlFor="question-tf">
          <select id="question-tf" value={form.tfCorrect} onChange={(event) => update('tfCorrect', event.target.value)} className={fieldClass}>
            <option value="true">True</option>
            <option value="false">False</option>
          </select>
        </Field>
      )}

      {form.type === 'short_answer' && (
        <Field label="Accepted answers" htmlFor="question-accepted" help="One accepted answer per line. They are compared trimmed and case-insensitively; anything else waits for the grader.">
          <textarea id="question-accepted" rows="3" value={form.accepted} onChange={(event) => update('accepted', event.target.value)} placeholder={'Paris\nThe city of Paris'} className={fieldClass} />
        </Field>
      )}

      <Field label="Explanation" htmlFor="question-explanation" help="Shown to the trainee with their result, once the attempt is graded.">
        <textarea id="question-explanation" rows="2" value={form.explanation} onChange={(event) => update('explanation', event.target.value)} placeholder="Why the correct answer is right" className={fieldClass} />
      </Field>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editing ? 'Update question' : 'Add question'}
        </button>
      </div>
    </form>
  )
}
