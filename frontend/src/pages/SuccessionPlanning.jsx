import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import Pagination from '../components/ui/Pagination'
import SuccessionPositionForm from '../components/succession/SuccessionPositionForm'
import SuccessorForm from '../components/succession/SuccessorForm'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import { api } from '../lib/api'

const initialPositionForm = {
  job_position_id: '',
  status: 'active',
  urgency: '',
  notes: '',
  target_date: '',
  is_critical: false,
}

const initialSuccessorForm = {
  employee_id: '',
  readiness_level: '',
  status: 'active',
  notes: '',
}

const statusColors = {
  active: 'bg-emerald-50 text-emerald-600',
  filled: 'bg-blue-50 text-brand-blue',
  closed: 'bg-slate-100 text-slate-600',
}

const urgencyColors = {
  low: 'bg-slate-100 text-slate-600',
  medium: 'bg-amber-50 text-amber-600',
  high: 'bg-orange-50 text-orange-600',
  critical: 'bg-red-50 text-brand-red',
}

const readinessColors = {
  ready: 'bg-emerald-50 text-emerald-600',
  high_potential: 'bg-blue-50 text-brand-blue',
  not_ready: 'bg-amber-50 text-amber-600',
}

const readinessLabels = {
  ready: 'Ready',
  high_potential: 'High Potential',
  not_ready: 'Not Ready',
}

