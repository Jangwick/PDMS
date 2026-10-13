import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import TrainingCard from '../components/training/TrainingCard'
import TrainingSessions from '../components/training/TrainingSessions'
import TrainingForm from '../components/training/TrainingForm'
import SessionForm from '../components/training/SessionForm'
import AttendanceForm from '../components/training/AttendanceForm'
import TrainersPanel from '../components/trainer/TrainersPanel'

import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { toDateTimeLocal } from '../lib/trainings'

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

function SummaryCard({ label, value, icon, tone, loading }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex items-center justify-between gap-3">
        <div>
          <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>
          {loading ? <div className="mt-2 h-7 w-12 animate-pulse rounded bg-slate-100" /> : <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>}
        </div>
        <span className={`flex h-10 w-10 items-center justify-center rounded-lg ${tone}`}>
          <i className={`fa-solid ${icon}`} aria-hidden="true" />
        </span>
      </div>
    </article>
  )
}

const initialTrainingForm = {
  title: '',
  description: '',
  trainer: '',
  trainer_id: '',
  course_id: '',
  competency_id: '',
  location: '',
  is_mandatory: false,
}

const initialSessionForm = {
  start_time: '',
  end_time: '',
  capacity: '',
  status: 'scheduled',
}

const initialAttendanceForm = {
  employee_id: '',
  status: '',
  notes: '',
}

