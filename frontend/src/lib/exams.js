// Shared exam-engine vocabulary: question types, attempt statuses and the small
// normalizers every exam surface uses (the payloads are documented in Phase 4).

import { toDateTimeLocal } from './trainings'

export const questionTypes = {
  multiple_choice: { label: 'Multiple choice', icon: 'fa-circle-dot', hint: 'The trainee picks one option.' },
  multiple_select: { label: 'Multiple select', icon: 'fa-square-check', hint: 'All correct options must be picked — all-or-nothing, no partial credit.' },
  true_false: { label: 'True or false', icon: 'fa-toggle-on', hint: 'The trainee picks True or False.' },
  short_answer: { label: 'Short answer', icon: 'fa-keyboard', hint: 'Accepted answers are compared trimmed and case-insensitively.' },
}

export const attemptStatuses = {
  in_progress: { label: 'In progress', tone: 'bg-amber-50 text-amber-600' },
  submitted: { label: 'Awaiting grading', tone: 'bg-blue-50 text-blue-600' },
  graded: { label: 'Graded', tone: 'bg-emerald-50 text-emerald-600' },
}

// The enrolled-lists flag: not taken / failed / passed.
export const examStatusTones = {
  not_taken: { label: 'Not taken', tone: 'bg-slate-100 text-slate-600' },
  failed: { label: 'Failed', tone: 'bg-red-50 text-red-600' },
  passed: { label: 'Passed', tone: 'bg-emerald-50 text-emerald-600' },
}

export function questionTypeLabel(type) {
  return questionTypes[type]?.label || String(type || '').replaceAll('_', ' ')
}

export function attemptStatusLabel(status) {
  return attemptStatuses[status]?.label || String(status || '').replaceAll('_', ' ')
}

export function attemptStatusTone(status) {
  return attemptStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}

export function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

export function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  // Envelope keys some endpoints use instead of `data` (e.g. exam grading rows).
  if (Array.isArray(value?.attempts)) return value.attempts
  return []
}

// A score like 4.5 / 6 → "4.5 of 6", tolerating the missing pieces while data loads.
export function formatScore(score, max) {
  if (score === null || score === undefined || score === '') return '—'
  const points = Number.isInteger(Number(score)) ? Number(score) : Number(score).toFixed(1)
  return max ? `${points} of ${Number(max)}` : `${points}`
}

