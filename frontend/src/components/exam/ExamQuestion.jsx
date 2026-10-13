import { questionTypeLabel } from '../../lib/exams'

// One exam question as the trainee sees it — answer controls per type — plus an
// optional graded-feedback block (earned points, the correct answer, explanation).
// `value` is the saved/current answer; `onChange` lifts edits to the parent.
export default function ExamQuestion({ question, index, value, onChange, disabled = false, feedback = null }) {
  const isSelect = question.type === 'multiple_select'
  const isTrueFalse = question.type === 'true_false'
  const isShort = question.type === 'short_answer'
  // A true/false question carries no options list: these two stand in.
  const options = isTrueFalse && !(question.options?.length)
    ? [{ key: 'true', text: 'True' }, { key: 'false', text: 'False' }]
    : (question.options || [])

  const checked = (key) => (isSelect ? (Array.isArray(value) && value.includes(key)) : String(value ?? '') === String(key))

  const toggleSelect = (key) => {
    const current = Array.isArray(value) ? value : []
    onChange(current.includes(key) ? current.filter((item) => item !== key) : [...current, key])
  }

  const optionLetter = (option, i) => option.key || String.fromCharCode(65 + i)

  // The correct answer is only ever rendered after the attempt is graded —
  // the server withholds `correct` entirely until then.
  const correctText = (() => {
    if (!feedback || feedback.correct === undefined || feedback.correct === null) return ''
    const correct = Array.isArray(feedback.correct) ? feedback.correct : [feedback.correct]
    if (isShort) return correct.join(' · ')
    return correct
      .map((key) => options.find((option) => String(option.key) === String(key))?.text ?? (String(key) === 'true' ? 'True' : String(key) === 'false' ? 'False' : String(key)))
      .join(' · ')
  })()

  return (
    <fieldset className="rounded-xl border border-slate-200 bg-white p-4" aria-label={`Question ${index + 1}`}>
      <legend className="sr-only">Question {index + 1}</legend>
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
            Question {index + 1} · {questionTypeLabel(question.type)}
          </p>
          <p className="mt-1 whitespace-pre-line text-sm font-semibold text-slate-900">{question.prompt}</p>
        </div>
        <span className="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
          {question.points ?? 1} {(question.points ?? 1) === 1 ? 'point' : 'points'}
        </span>
      </div>

      <div className="mt-3">
        {isShort ? (
          <textarea
            rows="2"
            value={value ?? ''}
            onChange={(event) => onChange(event.target.value)}
            disabled={disabled}
            placeholder="Your answer"
            aria-label={`Answer to question ${index + 1}`}
            className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100 disabled:bg-slate-50"
          />
        ) : (
          <div className="space-y-2" role={isSelect ? 'group' : 'radiogroup'} aria-label={`Options for question ${index + 1}`}>
            {options.map((option, i) => {
              const key = optionLetter(option, i)
              const picked = checked(key)
              return (
                <label
                  key={key}
                  className={`flex cursor-pointer items-center gap-3 rounded-lg border p-3 text-sm transition ${picked ? 'border-brand-blue bg-blue-50 font-semibold text-slate-900' : 'border-slate-200 text-slate-700 hover:bg-slate-50'} ${disabled ? 'pointer-events-none' : ''}`}
                >
                  <input
                    type={isSelect ? 'checkbox' : 'radio'}
                    name={`question-${question.id}`}
                    checked={picked}
                    disabled={disabled}
                    onChange={() => (isSelect ? toggleSelect(key) : onChange(isTrueFalse ? key === 'true' : key))}
                    className={`h-4 w-4 border-slate-300 text-brand-blue focus:ring-brand-blue ${isSelect ? 'rounded' : ''}`}
                  />
                  <span className="font-semibold text-slate-500">{key}.</span>
                  <span>{option.text}</span>
                </label>
              )
            })}
          </div>
        )}
      </div>

      {feedback && (
        <div className="mt-3 space-y-1.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs">
          <p className="font-semibold text-slate-700">
            <i className={`fa-solid ${feedback.earned >= (question.points ?? 1) ? 'fa-circle-check text-emerald-600' : 'fa-circle-xmark text-red-500'} mr-1.5`} aria-hidden="true" />
            {feedback.earned ?? 0} of {question.points ?? 1} {(question.points ?? 1) === 1 ? 'point' : 'points'}
            {feedback.auto === false && <span className="ml-1.5 font-normal text-slate-500">(graded by the trainer)</span>}
          </p>
          {correctText && <p className="text-slate-600"><span className="font-semibold">Correct answer:</span> {correctText}</p>}
          {question.explanation && <p className="text-slate-500"><span className="font-semibold">Why:</span> {question.explanation}</p>}
        </div>
      )}
    </fieldset>
  )
}
