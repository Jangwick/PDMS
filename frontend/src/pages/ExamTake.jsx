import { useCallback, useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import MainLayout from '../components/layout/MainLayout'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ExamQuestion from '../components/exam/ExamQuestion'
import { api } from '../lib/api'
import { apiError, formatCountdown, formatScore, normalizeAttemptPayload, questionFeedback } from '../lib/exams'

const AUTOSAVE_MS = 15000

// The employee's exam room. One page: POST attempts starts (or resumes) the
// attempt, answers autosave every 15 s, the server-sent seconds_remaining drives
// the countdown, and zero on the clock means an automatic submit.
export default function ExamTake() {
  const { examId } = useParams()

  const [attemptId, setAttemptId] = useState(null)
  const [startError, setStartError] = useState('')
  const [startGate, setStartGate] = useState(null)
  const [answers, setAnswers] = useState({})
  const [order, setOrder] = useState(null)
  const [secondsLeft, setSecondsLeft] = useState(null)
  const [lastSaved, setLastSaved] = useState(null)
  const [saveError, setSaveError] = useState('')
  const [confirmOpen, setConfirmOpen] = useState(false)
  const [submitError, setSubmitError] = useState('')
  const [result, setResult] = useState(null)
  const [autoSubmitted, setAutoSubmitted] = useState(false)

  const answersRef = useRef({})
  const orderRef = useRef(null)
  const dirtyRef = useRef(false)
  const snapshotRef = useRef('{}')
  const submittedRef = useRef(false)
  const submittingRef = useRef(false)
  const loadedRef = useRef(false)

  // 1. Start (or resume) the attempt. The endpoint is idempotent: a second call
  //    returns the in-progress attempt, so React strict-mode double-mount is safe.
  useEffect(() => {
    let cancelled = false
    api.post(`/exams/${examId}/attempts`)
      .then(({ data }) => { if (!cancelled) setAttemptId(data?.attempt?.id ?? data?.id) })
      .catch((err) => {
        if (cancelled) return
        // A 403 gated on a prerequisite course carries the course to send the
        // employee to — keep it so the error view can link straight there.
        const gate = err?.response?.data
        if (err?.response?.status === 403 && gate?.prerequisite_course_id) {
          setStartGate({ id: gate.prerequisite_course_id, title: gate.prerequisite_course_title })
        }
        setStartError(apiError(err, 'Could not start this exam.'))
      })
    return () => { cancelled = true }
  }, [examId])

  // 2. The attempt, its questions (correct answers are never sent), saved
  //    answers and the remaining seconds come back together.
  const { data: attemptData, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['exam-attempt', attemptId],
    queryFn: async () => (await api.get(`/exam-attempts/${attemptId}`)).data,
    enabled: !!attemptId && !submittedRef.current,
    staleTime: 0,
  })

  const { attempt, exam, questions, savedAnswers, secondsRemaining, order: savedOrder } = normalizeAttemptPayload(attemptData)

  // 3. Fill local state once, when the attempt payload first lands — saved
  //    answers keep their values across a reload, so resume feels seamless.
  useEffect(() => {
    if (!attemptData || loadedRef.current) return
    loadedRef.current = true
    const saved = { ...(savedAnswers || {}) }
    delete saved._order
    answersRef.current = saved
    snapshotRef.current = JSON.stringify(saved)
    orderRef.current = savedOrder || order
    setAnswers(saved)
    setOrder(savedOrder || order)
    setSecondsLeft(secondsRemaining)
    if (attempt.status && attempt.status !== 'in_progress') {
      submittedRef.current = true
      setResult({ attempt, exam, questions })
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [attemptData])

  const setAnswer = useCallback((questionId, value) => {
    const next = { ...answersRef.current, [questionId]: value }
    answersRef.current = next
    dirtyRef.current = JSON.stringify(next) !== snapshotRef.current
    setAnswers(next)
  }, [])

  // The saved payload: the answers map plus _order when the server shuffled.
  const answersPayload = () => ({
    ...answersRef.current,
    ...(orderRef.current?.length ? { _order: orderRef.current } : {}),
  })

  const save = useCallback(async (attemptKey) => {
    if (!attemptKey || !dirtyRef.current || submittedRef.current) return
    try {
      await api.put(`/exam-attempts/${attemptKey}`, { answers: answersPayload() })
      dirtyRef.current = false
      snapshotRef.current = JSON.stringify(answersRef.current)
      setLastSaved(new Date())
      setSaveError('')
    } catch (err) {
      // Past the time limit on the server side — stop editing and submit instead.
      if (err?.response?.status === 422) {
        setSaveError('')
        submittingRef.current = false
        submittedRef.current = false
        doSubmitRef.current?.()
      } else {
        setSaveError(apiError(err, 'Answers could not be saved. Trying again shortly.'))
      }
    }
  }, [])

  const doSubmit = useCallback(async (attemptKey) => {
    if (!attemptKey || submittingRef.current) return
    submittingRef.current = true
    submittedRef.current = true
    setSubmitError('')
    try {
      // Flush a final save so nothing typed since the last autosave is lost.
      if (dirtyRef.current) {
        await api.put(`/exam-attempts/${attemptKey}`, { answers: answersPayload() }).catch(() => {})
      }
      await api.post(`/exam-attempts/${attemptKey}/submit`)
      const { data } = await api.get(`/exam-attempts/${attemptKey}`)
      const payload = normalizeAttemptPayload(data)
      setResult({ attempt: payload.attempt, exam: payload.exam, questions: payload.questions })
    } catch (err) {
      submittedRef.current = false
      setSubmitError(apiError(err, 'Could not submit the exam.'))
    } finally {
      submittingRef.current = false
    }
  }, [])

  const doSubmitRef = useRef(doSubmit)
  doSubmitRef.current = doSubmit

  // 4. Autosave every 15 s while there is something unsaved.
  useEffect(() => {
    if (!attemptId || result) return undefined
    const timer = setInterval(() => save(attemptId), AUTOSAVE_MS)
    return () => clearInterval(timer)
  }, [attemptId, result, save])

  // One last best-effort save when the page unloads mid-attempt.
  useEffect(() => () => {
    if (attemptId && dirtyRef.current && !submittedRef.current) {
      api.put(`/exam-attempts/${attemptId}`, { answers: { ...answersRef.current, ...(orderRef.current?.length ? { _order: orderRef.current } : {}) } }).catch(() => {})
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [attemptId])

  // 5. The countdown — ticking client-side from the server-sent remainder.
  useEffect(() => {
    if (secondsLeft === null || secondsLeft === undefined || result) return undefined
    if (secondsLeft <= 0) {
      setAutoSubmitted(true)
      doSubmit(attemptId)
      return undefined
    }
    const timer = setTimeout(() => setSecondsLeft((value) => (value ?? 0) - 1), 1000)
    return () => clearTimeout(timer)
  }, [secondsLeft, result, attemptId, doSubmit])

  const orderedQuestions = (() => {
    const sorted = [...questions].sort((a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.id - b.id)
    if (!order?.length) return sorted
    const byId = new Map(questions.map((question) => [question.id, question]))
    const ordered = order.map((id) => byId.get(id)).filter(Boolean)
    // Anything not in the saved order (a question added after the attempt began) appends at the end.
    return [...ordered, ...sorted.filter((question) => !order.includes(question.id))]
  })()

  const answeredCount = orderedQuestions.filter((question) => {
    const value = answers[question.id]
    return Array.isArray(value) ? value.length > 0 : value !== undefined && value !== ''
  }).length

  // ---- Result view: score, pass/fail and per-question feedback. ----
  if (result) {
    const graded = result.attempt?.status === 'graded'
    const passed = result.attempt?.passed
    return (
      <MainLayout>
        <div className="mx-auto max-w-3xl space-y-6">
          <section className={`rounded-xl border p-6 text-center shadow-sm ${graded ? (passed ? 'border-emerald-200 bg-emerald-50/60' : 'border-red-200 bg-red-50/60') : 'border-blue-200 bg-blue-50/60'}`}>
            <i className={`fa-solid ${graded ? (passed ? 'fa-circle-check text-emerald-500' : 'fa-circle-xmark text-red-500') : 'fa-hourglass-half text-blue-500'} text-3xl`} aria-hidden="true" />
            <h1 className="mt-3 text-2xl font-bold text-slate-900">
              {graded ? (passed ? 'You passed' : 'Not passed this time') : autoSubmitted ? 'Time is up — submitted' : 'Exam submitted'}
            </h1>
            <p className="mt-1 text-sm text-slate-600">
              {graded
                ? `Scored ${formatScore(result.attempt?.score_points, result.attempt?.max_points)} · ${result.attempt?.percent ?? '—'}% · pass mark ${result.exam?.passing_percent ?? '—'}%`
                : 'Some answers still need the trainer\u2019s mark — your result appears once grading is done.'}
            </p>
          </section>

          {graded && (
            <div className="space-y-4">
              <h2 className="text-base font-semibold text-slate-900">Your answers</h2>
              {result.questions.map((question, index) => (
                <ExamQuestion
                  key={question.id}
                  question={question}
                  index={index}
                  value={(result.attempt?.answers || {})[question.id]}
                  onChange={() => {}}
                  disabled
                  feedback={questionFeedback(result.attempt, question)}
                />
              ))}
            </div>
          )}

          <div className="flex justify-center">
            <Link to="/training" className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">
              <i className="fa-solid fa-arrow-left" aria-hidden="true" />Back to trainings
            </Link>
          </div>
        </div>
      </MainLayout>
    )
  }

  // ---- Start/submit error states. ----
  if (startError) {
    return (
      <MainLayout>
        <div className="mx-auto max-w-md rounded-xl border border-slate-200 bg-white p-10 text-center shadow-sm">
          <i className="fa-solid fa-lock text-2xl text-slate-400" aria-hidden="true" />
          <h1 className="mt-3 text-lg font-bold text-slate-900">Cannot take this exam</h1>
          <p className="mt-1 text-sm text-slate-500">{startError}</p>
          <div className="mt-5 flex flex-wrap items-center justify-center gap-2">
            {startGate && (
              <Link
                to={`/learning?course=${startGate.id}`}
                title={startGate.title ? `Open "${startGate.title}"` : undefined}
                className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900"
              >
                <i className="fa-solid fa-book-open" aria-hidden="true" />Open the course
              </Link>
            )}
            <Link to="/training" className={`inline-flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold ${startGate ? 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50' : 'bg-brand-dark text-white hover:bg-slate-800'}`}>
              <i className="fa-solid fa-arrow-left" aria-hidden="true" />Back to trainings
            </Link>
          </div>
        </div>
      </MainLayout>
    )
  }

  if (isError) {
    return (
      <MainLayout>
        <div className="mx-auto max-w-md rounded-xl border border-red-200 bg-white p-10 text-center shadow-sm" role="alert">
          <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
          <h1 className="mt-3 text-lg font-bold text-slate-900">Could not load the exam</h1>
          <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
          <button type="button" onClick={() => { loadedRef.current = false; refetch() }} className="mt-5 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white">Try again</button>
        </div>
      </MainLayout>
    )
  }

  return (
    <MainLayout>
      <div className="mx-auto max-w-3xl space-y-6">
        <header className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Exam</p>
              <h1 className="mt-1 text-xl font-bold tracking-tight text-slate-900">{exam.title || 'Exam'}</h1>
              <p className="mt-0.5 text-xs text-slate-500">
                Attempt #{attempt.attempt_no ?? '—'} · Pass at {exam.passing_percent ?? '—'}%
                {exam.max_attempts ? ` · up to ${exam.max_attempts} attempts` : ''}
              </p>
            </div>
            <div className="flex items-center gap-3">
              {lastSaved && !saveError && (
                <span className="text-xs font-medium text-slate-400" role="status">
                  <i className="fa-solid fa-check mr-1 text-emerald-500" aria-hidden="true" />
                  Saved {lastSaved.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}
                </span>
              )}
              {secondsLeft !== null && secondsLeft !== undefined && (
                <span className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-bold tabular-nums ${secondsLeft <= 60 ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-800'}`} role="timer" aria-label="Time remaining">
                  <i className="fa-regular fa-clock" aria-hidden="true" />
                  {formatCountdown(secondsLeft)}
                </span>
              )}
            </div>
          </div>
          {exam.instructions && <p className="mt-3 whitespace-pre-line border-t border-slate-100 pt-3 text-sm text-slate-600">{exam.instructions}</p>}
          <p className="mt-3 text-xs text-slate-500">
            <i className="fa-solid fa-floppy-disk mr-1.5" aria-hidden="true" />
            {answeredCount} of {orderedQuestions.length} answered · answers save automatically every 15 seconds.
          </p>
        </header>

        {saveError && <p role="alert" className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{saveError}</p>}
        {submitError && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{submitError}</p>}

        {isLoading || !attemptData ? (
          <div className="space-y-4">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-40 animate-pulse rounded-xl border border-slate-200 bg-white" />)}</div>
        ) : (
          <div className="space-y-4">
            {orderedQuestions.map((question, index) => (
              <ExamQuestion
                key={question.id}
                question={question}
                index={index}
                value={answers[question.id]}
                onChange={(value) => setAnswer(question.id, value)}
              />
            ))}
          </div>
        )}

        {attemptData && (
          <div className="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <button type="button" onClick={() => save(attemptId)} disabled={submittingRef.current} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
              <i className="fa-solid fa-floppy-disk" aria-hidden="true" />Save now
            </button>
            <button
              type="button"
              onClick={() => setConfirmOpen(true)}
              className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900"
            >
              <i className="fa-solid fa-paper-plane" aria-hidden="true" />Submit exam
            </button>
          </div>
        )}
      </div>

      <ConfirmDialog
        isOpen={confirmOpen}
        onClose={() => setConfirmOpen(false)}
        onConfirm={() => doSubmit(attemptId)}
        title="Submit exam"
        message={
          answeredCount < orderedQuestions.length
            ? `Submit now? ${orderedQuestions.length - answeredCount} of ${orderedQuestions.length} questions are still unanswered — the attempt counts toward your maximum.`
            : 'Submit now? You cannot change the answers afterwards, and the attempt counts toward your maximum.'
        }
        confirmLabel="Submit"
        cancelLabel="Keep answering"
        variant="primary"
      />
    </MainLayout>
  )
}
