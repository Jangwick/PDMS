import { useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import ExamBuilder from '../../pages/ExamBuilder'
import ConfirmDialog from '../ui/ConfirmDialog'
import ArchiveTabs from '../ui/ArchiveTabs'
import Pagination from '../ui/Pagination'
import ExamForm from './ExamForm'
import { api } from '../../lib/api'
import { apiError, asList, examFormFrom, examPayload, formatWindowDate, initialExamForm } from '../../lib/exams'

const iconButtonClass = 'flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300'

// The "Exams" pop-up on a training or a course: its exams with status, and the
// way into the builder. Admin and the owner-trainer manage them here.
export default function ExamPanel({ examinableType, examinable, showNotice }) {
  const queryClient = useQueryClient()
  const [builderExamId, setBuilderExamId] = useState(null) // big-modal builder
  const [page, setPage] = useState(1)
  const [archived, setArchived] = useState('0')
  const [editing, setEditing] = useState(null) // 'create' | exam object
  const [form, setForm] = useState(initialExamForm)
  const [formError, setFormError] = useState('')
  const [archiveTarget, setArchiveTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [generating, setGenerating] = useState(false) // AI dialog open
  const [generateCount, setGenerateCount] = useState(10)
  const [notice, setNotice] = useState(null)

  const contextKey = examinableType === 'course' ? 'course_id' : 'training_id'

  const queryParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(page), archived })
    params.set(contextKey, String(examinable.id))
    return params.toString()
  }, [page, archived, contextKey, examinable.id])

  const { data: examsPage, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['exams', examinableType, examinable.id, page, archived],
    queryFn: async () => (await api.get(`/exams?${queryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const examList = asList(examsPage)
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['exams'] })
  const say = showNotice || ((message, type = 'success') => setNotice({ message, type }))

  const closeForm = () => {
    setEditing(null)
    setForm(initialExamForm)
    setFormError('')
  }

  const saveExam = useMutation({
    mutationFn: ({ id, payload }) => (id ? api.put(`/exams/${id}`, payload) : api.post('/exams', payload)),
    onSuccess: (response, { id }) => {
      refresh()
      const exam = response?.data?.data || response?.data || {}
      closeForm()
      if (id) {
        say('Exam updated.')
      } else {
        say('Exam created — add its questions in the builder.')
        if (exam.id) setBuilderExamId(exam.id)
      }
    },
    onError: (err) => setFormError(apiError(err, 'Could not save the exam.')),
  })

  // Trainings only: drafts a full exam with questions from the training's own
  // details, saved unpublished so the manager reviews it in the builder first.
  const generateExam = useMutation({
    mutationFn: () => api.post('/exams/generate', { examinable_id: examinable.id, questions: generateCount }),
    onSuccess: (response) => {
      refresh()
      setGenerating(false)
      say('Draft generated — review the questions before publishing.')
      const exam = response?.data || {}
      if (exam.id) setBuilderExamId(exam.id)
    },
    onError: (err) => { setGenerating(false); say(apiError(err, 'Could not generate the exam. Try again.'), 'error') },
  })

  const archiveExam = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/exams/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); say('Exam archived. You can restore it from the Archived view.') },
    onError: (err) => say(apiError(err, 'Could not archive the exam.'), 'error'),
  })

  const restoreExam = useMutation({
    mutationFn: (id) => api.post(`/exams/${id}/restore`),
    onSuccess: () => { refresh(); say('Exam restored.') },
    onError: (err) => say(apiError(err, 'Could not restore the exam.'), 'error'),
  })

  const openCreate = () => {
    setForm(initialExamForm)
    setFormError('')
    setEditing('create')
  }

  const openEdit = (exam) => {
    setForm(examFormFrom(exam))
    setFormError('')
    setEditing(exam)
  }

  const handleSubmit = (event) => {
    event.preventDefault()
    setFormError('')
    const payload = examPayload(form)
    if (editing === 'create') {
      saveExam.mutate({ id: null, payload: { ...payload, examinable_type: examinableType, examinable_id: examinable.id } })
    } else {
      saveExam.mutate({ id: editing.id, payload })
    }
  }

  return (
    <div className="space-y-4">
      {notice && (
        <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
          <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
          {notice.message}
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="max-w-[10rem] flex-1 sm:max-w-xs"><ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="Exam archive filter" /></div>
        <div className="flex items-center gap-2">
          {examinableType === 'training' && (
            <button type="button" onClick={() => setGenerating(true)} className="inline-flex items-center gap-2 rounded-lg border border-brand-blue bg-blue-50 px-3 py-2 text-xs font-semibold text-brand-blue hover:bg-blue-100">
              <i className="fa-solid fa-wand-magic-sparkles" aria-hidden="true" />Generate with AI
            </button>
          )}
          <button type="button" onClick={openCreate} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">
            <i className="fa-solid fa-plus" aria-hidden="true" />New exam
          </button>
        </div>
      </div>

      {isError ? (
        <div className="rounded-xl border border-red-200 p-6 text-center">
          <i className="fa-solid fa-triangle-exclamation text-xl text-red-500" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-800">Could not load the exams</p>
          <p className="mt-1 text-xs text-slate-500">{apiError(error, 'Please try again.')}</p>
          <button type="button" onClick={refetch} className="mt-3 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700">Try again</button>
        </div>
      ) : isLoading ? (
        <div className="space-y-2">{Array.from({ length: 2 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-xl bg-slate-100" />)}</div>
      ) : examList.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-file-circle-question text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No exams yet</p>
          <p className="mt-1 text-xs text-slate-500">Create one to check what trainees learned.</p>
        </div>
      ) : (
        <ul className="space-y-3">
          {examList.map((exam) => {
            const questionCount = exam.questions_count ?? exam.questions?.length
            return (
              <li key={exam.id} className="rounded-xl border border-slate-200 p-4">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                  <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                      <p className="truncate text-sm font-semibold text-slate-900">{exam.title}</p>
                      <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${exam.is_published ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-600'}`}>
                        {exam.is_published ? 'Published' : 'Draft'}
                      </span>
                      {exam.archived_at && (
                        <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                          <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                        </span>
                      )}
                    </div>
                    <p className="mt-1 text-xs text-slate-500">
                      {questionCount !== undefined && `${questionCount} ${questionCount === 1 ? 'question' : 'questions'} · `}
                      Pass at {exam.passing_percent ?? '—'}%
                      {exam.max_attempts ? ` · ${exam.max_attempts} ${exam.max_attempts === 1 ? 'attempt' : 'attempts'}` : ' · unlimited attempts'}
                      {exam.time_limit_minutes ? ` · ${exam.time_limit_minutes} min` : ''}
                    </p>
                    {(exam.available_from || exam.available_until) && (
                      <p className="mt-0.5 text-xs text-slate-500">
                        <i className="fa-regular fa-calendar mr-1" aria-hidden="true" />
                        {formatWindowDate(exam.available_from) || 'Any time'} – {formatWindowDate(exam.available_until) || 'no end'}
                      </p>
                    )}
                  </div>
                  <div className="flex shrink-0 items-center gap-1">
                    <button
                      type="button"
                      onClick={() => setBuilderExamId(exam.id)}
                      className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                      <i className="fa-solid fa-screwdriver-wrench" aria-hidden="true" />Builder
                    </button>
                    {!exam.archived_at && (
                      <>
                        <button type="button" onClick={() => openEdit(exam)} aria-label={`Edit ${exam.title}`} title="Edit settings" className={`${iconButtonClass} text-brand-blue hover:bg-blue-50`}>
                          <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                        </button>
                        <button type="button" onClick={() => setArchiveTarget(exam)} aria-label={`Archive ${exam.title}`} title="Archive exam" className={iconButtonClass}>
                          <i className="fa-solid fa-box-archive" aria-hidden="true" />
                        </button>
                      </>
                    )}
                    {exam.archived_at && (
                      <button type="button" onClick={() => setRestoreTarget(exam)} aria-label={`Restore ${exam.title}`} title="Restore exam" className={iconButtonClass}>
                        <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                      </button>
                    )}
                  </div>
                </div>
              </li>
            )
          })}
        </ul>
      )}
      {isFetching && !isLoading && <p className="text-xs font-medium text-slate-400">Refreshing exams...</p>}
      <Pagination
        currentPage={examsPage?.current_page || 1}
        lastPage={examsPage?.last_page || 1}
        total={examsPage?.total || 0}
        from={examsPage?.from || 0}
        to={examsPage?.to || 0}
        onPageChange={setPage}
      />

      <Modal isOpen={editing !== null} onClose={closeForm} title={editing === 'create' ? 'Create exam' : 'Edit exam'}>
        <ExamForm
          form={form}
          setForm={setForm}
          formError={formError}
          editing={editing === 'create' ? null : editing}
          isPending={saveExam.isPending}
          onSubmit={handleSubmit}
          onCancel={closeForm}
          examinableType={examinableType}
        />
      </Modal>

      <Modal isOpen={generating} onClose={() => !generateExam.isPending && setGenerating(false)} title="Generate exam with AI">
        <div className="space-y-4">
          <p className="text-sm text-slate-600">
            Drafts questions from <span className="font-semibold">{examinable.title}</span>'s topic and sessions. Nothing is published — you review and edit the questions in the builder first.
          </p>
          <div>
            <label htmlFor="generate-count" className="text-xs font-semibold text-slate-700">Questions</label>
            <select id="generate-count" value={generateCount} onChange={(event) => setGenerateCount(Number(event.target.value))} className="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-brand-blue focus:ring-2 focus:ring-blue-100">
              {[5, 10, 15].map((count) => <option key={count} value={count}>{count} questions</option>)}
            </select>
          </div>
          <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button type="button" onClick={() => setGenerating(false)} disabled={generateExam.isPending} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">Cancel</button>
            <button type="button" onClick={() => generateExam.mutate()} disabled={generateExam.isPending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60">
              <i className={`fa-solid ${generateExam.isPending ? 'fa-circle-notch fa-spin' : 'fa-wand-magic-sparkles'}`} aria-hidden="true" />
              {generateExam.isPending ? 'Generating...' : 'Generate draft'}
            </button>
          </div>
        </div>
      </Modal>

      <ConfirmDialog
        isOpen={archiveTarget !== null}
        onClose={() => setArchiveTarget(null)}
        onConfirm={(reason) => archiveExam.mutate({ id: archiveTarget.id, reason })}
        title="Archive exam"
        message={`Archive "${archiveTarget?.title}"? Employees can no longer take it.`}
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />

      {/* The whole builder in one big modal — no page navigation. */}
      <Modal isOpen={builderExamId !== null} onClose={() => setBuilderExamId(null)} title="Exam builder" size="xl">
        {builderExamId !== null && <ExamBuilder examId={builderExamId} onClose={() => setBuilderExamId(null)} />}
      </Modal>

      <ConfirmDialog
        isOpen={restoreTarget !== null}
        onClose={() => setRestoreTarget(null)}
        onConfirm={() => restoreExam.mutate(restoreTarget.id)}
        title="Restore exam"
        message={`Restore "${restoreTarget?.title}"?`}
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </div>
  )
}
