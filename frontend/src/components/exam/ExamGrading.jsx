import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { apiError, asList, formatAttemptDate, formatScore, questionTypeLabel } from '../../lib/exams'

// The grading payload sends submitted attempts with their per-question marks.
// Whichever key the rows ride on, pull out attempt, employee and item list.
function normalizeQueue(data) {
  return asList(data).map((row) => {
    const attempt = row.attempt ?? row
    const items = row.questions ?? row.marks ?? attempt.questions ?? attempt.marks ?? []
    return {
      id: attempt.id ?? row.id,
      attemptNo: attempt.attempt_no ?? row.attempt_no,
      status: attempt.status ?? row.status,
      submittedAt: attempt.submitted_at ?? row.submitted_at,
      percent: attempt.percent ?? row.percent,
      passed: attempt.passed ?? row.passed,
      employeeName: row.employee?.user?.name ?? row.employee?.name ?? attempt.employee?.user?.name ?? attempt.employee?.name ?? `Employee #${attempt.employee_id ?? row.employee_id ?? '—'}`,
      autoScore: attempt.score_points ?? row.score_points,
      maxScore: attempt.max_points ?? row.max_points,
      items: items.map((item) => {
        const question = item.question ?? item
        return {
          questionId: item.question_id ?? question.id ?? item.id,
          prompt: question.prompt ?? item.prompt,
          type: question.type ?? item.type,
          maxPoints: item.max_points ?? question.points ?? item.points ?? 1,
          answer: item.answer ?? item.given_answer ?? item.response,
          accepted: question.correct ?? item.correct ?? [],
          auto: item.auto ?? item.auto_points ?? item.points ?? item.score ?? null,
          pending: item.pending ?? item.needs_grading ?? false,
          explanation: question.explanation ?? item.explanation,
        }
      }),
    }
  })
}

function answerText(item) {
  if (item.answer === null || item.answer === undefined || item.answer === '') return '(no answer)'
  if (Array.isArray(item.answer)) return item.answer.join(' · ')
  if (typeof item.answer === 'boolean') return item.answer ? 'True' : 'False'
  return String(item.answer)
}

