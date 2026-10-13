import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { apiError, asList, attemptStatusLabel, attemptStatusTone, formatAttemptDate, formatWindowDate } from '../../lib/exams'

// The employee's own attempts on one exam — loaded only when the row expands.
function AttemptHistory({ examId, locked }) {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['exams', 'detail', examId],
    queryFn: async () => (await api.get(`/exams/${examId}`)).data,
    staleTime: 0,
  })

  if (isLoading) return <div className="mt-3 h-10 animate-pulse rounded-lg bg-slate-100" />
  if (isError) return <p role="alert" className="mt-3 text-xs text-red-600">{apiError(error, 'Could not load your attempts.')}</p>

  const exam = data?.exam ?? data ?? {}
  const attempts = exam.attempts ?? exam.my_attempts ?? data?.attempts ?? []
  const inProgress = attempts.find((attempt) => attempt.status === 'in_progress')
  // A failed graded attempt gets a Retake link while attempts remain and none
  // is still open — the server re-checks eligibility and the course gate.
  const retakeAvailable = !locked && !inProgress && (exam.max_attempts == null || attempts.length < exam.max_attempts)

  if (attempts.length === 0) {
    return <p className="mt-3 border-t border-slate-100 pt-3 text-xs text-slate-500">No attempts yet.</p>
  }

  return (
    <div className="mt-3 border-t border-slate-100 pt-3">
      {inProgress && (
        <p className="mb-2">
          <Link to={`/exams/${examId}/take`} className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:underline">
            <i className="fa-solid fa-play" aria-hidden="true" />Resume the attempt in progress
          </Link>
        </p>
      )}
      <table className="w-full text-left text-xs">
        <thead className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
          <tr>
            <th className="py-1.5 pr-3">Attempt</th>
            <th className="py-1.5 pr-3">Status</th>
            <th className="py-1.5 pr-3">Score</th>
            <th className="py-1.5">Submitted</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {attempts.map((attempt, index) => (
            <tr key={attempt.id}>
              <td className="py-1.5 pr-3 font-semibold text-slate-800">#{attempt.attempt_no ?? attempt.id}</td>
              <td className="py-1.5 pr-3">
                <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${attemptStatusTone(attempt.status)}`}>{attemptStatusLabel(attempt.status)}</span>
                {attempt.status === 'graded' && attempt.passed !== null && attempt.passed !== undefined && (
                  <span className={`ml-1.5 inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${attempt.passed ? 'bg-emerald-50 text-emerald-600' : 'bg-red-50 text-red-600'}`}>
                    {attempt.passed ? 'Passed' : 'Failed'}
                  </span>
                )}
              </td>
              <td className="py-1.5 pr-3 text-slate-600">
                {attempt.status === 'graded' && attempt.score_points !== null && attempt.score_points !== undefined ? `${attempt.score_points}/${attempt.max_points ?? '—'}` : '—'}
              </td>
              <td className="py-1.5 text-slate-500">{formatAttemptDate(attempt.submitted_at)}</td>
              {index === 0 && attempt.status === 'graded' && attempt.passed === false && retakeAvailable && (
                <td className="py-1.5 pl-3 text-right">
                  <Link to={`/exams/${examId}/take`} className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:underline">
                    <i className="fa-solid fa-rotate-right" aria-hidden="true" />Retake
                  </Link>
                </td>
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function ExamRow({ exam }) {
  const [expanded, setExpanded] = useState(false)
  // The list payload nests the count under my_attempts.attempts_used.
  const used = exam.attempts_used ?? exam.my_attempts?.attempts_used ?? exam.attempts?.length ?? 0
  const maxAttempts = exam.max_attempts
  const attemptsLeft = maxAttempts === null || maxAttempts === undefined ? null : Math.max(0, maxAttempts - used)
  const outOfAttempts = attemptsLeft !== null && attemptsLeft <= 0
  // The availability window decides eligibility; the reason stays subtle.
  const now = Date.now()
  const notOpenYet = !!exam.available_from && new Date(exam.available_from).getTime() > now
  const closed = !!exam.available_until && new Date(exam.available_until).getTime() < now
  const best = exam.my_attempts?.best_percent
  const bestText = best === null || best === undefined ? null : `${best}%`
  // eligible === false means the gate is shut: locked_reason says whether it's
  // attendance ('attendance') or an unfinished prerequisite course.
  const locked = exam.eligible === false

  return (
    <li className={`rounded-xl border border-slate-200 p-4 ${locked ? 'bg-slate-50' : ''}`}>
      <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <p className="text-sm font-semibold text-slate-900">{exam.title}</p>
            {bestText && (
              <span className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-brand-blue">
                <i className="fa-solid fa-star mr-1" aria-hidden="true" />Best {bestText}
              </span>
            )}
          </div>
          <p className="mt-1 text-xs text-slate-500">
            Pass at {exam.passing_percent ?? '—'}%
            {exam.time_limit_minutes ? ` · ${exam.time_limit_minutes} min limit` : ' · no time limit'}
            {maxAttempts ? ` · ${attemptsLeft} of ${maxAttempts} attempts left` : ' · unlimited attempts'}
          </p>
          {exam.available_until && (
            <p className="mt-0.5 text-xs text-slate-500">
              <i className="fa-regular fa-calendar mr-1" aria-hidden="true" />Open until {formatWindowDate(exam.available_until)}
            </p>
          )}
        </div>
        <div className="flex shrink-0 items-center gap-2">
          <button
            type="button"
            onClick={() => setExpanded((open) => !open)}
            aria-expanded={expanded}
            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <i className={`fa-solid ${expanded ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
            {expanded ? 'Hide attempts' : 'My attempts'}
          </button>
          {locked ? (
            exam.locked_reason === 'prerequisite' && exam.prerequisite?.course_id ? (
              <Link
                to={`/learning?course=${exam.prerequisite.course_id}`}
                title={`Finish "${exam.prerequisite.course_title}" to unlock this exam`}
                className="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100"
              >
                <i className="fa-solid fa-lock" aria-hidden="true" />
                Finish "{exam.prerequisite.course_title}" first
              </Link>
            ) : (
              <span className="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-500">
                <i className="fa-solid fa-lock" aria-hidden="true" />
                {exam.locked_reason === 'attendance' ? 'Available after you attend a session' : 'Not available yet'}
              </span>
            )
          ) : notOpenYet ? (
            <span className="text-xs font-medium text-slate-400">Opens {formatWindowDate(exam.available_from)}</span>
          ) : closed ? (
            <span className="text-xs font-medium text-slate-400">Closed</span>
          ) : outOfAttempts ? (
            <span className="text-xs font-medium text-slate-400">No attempts left</span>
          ) : exam.prerequisite && !exam.prerequisite.completed ? (
            <Link
              to={`/learning?course=${exam.prerequisite.course_id}`}
              title={`Finish "${exam.prerequisite.course_title}" to unlock this exam`}
              className="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100"
            >
              <i className="fa-solid fa-lock" aria-hidden="true" />
              Finish "{exam.prerequisite.course_title}" first
            </Link>
          ) : (
            <Link
              to={`/exams/${exam.id}/take`}
              className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-900"
            >
              <i className="fa-solid fa-pen-to-square" aria-hidden="true" />
              {used > 0 ? 'Retake exam' : 'Take exam'}
            </Link>
          )}
        </div>
      </div>
      {exam.instructions && expanded && <p className="mt-2 whitespace-pre-line text-xs text-slate-500">{exam.instructions}</p>}
      {expanded && <AttemptHistory examId={exam.id} locked={locked} />}
    </li>
  )
}

// What an employee sees on a training or course that has a published exam:
// a take/resume action and their attempt history. Renders nothing when the
// context has no published, in-window exam for them.
export default function ExamCard({ examinableType, examinableId }) {
  const contextKey = examinableType === 'course' ? 'course_id' : 'training_id'

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['exams', 'mine', examinableType, examinableId],
    queryFn: async () => (await api.get(`/exams?${contextKey}=${examinableId}&archived=0`)).data,
    staleTime: 0,
  })

  if (isError) {
    return (
      <div role="alert" className="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">
        <span className="inline-flex items-center gap-2">
          <i className="fa-solid fa-circle-exclamation" aria-hidden="true" />
          {apiError(error, 'Could not load the exams.')}
        </span>
        <button type="button" onClick={() => refetch()} className="font-semibold underline">Retry</button>
      </div>
    )
  }

  // Employees only see published exams — drafts are managed from the builder.
  const exams = asList(data).filter((exam) => exam.is_published !== false)

  if (isLoading || exams.length === 0) return null

  return (
    <section className="rounded-xl border border-blue-200 bg-blue-50/50 p-4" aria-label="Exams">
      <h3 className="flex items-center gap-2 text-sm font-semibold text-blue-900">
        <i className="fa-solid fa-file-circle-question" aria-hidden="true" />
        {exams.length === 1 ? 'Exam' : 'Exams'}
      </h3>
      <ul className="mt-3 space-y-3">
        {exams.map((exam) => <ExamRow key={exam.id} exam={exam} />)}
      </ul>
    </section>
  )
}