// A datetime for the exam availability window; empty when the exam is always open on that side.
export function formatWindowDate(value) {
  if (!value) return ''
  return new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

// "2 days ago"-free formatter for the attempt history list.
export function formatAttemptDate(value) {
  if (!value) return '—'
  return new Date(value).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
}

// mm:ss (or h:mm:ss) for the countdown.
export function formatCountdown(totalSeconds) {
  const seconds = Math.max(0, Math.floor(totalSeconds ?? 0))
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60
  const mm = h > 0 ? String(m).padStart(2, '0') : String(m)
  const ss = String(s).padStart(2, '0')
  return h > 0 ? `${h}:${mm}:${ss}` : `${mm}:${ss}`
}

// The payload of GET /exam-attempts/{id} is "attempt + questions + saved answers
// + seconds_remaining" — this flattens whichever nesting the server picked.
export function normalizeAttemptPayload(data) {
  const attempt = data?.attempt ?? data ?? {}
  const exam = data?.exam ?? attempt.exam ?? {}
  const questions = data?.questions ?? attempt.questions ?? exam.questions ?? []
  const savedAnswers = attempt.answers ?? data?.answers ?? {}
  const secondsRemaining = data?.seconds_remaining ?? attempt.seconds_remaining ?? null
  const order = Array.isArray(savedAnswers._order) ? savedAnswers._order : null
  return { attempt, exam, questions, savedAnswers, secondsRemaining, order }
}

// A question's grading feedback once the attempt is graded — either a `feedback`
// map on the attempt keyed by question id, or a field on the question itself.
export function questionFeedback(attempt, question) {
  const map = attempt?.feedback ?? attempt?.marks ?? {}
  const fromMap = map?.[question.id]
  const earned = fromMap?.points ?? fromMap?.earned ?? question.feedback?.points ?? question.earned_points ?? question.earned
  const correct = fromMap?.correct ?? question.feedback?.correct ?? question.correct
  const auto = fromMap?.auto ?? question.feedback?.auto
  return { earned, correct, auto }
}

// ---- Exam settings form -----------------------------------------------------

export const initialExamForm = {
  title: '',
  instructions: '',
  passing_percent: 70,
  time_limit_minutes: '',
  max_attempts: 2,
  shuffle_questions: false,
  available_from: '',
  available_until: '',
  prerequisite_course_id: '',
  is_published: false,
}

export function examFormFrom(exam) {
  return {
    title: exam.title || '',
    instructions: exam.instructions || '',
    passing_percent: exam.passing_percent ?? 70,
    time_limit_minutes: exam.time_limit_minutes ?? '',
    max_attempts: exam.max_attempts ?? 2,
    shuffle_questions: !!exam.shuffle_questions,
    available_from: toDateTimeLocal(exam.available_from),
    available_until: toDateTimeLocal(exam.available_until),
    prerequisite_course_id: exam.prerequisite_course_id ?? '',
    is_published: !!exam.is_published,
  }
}

// The settings payload; the examinable pair is added by the caller on create.
export function examPayload(form) {
  const instant = (value) => (value ? new Date(value).toISOString() : null)
  return {
    title: form.title.trim(),
    instructions: form.instructions.trim() || null,
    passing_percent: Number(form.passing_percent),
    time_limit_minutes: form.time_limit_minutes === '' ? null : Number(form.time_limit_minutes),
    max_attempts: form.max_attempts === '' ? null : Number(form.max_attempts),
    shuffle_questions: !!form.shuffle_questions,
    available_from: instant(form.available_from),
    available_until: instant(form.available_until),
    prerequisite_course_id: form.prerequisite_course_id ? Number(form.prerequisite_course_id) : null,
    is_published: !!form.is_published,
  }
}

// ---- Question form ----------------------------------------------------------

// The keys options keep (A, B, C...) come from their position — reordering the
// rows re-letters them, and the saved correct keys always match what is shown.
const optionKey = (index) => String.fromCharCode(65 + index)

// What the editor opens with for a brand-new question.
export const initialQuestionForm = {
  type: 'multiple_choice',
  prompt: '',
  options: ['', ''],
  correctIndex: 0,
  correctIndexes: [],
  tfCorrect: 'true',
  accepted: '',
  points: 1,
  explanation: '',
}

export function questionOptionKey(index) {
  return optionKey(index)
}

// Turns the editor state into the API payload for one question.
export function questionPayload(form) {
  const base = {
    type: form.type,
    prompt: form.prompt.trim(),
    points: form.points === '' ? 1 : Number(form.points),
    explanation: form.explanation.trim() || null,
  }
  if (form.type === 'multiple_choice') {
    return {
      ...base,
      options: form.options.map((text, index) => ({ key: optionKey(index), text })),
      correct: optionKey(form.correctIndex),
    }
  }
  if (form.type === 'multiple_select') {
    return {
      ...base,
      options: form.options.map((text, index) => ({ key: optionKey(index), text })),
      correct: form.correctIndexes.map(optionKey),
    }
  }
  if (form.type === 'true_false') {
    return { ...base, correct: form.tfCorrect === 'true' }
  }
  return { ...base, correct: form.accepted.split('\n').map((line) => line.trim()).filter(Boolean) }
}

// Fills the editor from a saved question (its options, correct and all).
export function questionFormFrom(question) {
  const options = (question.options || []).map((option) => option.text)
  const keys = (question.options || []).map((option, index) => option.key || optionKey(index))
  const correctList = Array.isArray(question.correct) ? question.correct : question.correct === undefined || question.correct === null ? [] : [question.correct]
  const picked = {
    type: question.type,
    prompt: question.prompt || '',
    points: question.points ?? 1,
    explanation: question.explanation || '',
  }
  if (question.type === 'multiple_choice') {
    const index = Math.max(0, keys.findIndex((key) => String(key) === String(correctList[0])))
    return { ...initialQuestionForm, ...picked, options: options.length ? options : ['', ''], correctIndex: index }
  }
  if (question.type === 'multiple_select') {
    const correctKeys = correctList.map(String)
    return { ...initialQuestionForm, ...picked, options: options.length ? options : ['', ''], correctIndexes: keys.map((key, index) => (correctKeys.includes(String(key)) ? index : -1)).filter((index) => index >= 0) }
  }
  if (question.type === 'true_false') {
    const first = correctList[0]
    return { ...initialQuestionForm, ...picked, tfCorrect: first === false || first === 'false' ? 'false' : 'true' }
  }
  return { ...initialQuestionForm, ...picked, accepted: correctList.join('\n') }
}

// Client-side check, so a bad question never reaches the server.
export function questionFormError(form) {
  if (!form.prompt.trim()) return 'Write the question first.'
  if (form.type === 'multiple_choice' || form.type === 'multiple_select') {
    const filled = form.options.filter((text) => text.trim())
    if (filled.length < 2) return 'Add at least two options with text.'
    if (form.type === 'multiple_choice' && (form.correctIndex < 0 || !form.options[form.correctIndex]?.trim())) return 'Pick which option is correct.'
    if (form.type === 'multiple_select' && form.correctIndexes.filter((index) => form.options[index]?.trim()).length === 0) return 'Check at least one correct option.'
  }
  if (form.type === 'short_answer' && !form.accepted.split('\n').some((line) => line.trim())) return 'Give at least one accepted answer.'
  return ''
}