export default function SuccessionPlanning() {
  const queryClient = useQueryClient()
  const [positionModal, setPositionModal] = useState(false)
  const [successorModal, setSuccessorModal] = useState(false)
  const [editingPositionId, setEditingPositionId] = useState(null)
  const [selectedPositionId, setSelectedPositionId] = useState(null)
  const [positionForm, setPositionForm] = useState(initialPositionForm)
  const [successorForm, setSuccessorForm] = useState(initialSuccessorForm)
  const [positionError, setPositionError] = useState('')
  const [successorError, setSuccessorError] = useState('')
  const [expandedPosition, setExpandedPosition] = useState(null)
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [page, setPage] = useState(1)

  // Queries
  const { data: successionPositions, isLoading: positionsLoading } = useQuery({
    queryKey: ['succession-positions', page],
    queryFn: async () => {
      const { data } = await api.get(`/succession-positions?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const { data: jobPositions } = useQuery({
    queryKey: ['job-positions'],
    queryFn: async () => {
      const { data } = await api.get('/job-positions?per_page=100')
      return data.data
    },
  })

  const { data: employees } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => {
      const { data } = await api.get('/employees?per_page=100')
      return data.data
    },
  })

  // Position mutations
  const createPosition = useMutation({
    mutationFn: (payload) => api.post('/succession-positions', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['succession-positions'] })
      resetPositionForm()
    },
    onError: (err) => setPositionError(err?.response?.data?.message || 'Failed to create position.'),
  })

  const updatePosition = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/succession-positions/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['succession-positions'] })
      resetPositionForm()
    },
    onError: (err) => setPositionError(err?.response?.data?.message || 'Failed to update position.'),
  })

  const deletePosition = useMutation({
    mutationFn: (id) => api.delete(`/succession-positions/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['succession-positions'] }),
  })

  // Successor mutations
  const createSuccessor = useMutation({
    mutationFn: ({ positionId, payload }) =>
      api.post('/successors', { ...payload, succession_position_id: positionId }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['succession-positions'] })
      resetSuccessorForm()
    },
    onError: (err) => setSuccessorError(err?.response?.data?.message || 'Failed to add candidate.'),
  })

  const updateReadiness = useMutation({
    mutationFn: ({ successorId, payload }) =>
      api.put(`/successors/${successorId}/readiness`, payload),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['succession-positions'] }),
  })

  const deleteSuccessor = useMutation({
    mutationFn: (id) => api.delete(`/successors/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['succession-positions'] }),
  })

  // Reset functions
  const resetPositionForm = () => {
    setPositionForm(initialPositionForm)
    setPositionError('')
    setEditingPositionId(null)
    setPositionModal(false)
  }

  const resetSuccessorForm = () => {
    setSuccessorForm(initialSuccessorForm)
    setSuccessorError('')
    setSelectedPositionId(null)
    setSuccessorModal(false)
  }

  // Edit starters
  const startPositionEdit = (position) => {
    setPositionForm({
      job_position_id: position.job_position_id,
      status: position.status || 'active',
      urgency: position.urgency || '',
      notes: position.notes || '',
      target_date: position.target_date ? position.target_date.split('T')[0] : '',
      is_critical: position.is_critical || false,
    })
    setEditingPositionId(position.id)
    setPositionError('')
    setPositionModal(true)
  }

  // Submit handlers
  const handlePositionSubmit = (e) => {
    e.preventDefault()
    setPositionError('')
    const payload = {
      ...positionForm,
      job_position_id: Number(positionForm.job_position_id),
    }
    if (editingPositionId) {
      updatePosition.mutate({ id: editingPositionId, payload })
    } else {
      createPosition.mutate(payload)
    }
  }

  const handleSuccessorSubmit = (e) => {
    e.preventDefault()
    setSuccessorError('')
    createSuccessor.mutate({
      positionId: selectedPositionId,
      payload: {
        employee_id: Number(successorForm.employee_id),
        readiness_level: successorForm.readiness_level,
        status: successorForm.status,
        notes: successorForm.notes || null,
      },
    })
  }

  // Delete handlers
  const handleDeletePosition = (position) => {
    const title = position.job_position?.title || 'this position'
    setDeleteTarget({ type: 'position', id: position.id, name: title })
  }

  const handleDeleteSuccessor = (successor) => {
    const name = successor.employee?.user?.name || 'this candidate'
    setDeleteTarget({ type: 'successor', id: successor.id, name })
  }

  const handleConfirmDelete = () => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'position') {
      deletePosition.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'successor') {
      deleteSuccessor.mutate(deleteTarget.id)
    }
    setDeleteTarget(null)
  }

  const handleAddSuccessor = (positionId) => {
    resetSuccessorForm()
    setSelectedPositionId(positionId)
    setSuccessorModal(true)
  }

  const handleCycleReadiness = (successor) => {
    const levels = ['not_ready', 'high_potential', 'ready']
    const currentIndex = levels.indexOf(successor.readiness_level)
    const nextLevel = levels[(currentIndex + 1) % levels.length]
    updateReadiness.mutate({
      successorId: successor.id,
      payload: { readiness_level: nextLevel },
    })
  }

  const positionsData = successionPositions?.data || []

  return (
    <MainLayout>
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Succession Planning</h1>
          <p className="text-sm text-slate-500 mt-1">
            Track critical positions and identify future successors.
          </p>
        </div>
        <button
          onClick={() => {
            resetPositionForm()
            setPositionModal(true)
          }}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          Add Position
        </button>
      </div>

      {/* Position Modal */}
      <Modal
        isOpen={positionModal}
        onClose={resetPositionForm}
        title={editingPositionId ? 'Edit Succession Position' : 'Add Succession Position'}
      >
        <SuccessionPositionForm
          form={positionForm}
          setForm={setPositionForm}
          formError={positionError}
          editingId={editingPositionId}
          isPending={createPosition.isPending || updatePosition.isPending}
          jobPositions={jobPositions}
          onSubmit={handlePositionSubmit}
          onCancel={resetPositionForm}
        />
      </Modal>

      {/* Successor Modal */}
      <Modal
        isOpen={successorModal}
        onClose={resetSuccessorForm}
        title="Add Successor Candidate"
      >
        <SuccessorForm
          form={successorForm}
          setForm={setSuccessorForm}
          formError={successorError}
          isPending={createSuccessor.isPending}
          employees={employees}
          onSubmit={handleSuccessorSubmit}
          onCancel={resetSuccessorForm}
        />
      </Modal>

      {/* Position List */}
      <div className="space-y-4">
        {positionsLoading ? (
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
            Loading...
          </div>
        ) : positionsData.length === 0 ? (
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
            No succession positions found.
          </div>
        ) : (
          positionsData.map((position) => (
            <div key={position.id} className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
              <div className="p-5">
                <div className="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-3">
                  <div className="flex-1">
                    <div className="flex items-center gap-3 flex-wrap">
                      <h3 className="text-base font-semibold text-slate-800">
                        {position.job_position?.title || 'Unknown Position'}
                      </h3>
                      {position.is_critical && (
                        <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-50 text-brand-red">
                          <i className="bi bi-exclamation-triangle mr-1"></i>
                          Critical
                        </span>
                      )}
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${urgencyColors[position.urgency] || 'bg-slate-100 text-slate-600'}`}>
                        {position.urgency || 'No urgency'}
                      </span>
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusColors[position.status] || 'bg-slate-100 text-slate-600'}`}>
                        {position.status}
                      </span>
                    </div>
                    {position.notes && (
                      <p className="text-sm text-slate-500 mt-1">{position.notes}</p>
                    )}
                    <div className="flex items-center gap-4 mt-2 text-xs text-slate-500">
                      {position.target_date && (
                        <span><i className="bi bi-calendar mr-1"></i>Target: {new Date(position.target_date).toLocaleDateString()}</span>
                      )}
                      <span><i className="bi bi-people mr-1"></i>{position.successors?.length || 0} candidates</span>
                    </div>
                  </div>
                  <div className="flex items-center gap-1">
                    <button
                      onClick={() => setExpandedPosition(expandedPosition === position.id ? null : position.id)}
                      title={expandedPosition === position.id ? 'Hide candidates' : 'View candidates'}
                      aria-label={expandedPosition === position.id ? 'Hide candidates' : 'View candidates'}
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 transition-colors"
                    >
                      <i className={`bi ${expandedPosition === position.id ? 'bi-chevron-up' : 'bi-chevron-down'}`}></i>
                    </button>
                    <button
                      onClick={() => handleAddSuccessor(position.id)}
                      title="Add Candidate"
                      aria-label="Add Candidate"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                    >
                      <i className="bi bi-person-plus"></i>
                    </button>
                    <button
                      onClick={() => startPositionEdit(position)}
                      title="Edit"
                      aria-label="Edit"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                    >
                      <i className="bi bi-pencil-square"></i>
                    </button>
                    <button
                      onClick={() => handleDeletePosition(position)}
                      title="Delete"
                      aria-label="Delete"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                    >
                      <i className="bi bi-trash"></i>
                    </button>
                  </div>
                </div>
              </div>

              {expandedPosition === position.id && (
                <div className="border-t border-slate-100 bg-slate-50 p-4">
                  {!(position.successors || []).length ? (
                    <p className="text-sm text-slate-500 text-center py-4">No successor candidates yet. Click + to add one.</p>
                  ) : (
                    <div className="space-y-2">
                      {position.successors.map((successor) => (
                        <div key={successor.id} className="bg-white rounded-lg border border-slate-200 p-3 flex items-center justify-between">
                          <div className="flex items-center gap-3">
                            <div className="w-9 h-9 rounded-full bg-brand-blue text-white flex items-center justify-center text-xs font-semibold">
                              {successor.employee?.user?.name?.charAt(0) || '?'}
                            </div>
                            <div>
                              <p className="text-sm font-medium text-slate-800">
                                {successor.employee?.user?.name || `Employee #${successor.employee_id}`}
                              </p>
                              <p className="text-xs text-slate-500">
                                {successor.employee?.job_position?.title || '-'} | Match: {successor.match_score}%
                              </p>
                            </div>
                          </div>
                          <div className="flex items-center gap-2">
                            <button
                              onClick={() => handleCycleReadiness(successor)}
                              title="Click to cycle readiness level"
                              className={`inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium cursor-pointer transition-colors ${readinessColors[successor.readiness_level] || 'bg-slate-100 text-slate-600'}`}
                            >
                              {readinessLabels[successor.readiness_level] || successor.readiness_level}
                            </button>
                            <button
                              onClick={() => handleDeleteSuccessor(successor)}
                              title="Remove"
                              aria-label="Remove candidate"
                              className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                            >
                              <i className="bi bi-trash"></i>
                            </button>
                          </div>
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
        currentPage={successionPositions?.current_page || 1}
        lastPage={successionPositions?.last_page || 1}
        total={successionPositions?.total || 0}
        from={successionPositions?.from || 0}
        to={successionPositions?.to || 0}
        onPageChange={setPage}
      />

      {/* Confirm Delete Dialog */}
      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleConfirmDelete}
        title={deleteTarget?.type === 'position' ? 'Delete Succession Plan' : 'Remove Candidate'}
        message={
          deleteTarget?.type === 'position'
            ? `Delete succession plan for "${deleteTarget?.name}"?`
            : `Remove ${deleteTarget?.name} from the successor pool?`
        }
        confirmLabel={deleteTarget?.type === 'position' ? 'Delete' : 'Remove'}
        cancelLabel="Cancel"
        variant="danger"
      />
    </MainLayout>
  )
}
