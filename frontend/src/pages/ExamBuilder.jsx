import { Fragment, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ExamForm from '../components/exam/ExamForm'
import ExamQuestion from '../components/exam/ExamQuestion'
import ExamResults from '../components/exam/ExamResults'
import ExamGrading from '../components/exam/ExamGrading'
import QuestionForm from '../components/exam/QuestionForm'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { apiError, examFormFrom, examPayload, formatWindowDate, initialExamForm, initialQuestionForm, questionFormError, questionFormFrom, questionPayload, questionTypeLabel } from '../lib/exams'

const iconButtonClass = 'flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300'

const tabs = [
  { key: 'questions', label: 'Questions', icon: 'fa-list-ol' },
  { key: 'preview', label: 'Preview', icon: 'fa-eye' },
  { key: 'results', label: 'Results', icon: 'fa-chart-simple' },
  { key: 'grading', label: 'Grading', icon: 'fa-user-check' },
]

function bySortOrder(a, b) {
  return (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.id - b.id
}

// The preview tab answers live only in this tab — nothing is sent anywhere.
function ExamPreview({ questions }) {
  const [answers, setAnswers] = useState({})
  return (
    <div className="space-y-4">
      <p className="rounded-lg bg-blue-50 px-3 py-2 text-xs text-blue-800">
        <i className="fa-solid fa-eye mr-1.5" aria-hidden="true" />
        This is what an employee sees while taking the exam. Correct answers are never sent to their browser.
      </p>
      {questions.map((question, index) => (
        <ExamQuestion
          key={question.id}
          question={question}
          index={index}
          value={answers[question.id]}
          onChange={(value) => setAnswers((current) => ({ ...current, [question.id]: value }))}
        />
      ))}
    </div>
  )
}

// The exam builder: settings, the ordered question editor, an employee preview,
// the results table and the grading queue — for the Admin and the owner-trainer.
// Rendered as a page at /exams/:id/builder, or embedded in the big modal of
// ExamPanel when `examId` is passed as a prop (no page chrome then).
export default function ExamBuilder({ examId: examIdProp, onClose }) {
  const params = useParams()
  const examId = examIdProp ?? params.examId
  const embedded = examIdProp !== undefined
  const Wrapper = embedded ? Fragment : MainLayout
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const queryClient = useQueryClient()
  const { user, roles } = useAuthStore()
  const isAdmin = (Array.isArray(roles) ? roles : []).some((role) => (typeof role === 'string' ? role : role?.name) === 'Admin')

  const [activeTab, setActiveTab] = useState(searchParams.get('tab') || 'questions')
  const [notice, setNotice] = useState(null)

  const [editing, setEditing] = useState(false)
  const [form, setForm] = useState(initialExamForm)
  const [formError, setFormError] = useState('')

  const [questionModal, setQuestionModal] = useState(false)
  const [questionForm, setQuestionForm] = useState(initialQuestionForm)
  const [questionError, setQuestionError] = useState('')
  const [editingQuestion, setEditingQuestion] = useState(null)

  const [deleteQuestionTarget, setDeleteQuestionTarget] = useState(null)
  const [publishConfirm, setPublishConfirm] = useState(false)
  const [archiveConfirm, setArchiveConfirm] = useState(false)
  const [generating, setGenerating] = useState(false)
  const [generateCount, setGenerateCount] = useState(5)

  const { data: examData, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['exams', 'detail', examId],
    queryFn: async () => (await api.get(`/exams/${examId}`)).data,
    staleTime: 0,
  })

  const exam = examData?.exam ?? examData ?? {}
  const questions = [...(exam.questions || [])].sort(bySortOrder)

  const say = (message, type = 'success') => {
    setNotice({ message, type })
    if (type === 'success') setTimeout(() => setNotice(null), 4000)
  }
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['exams'] })

  const saveExam = useMutation({
    mutationFn: (payload) => api.put(`/exams/${examId}`, payload),
    onSuccess: () => { refresh(); setEditing(false); say('Exam updated.') },
    onError: (err) => setFormError(apiError(err, 'Could not save the exam.')),
  })

  const saveQuestion = useMutation({
    mutationFn: ({ id, payload }) => (id ? api.put(`/exam-questions/${id}`, payload) : api.post(`/exams/${examId}/questions`, payload)),
    onSuccess: () => { refresh(); closeQuestion(); say(editingQuestion ? 'Question updated.' : 'Question added.') },
    onError: (err) => setQuestionError(apiError(err, 'Could not save the question.')),
  })

  const deleteQuestion = useMutation({
    mutationFn: (id) => api.delete(`/exam-questions/${id}`),
    onSuccess: () => { refresh(); say('Question removed.') },
    onError: (err) => say(apiError(err, 'Could not remove the question.'), 'error'),
  })

  // "Generate with AI" appends draft questions from the training's topic to
  // this exam — the editor stays the place where they get reviewed.
  const generateQuestions = useMutation({
    mutationFn: () => api.post(`/exams/${examId}/questions/generate`, { questions: generateCount }),
    onSuccess: (response) => { refresh(); setGenerating(false); say(`${response?.data?.created ?? generateCount} questions drafted — review them in the list.`) },
    onError: (err) => { setGenerating(false); say(apiError(err, 'Could not generate questions. Try again.'), 'error') },
  })

  const reorder = useMutation({
    mutationFn: (ids) => api.post(`/exams/${examId}/questions/reorder`, { order: ids }),
    onSuccess: refresh,
    onError: (err) => say(apiError(err, 'Could not reorder the questions.'), 'error'),
  })

  const archiveExam = useMutation({
    mutationFn: (reason) => api.post(`/exams/${examId}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); if (onClose) { onClose() } else { navigate(-1) } },
    onError: (err) => say(apiError(err, 'Could not archive the exam.'), 'error'),
  })

  const openQuestion = (question = null) => {
    setEditingQuestion(question)
    setQuestionForm(question ? questionFormFrom(question) : initialQuestionForm)
    setQuestionError('')
    setQuestionModal(true)
  }

  const closeQuestion = () => {
    setQuestionModal(false)
    setEditingQuestion(null)
    setQuestionForm(initialQuestionForm)
    setQuestionError('')
  }

  const submitExam = (event) => {
    event.preventDefault()
    setFormError('')
    if (form.is_published && questions.length === 0) {
      setFormError('Add at least one question before publishing — the server rejects a published exam without questions.')
      return
    }
    saveExam.mutate(examPayload(form))
  }

  const submitQuestion = (event) => {
    event.preventDefault()
    const problem = questionFormError(questionForm)
    if (problem) { setQuestionError(problem); return }
    setQuestionError('')
    saveQuestion.mutate({ id: editingQuestion?.id ?? null, payload: questionPayload(questionForm) })
  }

  const move = (question, direction) => {
    const ids = questions.map((item) => item.id)
    const index = ids.indexOf(question.id)
    const target = index + direction
    if (index < 0 || target < 0 || target >= ids.length) return
    ;[ids[index], ids[target]] = [ids[target], ids[index]]
    reorder.mutate(ids)
  }

  const togglePublish = () => {
    if (exam.is_published) {
      saveExam.mutate({ ...examPayload(examFormFrom(exam)), is_published: false })
    } else if (questions.length === 0) {
      say('Add at least one question before publishing — the server rejects an empty exam.', 'error')
    } else {
      setPublishConfirm(true)
    }
  }

  const contextTitle = exam.examinable?.title ?? exam.training?.title ?? exam.course?.title ?? (exam.examinable_type ? `${exam.examinable_type} #${exam.examinable_id}` : null)
  const contextKind = exam.examinable_type === 'course' || exam.course_id ? 'Course' : 'Training'
  // Only the exam's owner (or an Admin) belongs here; when the payload does not
  // name an owner the server has already decided who sees what.
  const ownerId = exam.examinable?.trainer_id ?? exam.training?.trainer_id ?? exam.course?.trainer_id
  const forbidden = exam.id && !isAdmin && exam.created_by && exam.created_by !== user?.id && (ownerId === undefined || ownerId !== user?.id)

  if (isError) {
    return (
      <Wrapper>
        <div className="mx-auto max-w-md rounded-xl border border-red-200 bg-white p-10 text-center shadow-sm" role="alert">
          <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
          <h1 className="mt-3 text-lg font-bold text-slate-900">Could not load the exam</h1>
          <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
          <div className="mt-5 flex justify-center gap-2">
            <button type="button" onClick={() => refetch()} className="rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
            <Link to="/training" className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Back</Link>
          </div>
        </div>
      </Wrapper>
    )
  }

  return (
    <Wrapper>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Exam builder</p>
            <h1 className="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
              {exam.title || 'Exam'}
              {isLoading ? null : (
                <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${exam.is_published ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-600'}`}>
                  {exam.is_published ? 'Published' : 'Draft'}
                </span>
              )}
            </h1>
            <p className="mt-1 text-sm text-slate-500">
              {contextKind}{contextTitle ? `: ${contextTitle}` : ''} · Pass at {exam.passing_percent ?? '—'}%
              {exam.max_attempts ? ` · ${exam.max_attempts} ${exam.max_attempts === 1 ? 'attempt' : 'attempts'}` : ' · unlimited attempts'}
              {exam.time_limit_minutes ? ` · ${exam.time_limit_minutes} min limit` : ''}
              {exam.shuffle_questions ? ' · shuffled' : ''}
            </p>
            {(exam.available_from || exam.available_until) && (
              <p className="mt-0.5 text-xs text-slate-500">
                <i className="fa-regular fa-calendar mr-1" aria-hidden="true" />
                Open {formatWindowDate(exam.available_from) || 'now'} – {formatWindowDate(exam.available_until) || 'no end'}
              </p>
            )}
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {!exam.archived_at && (
              <>
                <button
                  type="button"
                  onClick={() => { setForm(examFormFrom(exam)); setFormError(''); setEditing(true) }}
                  className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />Edit settings
                </button>
                <button
                  type="button"
                  onClick={togglePublish}
                  className={`inline-flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold ${exam.is_published ? 'border border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100' : 'bg-emerald-600 text-white hover:bg-emerald-700'}`}
                >
                  <i className={`fa-solid ${exam.is_published ? 'fa-eye-slash' : 'fa-globe'}`} aria-hidden="true" />
                  {exam.is_published ? 'Unpublish' : 'Publish'}
                </button>
                <button
                  type="button"
                  onClick={() => setArchiveConfirm(true)}
                  className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                >
                  <i className="fa-solid fa-box-archive" aria-hidden="true" />Archive
                </button>
              </>
            )}
            {exam.archived_at && (
              <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
              </span>
            )}
          </div>
        </header>

        {forbidden && (
          <div role="alert" className="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm font-medium text-amber-800">
            <i className="fa-solid fa-lock" aria-hidden="true" />
            Only the trainer who owns this {contextKind.toLowerCase()} — or an Admin — can change this exam.
          </div>
        )}

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        <div className="flex items-center gap-4 border-b border-slate-200">
          {tabs.map((tab) => (
            <button
              key={tab.key}
              type="button"
              onClick={() => setActiveTab(tab.key)}
              className={`inline-flex items-center gap-2 border-b-2 pb-2 text-sm font-semibold transition-colors ${activeTab === tab.key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-700'}`}
            >
              <i className={`fa-solid ${tab.icon}`} aria-hidden="true" />
              {tab.label}
            </button>
          ))}
        </div>

        {isLoading ? (
          <div className="space-y-3">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-20 animate-pulse rounded-xl border border-slate-200 bg-white" />)}</div>
        ) : activeTab === 'questions' ? (
          <section aria-label="Question editor" className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <p className="text-xs text-slate-500">
                {questions.length} {questions.length === 1 ? 'question' : 'questions'} · total {questions.reduce((total, q) => total + (q.points ?? 1), 0)} points
                {!exam.is_published && questions.length === 0 && ' — the exam needs at least one question before it can be published.'}
              </p>
              {!exam.archived_at && (
                <div className="flex items-center gap-2">
                  <button type="button" onClick={() => setGenerating(true)} className="inline-flex items-center gap-2 rounded-lg border border-brand-blue bg-blue-50 px-3 py-2 text-xs font-semibold text-brand-blue hover:bg-blue-100">
                    <i className="fa-solid fa-wand-magic-sparkles" aria-hidden="true" />Generate with AI
                  </button>
                  <button type="button" onClick={() => openQuestion()} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">
                    <i className="fa-solid fa-plus" aria-hidden="true" />Add question
                  </button>
                </div>
              )}
            </div>

            {questions.length === 0 ? (
              <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <i className="fa-solid fa-list-ol text-2xl text-slate-300" aria-hidden="true" />
                <p className="mt-2 text-sm font-semibold text-slate-700">No questions yet</p>
                <p className="mt-1 text-xs text-slate-500">Add the first one — multiple choice, multi-select, true/false or short answer.</p>
              </div>
            ) : (
              <ol className="space-y-3">
                {questions.map((question, index) => (
                  <li key={question.id} className="rounded-xl border border-slate-200 bg-white p-4">
                    <div className="flex items-start gap-3">
                      <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600">{index + 1}</span>
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-semibold text-slate-900">{question.prompt}</p>
                        <p className="mt-0.5 text-xs text-slate-500">
                          {questionTypeLabel(question.type)} · {question.points ?? 1} {(question.points ?? 1) === 1 ? 'point' : 'points'}
                          {(question.options?.length ?? 0) > 0 && ` · ${question.options.length} options`}
                        </p>
                      </div>
                      <div className="flex shrink-0 items-center gap-1">
                        <button type="button" onClick={() => move(question, -1)} disabled={index === 0 || reorder.isPending} aria-label={`Move question ${index + 1} up`} title="Move up" className={`${iconButtonClass} disabled:opacity-40`}>
                          <i className="fa-solid fa-arrow-up" aria-hidden="true" />
                        </button>
                        <button type="button" onClick={() => move(question, 1)} disabled={index === questions.length - 1 || reorder.isPending} aria-label={`Move question ${index + 1} down`} title="Move down" className={`${iconButtonClass} disabled:opacity-40`}>
                          <i className="fa-solid fa-arrow-down" aria-hidden="true" />
                        </button>
                        {!exam.archived_at && (
                          <>
                            <button type="button" onClick={() => openQuestion(question)} aria-label={`Edit question ${index + 1}`} title="Edit question" className={`${iconButtonClass} text-brand-blue hover:bg-blue-50`}>
                              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                            </button>
                            <button type="button" onClick={() => setDeleteQuestionTarget(question)} aria-label={`Delete question ${index + 1}`} title="Delete question" className={iconButtonClass}>
                              <i className="fa-solid fa-trash" aria-hidden="true" />
                            </button>
                          </>
                        )}
                      </div>
                    </div>
                  </li>
                ))}
              </ol>
            )}
          </section>
        ) : activeTab === 'preview' ? (
          questions.length === 0 ? (
            <p className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">Nothing to preview — add questions first.</p>
          ) : (
            <ExamPreview questions={questions} />
          )
        ) : activeTab === 'results' ? (
          <ExamResults examId={examId} />
        ) : (
          <ExamGrading examId={examId} />
        )}
      </div>

      <Modal isOpen={editing} onClose={() => setEditing(false)} title="Exam settings">
        <ExamForm
          form={form}
          setForm={setForm}
          formError={formError}
          editing={exam}
          isPending={saveExam.isPending}
          onSubmit={submitExam}
          onCancel={() => setEditing(false)}
          examinableType={exam.examinable_type === 'App\\Models\\Course' || exam.examinable_type === 'course' ? 'course' : 'training'}
        />
      </Modal>

      <Modal isOpen={questionModal} onClose={closeQuestion} title={editingQuestion ? 'Edit question' : 'Add question'}>
        <QuestionForm
          form={questionForm}
          setForm={setQuestionForm}
          formError={questionError}
          editing={editingQuestion}
          isPending={saveQuestion.isPending}
          onSubmit={submitQuestion}
          onCancel={closeQuestion}
        />
      </Modal>

      <Modal isOpen={generating} onClose={() => !generateQuestions.isPending && setGenerating(false)} title="Generate questions with AI">
        <div className="space-y-4">
          <p className="text-sm text-slate-600">
            Drafts new questions from <span className="font-semibold">{contextTitle || exam.title}</span>'s topic and appends them to this exam — nothing is replaced, review them in the list.
          </p>
          <div>
            <label htmlFor="generate-questions-count" className="text-xs font-semibold text-slate-700">Questions</label>
            <select id="generate-questions-count" value={generateCount} onChange={(event) => setGenerateCount(Number(event.target.value))} className="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-brand-blue focus:ring-2 focus:ring-blue-100">
              {[3, 5, 10].map((count) => <option key={count} value={count}>{count} questions</option>)}
            </select>
          </div>
          <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button type="button" onClick={() => setGenerating(false)} disabled={generateQuestions.isPending} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">Cancel</button>
            <button type="button" onClick={() => generateQuestions.mutate()} disabled={generateQuestions.isPending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60">
              <i className={`fa-solid ${generateQuestions.isPending ? 'fa-circle-notch fa-spin' : 'fa-wand-magic-sparkles'}`} aria-hidden="true" />
              {generateQuestions.isPending ? 'Generating...' : 'Generate questions'}
            </button>
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        isOpen={deleteQuestionTarget !== null}
        onClose={() => setDeleteQuestionTarget(null)}
        onConfirm={() => deleteQuestion.mutate(deleteQuestionTarget.id)}
        title="Delete question"
        message={`Delete "${(deleteQuestionTarget?.prompt || '').slice(0, 80)}"? This cannot be undone.`}
        confirmLabel="Delete"
        cancelLabel="Cancel"
        variant="danger"
      />

      <ConfirmDialog
        isOpen={publishConfirm}
        onClose={() => setPublishConfirm(false)}
        onConfirm={() => saveExam.mutate({ ...examPayload(examFormFrom(exam)), is_published: true })}
        title="Publish exam"
        message={`Publish "${exam.title}"? Eligible employees can take it right away.`}
        confirmLabel="Publish"
        cancelLabel="Cancel"
        variant="primary"
      />

      <ConfirmDialog
        isOpen={archiveConfirm}
        onClose={() => setArchiveConfirm(false)}
        onConfirm={(reason) => archiveExam.mutate(reason)}
        title="Archive exam"
        message={`Archive "${exam.title}"? Employees can no longer take it. You can restore it later.`}
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />
    </Wrapper>
  )
}