// One submitted attempt: every question with the auto score pre-filled so the
// grader adjusts the pending short answers and saves the whole sheet at once.
function AttemptSheet({ attempt, onSave, saving }) {
  const [marks, setMarks] = useState(() => Object.fromEntries(attempt.items.map((item) => [item.questionId, item.auto ?? 0])))
  const [open, setOpen] = useState(true)

  const pendingCount = attempt.items.filter((item) => item.pending).length
  const setMark = (questionId, value, max) => {
    const points = Math.max(0, Math.min(Number(max), value === '' ? 0 : Number(value)))
    setMarks((current) => ({ ...current, [questionId]: points }))
  }

  return (
    <section className="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label={`Attempt by ${attempt.employeeName}`}>
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-expanded={open}
        className="flex w-full flex-wrap items-center justify-between gap-2 p-4 text-left hover:bg-slate-50"
      >
        <span className="flex flex-wrap items-center gap-2">
          <i className={`fa-solid ${open ? 'fa-chevron-up' : 'fa-chevron-down'} text-xs text-slate-400`} aria-hidden="true" />
          <span className="text-sm font-semibold text-slate-900">{attempt.employeeName}</span>
          <span className="text-xs text-slate-500">Attempt #{attempt.attemptNo} · submitted {formatAttemptDate(attempt.submittedAt)}</span>
        </span>
        <span className="flex items-center gap-2">
          {attempt.percent !== null && attempt.percent !== undefined && (
            <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${attempt.passed ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'}`}>
              {Number(attempt.percent).toFixed(0)}% {attempt.passed ? 'passed' : 'failed'}
            </span>
          )}
          {pendingCount > 0 && <span className="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">{pendingCount} to grade</span>}
          <span className="text-xs font-semibold text-slate-600">{formatScore(attempt.autoScore, attempt.maxScore)}</span>
        </span>
      </button>

      {open && (
        <div className="border-t border-slate-200 p-4">
          <ul className="space-y-3">
            {attempt.items.map((item, index) => (
              <li key={item.questionId} className={`rounded-lg border p-3 ${item.pending ? 'border-amber-300 bg-amber-50/50' : 'border-slate-200 bg-slate-50/50'}`}>
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="min-w-0 flex-1">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                      Q{index + 1} · {questionTypeLabel(item.type)}
                      {item.pending && <span className="ml-1.5 rounded-full bg-amber-100 px-1.5 py-0.5 text-amber-700">needs your mark</span>}
                    </p>
                    <p className="mt-0.5 text-sm font-semibold text-slate-800">{item.prompt}</p>
                    <p className="mt-1 text-sm text-slate-600"><span className="font-semibold text-slate-700">Answer:</span> {answerText(item)}</p>
                    {item.accepted?.length > 0 && (
                      <p className="mt-0.5 text-xs text-slate-500"><span className="font-semibold">Accepted:</span> {(Array.isArray(item.accepted) ? item.accepted : [item.accepted]).join(' · ')}</p>
                    )}
                    {item.explanation && <p className="mt-0.5 text-xs text-slate-500"><span className="font-semibold">Note:</span> {item.explanation}</p>}
                  </div>
                  <label className="flex shrink-0 items-center gap-2 text-xs font-semibold text-slate-600">
                    Points
                    <input
                      type="number"
                      min="0"
                      max={item.maxPoints}
                      step="0.5"
                      value={marks[item.questionId] ?? 0}
                      onChange={(event) => setMark(item.questionId, event.target.value, item.maxPoints)}
                      aria-label={`Points for question ${index + 1} (max ${item.maxPoints})`}
                      className="w-20 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                    />
                    / {item.maxPoints}
                  </label>
                </div>
              </li>
            ))}
          </ul>
          <div className="mt-4 flex justify-end">
            <button
              type="button"
              disabled={saving}
              onClick={() => onSave(attempt.id, Object.entries(marks).map(([questionId, points]) => ({ question_id: Number(questionId), points })))}
              className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${saving ? 'fa-circle-notch animate-spin' : 'fa-check'}`} aria-hidden="true" />
              {saving ? 'Saving marks...' : 'Save marks'}
            </button>
          </div>
        </div>
      )}
    </section>
  )
}

// The "Grading" tab of the exam builder: the queue of submitted attempts whose
// short answers still need a human mark.
export default function ExamGrading({ examId }) {
  const queryClient = useQueryClient()
  const [errorMessage, setErrorMessage] = useState('')

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['exam-grading', examId],
    queryFn: async () => (await api.get(`/exams/${examId}/grading`)).data,
    staleTime: 0,
  })

  const grade = useMutation({
    mutationFn: ({ attemptId, marks }) => api.post(`/exam-attempts/${attemptId}/grade`, { marks }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['exam-grading', examId] })
      queryClient.invalidateQueries({ queryKey: ['exam-results', examId] })
    },
    onError: (err) => setErrorMessage(apiError(err, 'Could not save the marks.')),
  })

  if (isError) {
    return (
      <div className="rounded-xl border border-red-200 bg-white p-10 text-center" role="alert">
        <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
        <h3 className="mt-3 font-semibold text-slate-900">Could not load the grading queue</h3>
        <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
        <button type="button" onClick={refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
      </div>
    )
  }

  const queue = normalizeQueue(data)

  if (isLoading) {
    return <div className="space-y-3">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-xl bg-slate-100" />)}</div>
  }

  if (queue.length === 0) {
    return (
      <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
        <i className="fa-solid fa-user-check text-2xl text-slate-300" aria-hidden="true" />
        <p className="mt-2 text-sm font-semibold text-slate-700">No attempts yet</p>
        <p className="mt-1 text-xs text-slate-500">Submitted exams are auto-scored against the answer key and land here for review.</p>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <p className="text-xs text-slate-500">
        <i className="fa-solid fa-circle-info mr-1.5" aria-hidden="true" />
        Every attempt is auto-scored against the answer key on submit — adjust any mark and save to override.
      </p>
      {errorMessage && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{errorMessage}</p>}
      {queue.map((attempt) => (
        <AttemptSheet
          key={attempt.id}
          attempt={attempt}
          saving={grade.isPending && grade.variables?.attemptId === attempt.id}
          onSave={(attemptId, marks) => { setErrorMessage(''); grade.mutate({ attemptId, marks }) }}
        />
      ))}
    </div>
  )
}