export default function Training() {
  const queryClient = useQueryClient()
  const { user, roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))

  const [activeTab, setActiveTab] = useState('trainings')
  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [mandatoryFilter, setMandatoryFilter] = useState('')

  const [trainingModal, setTrainingModal] = useState(false)
  const [sessionModal, setSessionModal] = useState(false)
  const [attendanceModal, setAttendanceModal] = useState(false)
  const [viewTrainingId, setViewTrainingId] = useState(null)

  const [editingTrainingId, setEditingTrainingId] = useState(null)
  const [editingSessionId, setEditingSessionId] = useState(null)
  const [selectedTrainingId, setSelectedTrainingId] = useState(null)
  const [selectedSessionId, setSelectedSessionId] = useState(null)

  const [trainingForm, setTrainingForm] = useState(initialTrainingForm)
  const [sessionForm, setSessionForm] = useState(initialSessionForm)
  const [attendanceForm, setAttendanceForm] = useState(initialAttendanceForm)

  const [trainingError, setTrainingError] = useState('')
  const [sessionError, setSessionError] = useState('')
  const [attendanceError, setAttendanceError] = useState('')

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [archived, setArchived] = useState('0')


  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  useEffect(() => { setPage(1) }, [mandatoryFilter])

  const params = useMemo(() => {
    const query = new URLSearchParams({ page: String(page), archived })
    if (search) query.set('search', search)
    if (mandatoryFilter !== '') query.set('is_mandatory', mandatoryFilter)
    return query.toString()
  }, [page, search, mandatoryFilter, archived])

  const {
    data: trainings,
    isLoading,
    isFetching,
    isError,
    error,
    refetch,
  } = useQuery({
    queryKey: ['trainings', page, search, { is_mandatory: mandatoryFilter }, archived],
    queryFn: async () => (await api.get(`/trainings?${params}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: employeeSelect } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  // Active trainer accounts feed the "Trainer (account)" select — Admin only.
  const { data: trainerSelect } = useQuery({
    queryKey: ['trainer-options'],
    queryFn: async () => (await api.get('/trainers?archived=0&per_page=100')).data,
    enabled: canManage,
  })

  // Active competencies feed the "Develops competency" select — what review
  // recommendations match on before falling back to keyword search.
  const { data: competencySelect } = useQuery({
    queryKey: ['competency-options'],
    queryFn: async () => (await api.get('/competencies?archived=0&per_page=100')).data,
    enabled: canManage,
  })

  // Shares the list's key prefix, so refresh() also reloads it when attendance or a session changes.
  const { data: myCertificates = [] } = useQuery({
    queryKey: ['trainings', 'my-certificates'],
    queryFn: async () => (await api.get('/training-certificates')).data,
    staleTime: 0,
  })

  const employeeList = asList(employeeSelect)
  // The select needs the profile's user, which is who trainings.trainer_id points at.
  const trainerOptions = asList(trainerSelect).map((profile) => ({
    id: profile.user_id ?? profile.user?.id,
    name: profile.user?.name || 'Trainer',
  }))
  const competencyOptions = asList(competencySelect)
  const trainingList = asList(trainings)
  // Looked up from the live list so the open modal follows attendance and session changes.
  const viewedTraining = trainingList.find((training) => training.id === viewTrainingId)
  const summary = trainings?.summary || {}

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['trainings'] })

  const resetTrainingForm = () => {
    setTrainingForm(initialTrainingForm)
    setTrainingError('')
    setEditingTrainingId(null)
    setTrainingModal(false)
  }

  const resetSessionForm = () => {
    setSessionForm(initialSessionForm)
    setSessionError('')
    setEditingSessionId(null)
    setSelectedTrainingId(null)
    setSessionModal(false)
  }

  const resetAttendanceForm = () => {
    setAttendanceForm(initialAttendanceForm)
    setAttendanceError('')
    setSelectedSessionId(null)
    setAttendanceModal(false)
  }

  const createTraining = useMutation({
    mutationFn: (payload) => api.post('/trainings', payload),
    onSuccess: () => { refresh(); resetTrainingForm(); showNotice('Training created successfully.') },
    onError: (err) => setTrainingError(apiError(err, 'Failed to create training.')),
  })

  const updateTraining = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/trainings/${id}`, payload),
    onSuccess: () => { refresh(); resetTrainingForm(); showNotice('Training updated successfully.') },
    onError: (err) => setTrainingError(apiError(err, 'Failed to update training.')),
  })

  const archiveTraining = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/trainings/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); showNotice('Training archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive training.'), 'error'),
  })

  const restoreTraining = useMutation({
    mutationFn: (id) => api.post(`/trainings/${id}/restore`),
    onSuccess: () => { refresh(); showNotice('Training restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore training.'), 'error'),
  })

  const createSession = useMutation({
    mutationFn: ({ trainingId, payload }) => api.post(`/trainings/${trainingId}/sessions`, payload),
    onSuccess: () => { refresh(); resetSessionForm(); showNotice('Session created successfully.') },
    onError: (err) => setSessionError(apiError(err, 'Failed to create session.')),
  })

  const updateSession = useMutation({
    mutationFn: ({ trainingId, sessionId, payload }) => api.put(`/trainings/${trainingId}/sessions/${sessionId}`, payload),
    onSuccess: () => { refresh(); resetSessionForm(); showNotice('Session updated successfully.') },
    onError: (err) => setSessionError(apiError(err, 'Failed to update session.')),
  })

  const archiveSession = useMutation({
    mutationFn: ({ trainingId, sessionId, reason }) => api.post(`/trainings/${trainingId}/sessions/${sessionId}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); showNotice('Session archived. You can restore it later.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive session.'), 'error'),
  })

  const restoreSession = useMutation({
    mutationFn: ({ trainingId, sessionId }) => api.post(`/trainings/${trainingId}/sessions/${sessionId}/restore`),
    onSuccess: () => { refresh(); showNotice('Session restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore session.'), 'error'),
  })

  const markAttendance = useMutation({
    mutationFn: ({ sessionId, payload }) => api.post(`/training-sessions/${sessionId}/attendance`, payload),
    onSuccess: () => { refresh(); resetAttendanceForm(); showNotice('Attendance marked successfully.') },
    onError: (err) => setAttendanceError(apiError(err, 'Failed to mark attendance.')),
  })

  const grantCertificate = useMutation({
    mutationFn: (attendanceId) => api.post(`/training-attendance/${attendanceId}/certificate`),
    onSuccess: () => { refresh(); showNotice('Certificate granted.') },
    onError: (err) => showNotice(apiError(err, 'Failed to grant the certificate.'), 'error'),
  })

  const revokeCertificate = useMutation({
    mutationFn: (attendanceId) => api.delete(`/training-attendance/${attendanceId}/certificate`),
    onSuccess: () => { refresh(); showNotice('Certificate revoked.') },
    onError: (err) => showNotice(apiError(err, 'Failed to revoke the certificate.'), 'error'),
  })

  const certificateBusyId = grantCertificate.isPending ? grantCertificate.variables : revokeCertificate.isPending ? revokeCertificate.variables : null

  const startTrainingEdit = (training) => {
    setTrainingForm({
      title: training.title,
      description: training.description || '',
      trainer: training.trainer || '',
      trainer_id: training.trainer_id || '',
      course_id: training.course_id || '',
      competency_id: training.competency_id || '',
      location: training.location || '',
      is_mandatory: training.is_mandatory,
    })
    setEditingTrainingId(training.id)
    setTrainingError('')
    setTrainingModal(true)
  }

  const startSessionEdit = (training, session) => {
    setSessionForm({
      start_time: toDateTimeLocal(session.start_time),
      end_time: toDateTimeLocal(session.end_time),
      capacity: session.capacity || '',
      status: session.status || 'scheduled',
    })
    setEditingSessionId(session.id)
    setSelectedTrainingId(training.id)
    setSessionError('')
    setSessionModal(true)
  }

  const submitTraining = (event) => {
    event.preventDefault()
    setTrainingError('')
    const payload = { ...trainingForm, trainer_id: trainingForm.trainer_id ? Number(trainingForm.trainer_id) : null, course_id: trainingForm.course_id ? Number(trainingForm.course_id) : null, competency_id: trainingForm.competency_id ? Number(trainingForm.competency_id) : null }
    if (editingTrainingId) updateTraining.mutate({ id: editingTrainingId, payload })
    else createTraining.mutate(payload)
  }

  const submitSession = (event) => {
    event.preventDefault()
    setSessionError('')
    // The form holds local clock time. Sending the exact instant keeps 9:00 AM at 9:00 AM
    // when it is read back, and lets the server know precisely when the session ends.
    const instant = (value) => (value ? new Date(value).toISOString() : value)
    const payload = {
      ...sessionForm,
      start_time: instant(sessionForm.start_time),
      end_time: instant(sessionForm.end_time),
      capacity: sessionForm.capacity ? Number(sessionForm.capacity) : null,
    }
    if (editingSessionId) updateSession.mutate({ trainingId: selectedTrainingId, sessionId: editingSessionId, payload })
    else createSession.mutate({ trainingId: selectedTrainingId, payload })
  }

  const submitAttendance = (event) => {
    event.preventDefault()
    setAttendanceError('')
    markAttendance.mutate({
      sessionId: selectedSessionId,
      payload: {
        employee_id: Number(attendanceForm.employee_id),
        status: attendanceForm.status,
        notes: attendanceForm.notes || null,
      },
    })
  }

  const handleAddSession = (training) => {
    resetSessionForm()
    setSelectedTrainingId(training.id)
    setSessionModal(true)
  }

  const handleAddAttendance = (session) => {
    resetAttendanceForm()
    setSelectedSessionId(session.id)
    setAttendanceModal(true)
  }

  const handleDeleteTraining = (training) => setDeleteTarget({ type: 'training', id: training.id, name: training.title })
  const handleDeleteSession = (training, session) =>
    setDeleteTarget({ type: 'session', trainingId: training.id, id: session.id, name: session.start_time })

  const handleRestoreTraining = (training) => setRestoreTarget({ type: 'training', id: training.id, name: training.title })
  const handleRestoreSession = (training, session) =>
    setRestoreTarget({ type: 'session', trainingId: training.id, id: session.id, name: session.start_time })

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'training') archiveTraining.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'session') archiveSession.mutate({ trainingId: deleteTarget.trainingId, sessionId: deleteTarget.id, reason })
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    if (restoreTarget.type === 'training') restoreTraining.mutate(restoreTarget.id)
    else if (restoreTarget.type === 'session') restoreSession.mutate({ trainingId: restoreTarget.trainingId, sessionId: restoreTarget.id })
    setRestoreTarget(null)
  }

  const clearFilters = () => {
    setSearchInput('')
    setSearch('')
    setMandatoryFilter('')
    setPage(1)
  }

  const summaryCards = [
    { label: 'Total trainings', value: summary.total ?? 0, icon: 'fa-clipboard-list', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Mandatory', value: summary.mandatory ?? 0, icon: 'fa-circle-exclamation', tone: 'bg-red-50 text-red-700' },
    { label: 'Optional', value: summary.optional ?? 0, icon: 'fa-circle', tone: 'bg-slate-50 text-slate-600' },
    { label: 'Total sessions', value: summary.sessions_total ?? 0, icon: 'fa-calendar-check', tone: 'bg-blue-50 text-blue-700' },
  ]

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Learning</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{canManage ? 'Training Management' : 'Trainings'}</h1>
            <p className="mt-1 text-sm text-slate-500">{canManage ? 'Manage training programs, scheduled sessions, and attendance.' : 'Your trainings, sessions, and attendance.'}</p>
          </div>
          {canManage && activeTab === 'trainings' && (
            <button
              type="button"
              onClick={() => { resetTrainingForm(); setTrainingModal(true) }}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              Create training
            </button>
          )}
        </header>

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        {canManage && (
          <div className="flex items-center gap-4 border-b border-slate-200">
            {[['trainings', 'Trainings'], ['trainers', 'Trainers']].map(([key, label]) => (
              <button
                key={key}
                type="button"
                onClick={() => setActiveTab(key)}
                className={`border-b-2 pb-2 text-sm font-semibold transition-colors ${
                  activeTab === key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-700'
                }`}
              >
                {label}
              </button>
            ))}
          </div>
        )}

        {activeTab === 'trainers' && canManage && (
          <TrainersPanel showNotice={showNotice} employees={employeeList} />
        )}

        {activeTab === 'trainings' && (
        <>
        <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Training summary">
          {summaryCards.map((card) => (
            <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={isLoading} />
          ))}
        </section>

        {myCertificates.length > 0 && (
          <section aria-labelledby="my-certificates-heading" className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
            <h2 id="my-certificates-heading" className="flex items-center gap-2 text-sm font-semibold text-emerald-900">
              <i className="fa-solid fa-award" aria-hidden="true" />My training certificates
            </h2>
            <ul className="mt-3 grid grid-cols-1 gap-2 md:grid-cols-2 xl:grid-cols-3">
              {myCertificates.map((certificate) => (
                <li key={certificate.attendance_id}>
                  <Link to={`/certificates/training/${certificate.attendance_id}`} target="_blank" rel="noreferrer" className="flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-white p-3 hover:border-emerald-400">
                    <span className="min-w-0">
                      <span className="block truncate text-sm font-semibold text-slate-900">{certificate.training_title}</span>
                      <span className="block text-xs text-slate-500">{new Date(certificate.completed_at).toLocaleDateString()} · {certificate.certificate_number}</span>
                    </span>
                    <span className="inline-flex shrink-0 items-center gap-1.5 text-xs font-semibold text-emerald-700">
                      View<i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" />
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section aria-labelledby="training-list-heading">
          <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
              <h2 id="training-list-heading" className="text-base font-semibold text-slate-900">Training portfolio</h2>
              <p className="mt-0.5 text-xs text-slate-500">{trainings?.total ?? 0} matching trainings</p>
            </div>
            <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_auto]">
              <label className="relative">
                <span className="sr-only">Search trainings</span>
                <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                <input
                  type="search"
                  value={searchInput}
                  onChange={(event) => setSearchInput(event.target.value)}
                  placeholder="Search trainings"
                  className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </label>
              <select
                aria-label="Filter by mandatory"
                value={mandatoryFilter}
                onChange={(event) => setMandatoryFilter(event.target.value)}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All trainings</option>
                <option value="1">Mandatory</option>
                <option value="0">Optional</option>
              </select>
              <button
                type="button"
                onClick={clearFilters}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear
              </button>
            </div>
            </div>
            <div className="mt-4 max-w-sm"><ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="Training archive filter" /></div>
          </div>

          {isError ? (
            <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
              <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-900">Could not load trainings</h3>
              <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
              <button type="button" onClick={refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
            </div>
          ) : isLoading ? (
            <div className="grid grid-cols-1 gap-4" aria-label="Loading trainings">
              {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-40 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
            </div>
          ) : trainingList.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
              <i className="fa-solid fa-clipboard-list text-3xl text-slate-300" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-800">No trainings found</h3>
              <p className="mt-1 text-sm text-slate-500">Create one or adjust the current filters.</p>
            </div>
          ) : (
            <div className="space-y-4">
              {trainingList.map((training) => (
                <TrainingCard
                  key={training.id}
                  training={training}
                  canManage={canManage}
                  onView={(item) => setViewTrainingId(item.id)}
                  onEdit={startTrainingEdit}
                  onDelete={handleDeleteTraining}
                  onRestore={handleRestoreTraining}
                  onAddSession={handleAddSession}
                />
              ))}
            </div>
          )}
          {isFetching && !isLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing trainings...</p>}
          <div className="mt-4">
            <Pagination
              currentPage={trainings?.current_page || 1}
              lastPage={trainings?.last_page || 1}
              total={trainings?.total || 0}
              from={trainings?.from || 0}
              to={trainings?.to || 0}
              onPageChange={setPage}
            />
          </div>
        </section>
        </>
        )}
      </div>

      {/* Rendered before the forms so that a form opened from inside it sits on top. */}
      <Modal isOpen={!!viewedTraining} onClose={() => setViewTrainingId(null)} title={`${viewedTraining?.title || 'Training'}: sessions and attendees`}>
        {viewedTraining && (
          <TrainingSessions
            training={viewedTraining}
            canManage={canManage}
            canAttend={canManage || viewedTraining.trainer_id === user?.id}
            canManageExams={canManage || viewedTraining.trainer_id === user?.id}
            showNotice={showNotice}
            notice={notice}
            onAddSession={handleAddSession}
            onEditSession={startSessionEdit}
            onDeleteSession={handleDeleteSession}
            onRestoreSession={handleRestoreSession}
            onAddAttendance={handleAddAttendance}
            onGrantCertificate={(attendance) => grantCertificate.mutate(attendance.id)}
            onRevokeCertificate={(attendance) => revokeCertificate.mutate(attendance.id)}
            certificateBusyId={certificateBusyId}
          />
        )}
      </Modal>

      <Modal isOpen={trainingModal} onClose={resetTrainingForm} title={editingTrainingId ? 'Edit training' : 'Create training'}>
        <TrainingForm
          form={trainingForm}
          setForm={setTrainingForm}
          formError={trainingError}
          editingId={editingTrainingId}
          isPending={createTraining.isPending || updateTraining.isPending}
          onSubmit={submitTraining}
          onCancel={resetTrainingForm}
          trainerOptions={canManage ? trainerOptions : null}
          competencyOptions={canManage ? competencyOptions : null}
        />
      </Modal>

      <Modal isOpen={sessionModal} onClose={resetSessionForm} title={editingSessionId ? 'Edit session' : 'Create session'}>
        <SessionForm
          form={sessionForm}
          setForm={setSessionForm}
          formError={sessionError}
          editingId={editingSessionId}
          isPending={createSession.isPending || updateSession.isPending}
          onSubmit={submitSession}
          onCancel={resetSessionForm}
        />
      </Modal>

      <Modal isOpen={attendanceModal} onClose={resetAttendanceForm} title="Mark attendance">
        <AttendanceForm
          form={attendanceForm}
          setForm={setAttendanceForm}
          formError={attendanceError}
          isPending={markAttendance.isPending}
          employees={employeeList}
          onSubmit={submitAttendance}
          onCancel={resetAttendanceForm}
        />
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title={deleteTarget?.type === 'training' ? 'Archive training' : 'Archive session'}
        message={
          deleteTarget?.type === 'training'
            ? `Archive "${deleteTarget?.name || ''}"? You can restore it later from the Archived view.`
            : 'Archive this session? You can restore it later.'
        }
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />

      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        title={restoreTarget?.type === 'training' ? 'Restore training' : 'Restore session'}
        message={
          restoreTarget?.type === 'training'
            ? `Restore "${restoreTarget?.name || ''}"? It returns to the active list.`
            : 'Restore this session?'
        }
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </MainLayout>
  )
}
