import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Pagination from '../components/ui/Pagination'
import TrainingForm from '../components/training/TrainingForm'
import SessionForm from '../components/training/SessionForm'
import AttendanceForm from '../components/training/AttendanceForm'
import { api } from '../lib/api'

const initialTrainingForm = {
  title: '',
  description: '',
  trainer: '',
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

const sessionStatusColors = {
  scheduled: 'bg-blue-50 text-brand-blue',
  ongoing: 'bg-amber-50 text-amber-600',
  completed: 'bg-emerald-50 text-emerald-600',
  cancelled: 'bg-red-50 text-brand-red',
}

const attendanceStatusColors = {
  present: 'bg-emerald-50 text-emerald-600',
  absent: 'bg-red-50 text-brand-red',
  late: 'bg-amber-50 text-amber-600',
  excused: 'bg-slate-100 text-slate-600',
}

function formatDateTime(value) {
  if (!value) return 'TBD'
  const d = new Date(value)
  return d.toLocaleString(undefined, {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function toDateTimeLocal(value) {
  if (!value) return ''
  const d = new Date(value)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export default function Training() {
  const queryClient = useQueryClient()
  const [trainingModal, setTrainingModal] = useState(false)
  const [sessionModal, setSessionModal] = useState(false)
  const [attendanceModal, setAttendanceModal] = useState(false)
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
  const [expandedTraining, setExpandedTraining] = useState(null)
  const [expandedSession, setExpandedSession] = useState(null)
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [page, setPage] = useState(1)

  // Queries
  const { data: trainings, isLoading: trainingsLoading } = useQuery({
    queryKey: ['trainings', page],
    queryFn: async () => {
      const { data } = await api.get(`/trainings?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const { data: employees } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => {
      const { data } = await api.get('/employees?per_page=100')
      return data.data
    },
  })

  // Training mutations
  const createTraining = useMutation({
    mutationFn: (payload) => api.post('/trainings', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainings'] })
      resetTrainingForm()
    },
    onError: (err) => setTrainingError(err?.response?.data?.message || 'Failed to create training.'),
  })

  const updateTraining = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/trainings/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainings'] })
      resetTrainingForm()
    },
    onError: (err) => setTrainingError(err?.response?.data?.message || 'Failed to update training.'),
  })

  const deleteTraining = useMutation({
    mutationFn: (id) => api.delete(`/trainings/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['trainings'] }),
  })

  // Session mutations
  const createSession = useMutation({
    mutationFn: ({ trainingId, payload }) => api.post(`/trainings/${trainingId}/sessions`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainings'] })
      resetSessionForm()
    },
    onError: (err) => setSessionError(err?.response?.data?.message || 'Failed to create session.'),
  })

  const updateSession = useMutation({
    mutationFn: ({ trainingId, sessionId, payload }) =>
      api.put(`/trainings/${trainingId}/sessions/${sessionId}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainings'] })
      resetSessionForm()
    },
    onError: (err) => setSessionError(err?.response?.data?.message || 'Failed to update session.'),
  })

  const deleteSession = useMutation({
    mutationFn: ({ trainingId, sessionId }) =>
      api.delete(`/trainings/${trainingId}/sessions/${sessionId}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['trainings'] }),
  })

  // Attendance mutations
  const markAttendance = useMutation({
    mutationFn: ({ sessionId, payload }) =>
      api.post(`/training-sessions/${sessionId}/attendance`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainings'] })
      resetAttendanceForm()
    },
    onError: (err) =>
      setAttendanceError(err?.response?.data?.message || 'Failed to mark attendance.'),
  })

  // Reset functions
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

  // Edit starters
  const startTrainingEdit = (training) => {
    setTrainingForm({
      title: training.title,
      description: training.description || '',
      trainer: training.trainer || '',
      location: training.location || '',
      is_mandatory: training.is_mandatory,
    })
    setEditingTrainingId(training.id)
    setTrainingError('')
    setTrainingModal(true)
  }

  const startSessionEdit = (trainingId, session) => {
    setSessionForm({
      start_time: toDateTimeLocal(session.start_time),
      end_time: toDateTimeLocal(session.end_time),
      capacity: session.capacity || '',
      status: session.status || 'scheduled',
    })
    setEditingSessionId(session.id)
    setSelectedTrainingId(trainingId)
    setSessionError('')
    setSessionModal(true)
  }

  // Submit handlers
  const handleTrainingSubmit = (e) => {
    e.preventDefault()
    setTrainingError('')
    if (editingTrainingId) {
      updateTraining.mutate({ id: editingTrainingId, payload: trainingForm })
    } else {
      createTraining.mutate(trainingForm)
    }
  }

  const handleSessionSubmit = (e) => {
    e.preventDefault()
    setSessionError('')
    const payload = {
      ...sessionForm,
      capacity: sessionForm.capacity ? Number(sessionForm.capacity) : null,
    }
    if (editingSessionId) {
      updateSession.mutate({ trainingId: selectedTrainingId, sessionId: editingSessionId, payload })
    } else {
      createSession.mutate({ trainingId: selectedTrainingId, payload })
    }
  }

  const handleAttendanceSubmit = (e) => {
    e.preventDefault()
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

  // Delete handlers
  const handleDeleteTraining = (training) => {
    setDeleteTarget({ type: 'training', id: training.id, name: training.title })
  }

  const handleDeleteSession = (trainingId, session) => {
    setDeleteTarget({
      type: 'session',
      trainingId,
      id: session.id,
      name: formatDateTime(session.start_time),
    })
  }

  const handleConfirmDelete = () => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'training') {
      deleteTraining.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'session') {
      deleteSession.mutate({ trainingId: deleteTarget.trainingId, sessionId: deleteTarget.id })
    }
    setDeleteTarget(null)
  }

  // Add button handlers
  const handleAddTraining = () => {
    resetTrainingForm()
    setTrainingModal(true)
  }

  const handleAddSession = (trainingId) => {
    resetSessionForm()
    setSelectedTrainingId(trainingId)
    setSessionModal(true)
  }

  const handleAddAttendance = (sessionId) => {
    resetAttendanceForm()
    setSelectedSessionId(sessionId)
    setAttendanceModal(true)
  }

  const trainingsData = trainings?.data || []

  return (
    <MainLayout>
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Training Management</h1>
          <p className="text-sm text-slate-500 mt-1">
            Manage training programs, scheduled sessions, and attendance.
          </p>
        </div>
        <button
          onClick={handleAddTraining}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          Add Training
        </button>
      </div>

      {/* Training Modal */}
      <Modal
        isOpen={trainingModal}
        onClose={resetTrainingForm}
        title={editingTrainingId ? 'Edit Training' : 'Add Training'}
      >
        <TrainingForm
          form={trainingForm}
          setForm={setTrainingForm}
          formError={trainingError}
          editingId={editingTrainingId}
          isPending={createTraining.isPending || updateTraining.isPending}
          onSubmit={handleTrainingSubmit}
          onCancel={resetTrainingForm}
        />
      </Modal>

      {/* Session Modal */}
      <Modal
        isOpen={sessionModal}
        onClose={resetSessionForm}
        title={editingSessionId ? 'Edit Session' : 'Add Session'}
      >
        <SessionForm
          form={sessionForm}
          setForm={setSessionForm}
          formError={sessionError}
          editingId={editingSessionId}
          isPending={createSession.isPending || updateSession.isPending}
          onSubmit={handleSessionSubmit}
          onCancel={resetSessionForm}
        />
      </Modal>

      {/* Attendance Modal */}
      <Modal
        isOpen={attendanceModal}
        onClose={resetAttendanceForm}
        title="Mark Attendance"
      >
        <AttendanceForm
          form={attendanceForm}
          setForm={setAttendanceForm}
          formError={attendanceError}
          isPending={markAttendance.isPending}
          employees={employees}
          onSubmit={handleAttendanceSubmit}
          onCancel={resetAttendanceForm}
        />
      </Modal>

      {/* Training List */}
      <div className="space-y-4">
        {trainingsLoading ? (
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
            Loading...
          </div>
        ) : trainingsData.length === 0 ? (
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
            No trainings found.
          </div>
        ) : (
          trainingsData.map((training) => (
            <div key={training.id} className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
              <div className="p-5">
                <div className="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-3">
                  <div className="flex-1">
                    <div className="flex items-center gap-3">
                      <h3 className="text-base font-semibold text-slate-800">{training.title}</h3>
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${training.is_mandatory ? 'bg-red-50 text-brand-red' : 'bg-slate-100 text-slate-600'}`}>
                        {training.is_mandatory ? 'Mandatory' : 'Optional'}
                      </span>
                    </div>
                    <p className="text-sm text-slate-500 mt-1">{training.description || '-'}</p>
                    <div className="flex items-center gap-4 mt-2 text-xs text-slate-500">
                      <span><i className="bi bi-person mr-1"></i>{training.trainer || 'TBD'}</span>
                      <span><i className="bi bi-geo-alt mr-1"></i>{training.location || 'TBD'}</span>
                      <span><i className="bi bi-calendar mr-1"></i>{training.sessions?.length || 0} sessions</span>
                    </div>
                  </div>
                  <div className="flex items-center gap-1">
                    <button
                      onClick={() => setExpandedTraining(expandedTraining === training.id ? null : training.id)}
                      title={expandedTraining === training.id ? 'Hide sessions' : 'View sessions'}
                      aria-label={expandedTraining === training.id ? 'Hide sessions' : 'View sessions'}
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 transition-colors"
                    >
                      <i className={`bi ${expandedTraining === training.id ? 'bi-chevron-up' : 'bi-chevron-down'}`}></i>
                    </button>
                    <button
                      onClick={() => handleAddSession(training.id)}
                      title="Add Session"
                      aria-label="Add Session"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                    >
                      <i className="bi bi-plus-circle"></i>
                    </button>
                    <button
                      onClick={() => startTrainingEdit(training)}
                      title="Edit"
                      aria-label="Edit"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                    >
                      <i className="bi bi-pencil-square"></i>
                    </button>
                    <button
                      onClick={() => handleDeleteTraining(training)}
                      title="Delete"
                      aria-label="Delete"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                    >
                      <i className="bi bi-trash"></i>
                    </button>
                  </div>
                </div>
              </div>

              {expandedTraining === training.id && (
                <div className="border-t border-slate-100 bg-slate-50 p-4">
                  {!(training.sessions || []).length ? (
                    <p className="text-sm text-slate-500 text-center py-4">No sessions scheduled. Click + to add one.</p>
                  ) : (
                    <div className="space-y-2">
                      {training.sessions.map((session) => (
                        <div key={session.id} className="bg-white rounded-lg border border-slate-200">
                          <div className="flex items-center justify-between p-3">
                            <div className="flex items-center gap-3">
                              <i className="bi bi-calendar-event text-slate-400"></i>
                              <div>
                                <span className="text-sm font-medium text-slate-800">
                                  {formatDateTime(session.start_time)}
                                </span>
                                <span className="text-xs text-slate-400 ml-2">
                                  to {formatDateTime(session.end_time)}
                                </span>
                                {session.capacity > 0 && (
                                  <span className="ml-2 text-xs text-slate-500">
                                    Capacity: {session.capacity}
                                  </span>
                                )}
                                {session.attendances?.length > 0 && (
                                  <span className="ml-2 text-xs text-slate-500">
                                    {session.attendances.length} attendees
                                  </span>
                                )}
                              </div>
                            </div>
                            <div className="flex items-center gap-2">
                              <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${sessionStatusColors[session.status] || 'bg-slate-100 text-slate-600'}`}>
                                {session.status}
                              </span>
                              <button
                                onClick={() => setExpandedSession(expandedSession === session.id ? null : session.id)}
                                title={expandedSession === session.id ? 'Hide attendees' : 'View attendees'}
                                aria-label={expandedSession === session.id ? 'Hide attendees' : 'View attendees'}
                                className="w-7 h-7 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 transition-colors"
                              >
                                <i className={`bi ${expandedSession === session.id ? 'bi-chevron-up' : 'bi-chevron-down'}`}></i>
                              </button>
                              <button
                                onClick={() => handleAddAttendance(session.id)}
                                title="Mark Attendance"
                                aria-label="Mark Attendance"
                                className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                              >
                                <i className="bi bi-person-check"></i>
                              </button>
                              <button
                                onClick={() => startSessionEdit(training.id, session)}
                                title="Edit"
                                aria-label="Edit"
                                className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                              >
                                <i className="bi bi-pencil-square"></i>
                              </button>
                              <button
                                onClick={() => handleDeleteSession(training.id, session)}
                                title="Delete"
                                aria-label="Delete"
                                className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                              >
                                <i className="bi bi-trash"></i>
                              </button>
                            </div>
                          </div>

                          {expandedSession === session.id && (
                            <div className="border-t border-slate-100 p-3">
                              {!(session.attendances || []).length ? (
                                <p className="text-xs text-slate-500 text-center py-2">No attendance records yet.</p>
                              ) : (
                                <ul className="space-y-1">
                                  {session.attendances.map((att) => (
                                    <li key={att.id} className="flex items-center justify-between py-1.5 px-2 rounded hover:bg-slate-50">
                                      <div className="flex items-center gap-2 text-sm text-slate-700">
                                        <i className="bi bi-person text-slate-400 text-xs"></i>
                                        {att.employee?.user?.name || `Employee #${att.employee_id}`}
                                      </div>
                                      <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${attendanceStatusColors[att.status] || 'bg-slate-100 text-slate-600'}`}>
                                        {att.status}
                                      </span>
                                    </li>
                                  ))}
                                </ul>
                              )}
                            </div>
                          )}
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}
            </div>
          ))
        )}
      </div>

      <Pagination
        currentPage={trainings?.current_page || 1}
        lastPage={trainings?.last_page || 1}
        total={trainings?.total || 0}
        from={trainings?.from || 0}
        to={trainings?.to || 0}
        onPageChange={setPage}
      />

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleConfirmDelete}
        title="Confirm Delete"
        message={
          deleteTarget?.type === 'training'
            ? `Delete training "${deleteTarget?.name}"?`
            : deleteTarget?.type === 'session'
              ? `Delete this session (${deleteTarget?.name})?`
              : ''
        }
        confirmLabel="Delete"
        variant="danger"
      />
    </MainLayout>
  )
}
