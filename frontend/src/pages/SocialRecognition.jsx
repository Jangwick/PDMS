import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import RecognitionForm from '../components/recognition/RecognitionForm'
import BadgeForm from '../components/recognition/BadgeForm'
import { api } from '../lib/api'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Pagination from '../components/ui/Pagination'

const initialRecognitionForm = {
  from_employee_id: '',
  to_employee_id: '',
  recognition_category_id: '',
  badge_id: '',
  title: '',
  description: '',
  points: '',
  recognized_at: '',
}

const initialBadgeForm = {
  name: '',
  description: '',
  icon: '',
  criteria: '',
  points: '',
}

const statusColors = {
  approved: 'bg-emerald-50 text-emerald-600',
  pending: 'bg-amber-50 text-amber-600',
  rejected: 'bg-red-50 text-brand-red',
}

function toDateTimeLocal(value) {
  if (!value) return ''
  const d = new Date(value)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function formatDate(value) {
  if (!value) return '-'
  return new Date(value).toLocaleDateString(undefined, {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

export default function SocialRecognition() {
  const queryClient = useQueryClient()
  const [activeTab, setActiveTab] = useState('recognitions')
  const [recognitionModal, setRecognitionModal] = useState(false)
  const [badgeModal, setBadgeModal] = useState(false)
  const [editingRecognitionId, setEditingRecognitionId] = useState(null)
  const [editingBadgeId, setEditingBadgeId] = useState(null)
  const [recognitionForm, setRecognitionForm] = useState(initialRecognitionForm)
  const [badgeForm, setBadgeForm] = useState(initialBadgeForm)
  const [recognitionError, setRecognitionError] = useState('')
  const [badgeError, setBadgeError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [page, setPage] = useState(1)

  // Combined query — single API call instead of 4 concurrent calls
  const { data: combined, isLoading: recLoading } = useQuery({
    queryKey: ['recognition-data', page],
    queryFn: async () => {
      const { data } = await api.get(`/combined/recognition-data?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const recognitions = combined?.recognitions
  const badges = combined?.badges
  const categories = combined?.categories
  const employees = combined?.employees

  // Recognition mutations
  const createRecognition = useMutation({
    mutationFn: (payload) => api.post('/recognitions', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['recognition-data'] })
      resetRecognitionForm()
    },
    onError: (err) => setRecognitionError(err?.response?.data?.message || 'Failed to create recognition.'),
  })

  const updateRecognition = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/recognitions/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['recognition-data'] })
      resetRecognitionForm()
    },
    onError: (err) => setRecognitionError(err?.response?.data?.message || 'Failed to update recognition.'),
  })

  const deleteRecognition = useMutation({
    mutationFn: (id) => api.delete(`/recognitions/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['recognition-data'] }),
  })

  const approveRecognition = useMutation({
    mutationFn: (id) => api.post(`/recognitions/${id}/approve`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['recognition-data'] }),
  })

  const rejectRecognition = useMutation({
    mutationFn: (id) => api.post(`/recognitions/${id}/reject`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['recognition-data'] }),
  })

  // Badge mutations
  const createBadge = useMutation({
    mutationFn: (payload) => api.post('/badges', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['recognition-data'] })
      resetBadgeForm()
    },
    onError: (err) => setBadgeError(err?.response?.data?.message || 'Failed to create badge.'),
  })

  const updateBadge = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/badges/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['recognition-data'] })
      resetBadgeForm()
    },
    onError: (err) => setBadgeError(err?.response?.data?.message || 'Failed to update badge.'),
  })

  const deleteBadge = useMutation({
    mutationFn: (id) => api.delete(`/badges/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['recognition-data'] }),
  })

  // Reset functions
  const resetRecognitionForm = () => {
    setRecognitionForm(initialRecognitionForm)
    setRecognitionError('')
    setEditingRecognitionId(null)
    setRecognitionModal(false)
  }

  const resetBadgeForm = () => {
    setBadgeForm(initialBadgeForm)
    setBadgeError('')
    setEditingBadgeId(null)
    setBadgeModal(false)
  }

  // Edit starters
  const startRecognitionEdit = (rec) => {
    setRecognitionForm({
      from_employee_id: rec.from_employee_id,
      to_employee_id: rec.to_employee_id,
      recognition_category_id: rec.recognition_category_id || '',
      badge_id: rec.badge_id || '',
      title: rec.title || '',
      description: rec.description || '',
      points: rec.points ?? '',
      recognized_at: toDateTimeLocal(rec.recognized_at),
    })
    setEditingRecognitionId(rec.id)
    setRecognitionError('')
    setRecognitionModal(true)
  }

  const startBadgeEdit = (badge) => {
    setBadgeForm({
      name: badge.name,
      description: badge.description || '',
      icon: badge.icon || '',
      criteria: badge.criteria || '',
      points: badge.points ?? '',
    })
    setEditingBadgeId(badge.id)
    setBadgeError('')
    setBadgeModal(true)
  }

  // Submit handlers
  const handleRecognitionSubmit = (e) => {
    e.preventDefault()
    setRecognitionError('')
    const payload = {
      from_employee_id: Number(recognitionForm.from_employee_id),
      to_employee_id: Number(recognitionForm.to_employee_id),
      recognition_category_id: recognitionForm.recognition_category_id || null,
      badge_id: recognitionForm.badge_id || null,
      title: recognitionForm.title,
      description: recognitionForm.description || null,
      points: recognitionForm.points ? Number(recognitionForm.points) : 0,
      recognized_at: recognitionForm.recognized_at || null,
    }
    if (editingRecognitionId) {
      updateRecognition.mutate({ id: editingRecognitionId, payload })
    } else {
      createRecognition.mutate(payload)
    }
  }

  const handleBadgeSubmit = (e) => {
    e.preventDefault()
    setBadgeError('')
    const payload = {
      ...badgeForm,
      points: badgeForm.points ? Number(badgeForm.points) : 0,
    }
    if (editingBadgeId) {
      updateBadge.mutate({ id: editingBadgeId, payload })
    } else {
      createBadge.mutate(payload)
    }
  }

  // Delete handlers
  const handleDeleteRecognition = (rec) => {
    setDeleteTarget({ type: 'recognition', id: rec.id, name: rec.title })
  }

  const handleDeleteBadge = (badge) => {
    setDeleteTarget({ type: 'badge', id: badge.id, name: badge.name })
  }

  const confirmDelete = () => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'recognition') {
      deleteRecognition.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'badge') {
      deleteBadge.mutate(deleteTarget.id)
    }
    setDeleteTarget(null)
  }

  const recognitionsData = recognitions?.data || []
  const badgesData = badges?.data || []

  return (
    <MainLayout>
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Social Recognition</h1>
          <p className="text-sm text-slate-500 mt-1">
            Recognize employee contributions and manage badges.
          </p>
        </div>
        {activeTab === 'recognitions' ? (
          <button
            onClick={() => { resetRecognitionForm(); setRecognitionModal(true) }}
            className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
          >
            <i className="fa-solid fa-plus text-xs"></i>
            New Recognition
          </button>
        ) : (
          <button
            onClick={() => { resetBadgeForm(); setBadgeModal(true) }}
            className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
          >
            <i className="fa-solid fa-plus text-xs"></i>
            Add Badge
          </button>
        )}
      </div>

      {/* Tabs */}
      <div className="flex gap-2 mb-6">
        <button
          onClick={() => setActiveTab('recognitions')}
          className={`px-4 py-2 rounded-lg text-sm font-medium transition-colors ${
            activeTab === 'recognitions'
              ? 'bg-brand-dark text-white'
              : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'
          }`}
        >
          Recognitions
        </button>
        <button
          onClick={() => setActiveTab('badges')}
          className={`px-4 py-2 rounded-lg text-sm font-medium transition-colors ${
            activeTab === 'badges'
              ? 'bg-brand-dark text-white'
              : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'
          }`}
        >
          Badges
        </button>
      </div>

      {/* Recognition Modal */}
      <Modal
        isOpen={recognitionModal}
        onClose={resetRecognitionForm}
        title={editingRecognitionId ? 'Edit Recognition' : 'New Recognition'}
      >
        <RecognitionForm
          form={recognitionForm}
          setForm={setRecognitionForm}
          formError={recognitionError}
          editingId={editingRecognitionId}
          isPending={createRecognition.isPending || updateRecognition.isPending}
          employees={employees}
          categories={categories}
          badges={badgesData}
          onSubmit={handleRecognitionSubmit}
          onCancel={resetRecognitionForm}
        />
      </Modal>

      {/* Badge Modal */}
      <Modal
        isOpen={badgeModal}
        onClose={resetBadgeForm}
        title={editingBadgeId ? 'Edit Badge' : 'Add Badge'}
      >
        <BadgeForm
          form={badgeForm}
          setForm={setBadgeForm}
          formError={badgeError}
          editingId={editingBadgeId}
          isPending={createBadge.isPending || updateBadge.isPending}
          onSubmit={handleBadgeSubmit}
          onCancel={resetBadgeForm}
        />
      </Modal>

      {/* Recognitions Tab */}
      {activeTab === 'recognitions' && (
        <div className="space-y-3">
          {recLoading ? (
            <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
              Loading...
            </div>
          ) : recognitionsData.length === 0 ? (
            <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
              No recognitions found.
            </div>
          ) : (
            recognitionsData.map((rec) => (
              <div key={rec.id} className="bg-white rounded-xl border border-slate-200 shadow-sm p-4">
                <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                  <div className="flex items-start gap-3 flex-1">
                    <div className="w-10 h-10 rounded-full bg-brand-blue text-white flex items-center justify-center text-sm font-semibold flex-shrink-0">
                      {rec.to_employee?.user?.name?.charAt(0) || '?'}
                    </div>
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-2 flex-wrap">
                        <h3 className="text-sm font-semibold text-slate-800">{rec.title}</h3>
                        <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${statusColors[rec.status] || 'bg-slate-100 text-slate-600'}`}>
                          {rec.status}
                        </span>
                        {rec.category && (
                          <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-brand-blue">
                            {rec.category.name}
                          </span>
                        )}
                        {rec.badge && (
                          <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-600">
                            <i className={`bi ${rec.badge.icon || 'bi-award'} mr-1`}></i>
                            {rec.badge.name}
                          </span>
                        )}
                      </div>
                      {rec.description && (
                        <p className="text-sm text-slate-500 mt-1">{rec.description}</p>
                      )}
                      <div className="flex items-center gap-3 mt-2 text-xs text-slate-500">
                        <span><i className="bi bi-arrow-right-short"></i> From {rec.from_employee?.user?.name || 'Unknown'}</span>
                        <span><i className="bi bi-person"></i> To {rec.to_employee?.user?.name || 'Unknown'}</span>
                        <span><i className="bi bi-star"></i> {rec.points} pts</span>
                        <span><i className="bi bi-calendar"></i> {formatDate(rec.recognized_at)}</span>
                        {rec.approver && (
                          <span><i className="bi bi-check-circle"></i> By {rec.approver.name}</span>
                        )}
                      </div>
                    </div>
                  </div>
                  <div className="flex items-center gap-1 flex-shrink-0">
                    {rec.status === 'pending' && (
                      <>
                        <button
                          onClick={() => approveRecognition.mutate(rec.id)}
                          title="Approve"
                          aria-label="Approve"
                          className="w-8 h-8 rounded-lg flex items-center justify-center text-emerald-600 hover:bg-emerald-50 transition-colors"
                        >
                          <i className="bi bi-check-circle"></i>
                        </button>
                        <button
                          onClick={() => rejectRecognition.mutate(rec.id)}
                          title="Reject"
                          aria-label="Reject"
                          className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                        >
                          <i className="bi bi-x-circle"></i>
                        </button>
                      </>
                    )}
                    <button
                      onClick={() => startRecognitionEdit(rec)}
                      title="Edit"
                      aria-label="Edit"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                    >
                      <i className="bi bi-pencil-square"></i>
                    </button>
                    <button
                      onClick={() => handleDeleteRecognition(rec)}
                      title="Delete"
                      aria-label="Delete"
                      className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                    >
                      <i className="bi bi-trash"></i>
                    </button>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>
      )}

      {/* Pagination for Recognitions tab */}
      {activeTab === 'recognitions' && recognitions && (
        <div className="mt-4 bg-white rounded-xl border border-slate-200 shadow-sm">
          <Pagination
            currentPage={recognitions?.current_page || 1}
            lastPage={recognitions?.last_page || 1}
            total={recognitions?.total || 0}
            from={recognitions?.from || 0}
            to={recognitions?.to || 0}
            onPageChange={setPage}
          />
        </div>
      )}

      {/* Badges Tab */}
      {activeTab === 'badges' && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {badgesData.length === 0 ? (
            <div className="col-span-full bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
              No badges found.
            </div>
          ) : (
            badgesData.map((badge) => (
              <div key={badge.id} className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
                <div className="flex items-start justify-between mb-3">
                  <div className="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl">
                    <i className={`bi ${badge.icon || 'bi-award-fill'}`}></i>
                  </div>
                  <div className="flex items-center gap-1">
                    <button
                      onClick={() => startBadgeEdit(badge)}
                      title="Edit"
                      aria-label="Edit"
                      className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                    >
                      <i className="bi bi-pencil-square"></i>
                    </button>
                    <button
                      onClick={() => handleDeleteBadge(badge)}
                      title="Delete"
                      aria-label="Delete"
                      className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                    >
                      <i className="bi bi-trash"></i>
                    </button>
                  </div>
                </div>
                <h3 className="text-sm font-semibold text-slate-800">{badge.name}</h3>
                <p className="text-xs text-slate-500 mt-1">{badge.description || '-'}</p>
                {badge.criteria && (
                  <p className="text-xs text-slate-400 mt-2 italic">Criteria: {badge.criteria}</p>
                )}
                <div className="flex items-center gap-2 mt-3">
                  <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-600">
                    <i className="bi bi-star mr-1"></i>{badge.points} pts
                  </span>
                  <span className="text-xs text-slate-400">
                    {badge.recognitions?.length || 0} awarded
                  </span>
                </div>
              </div>
            ))
          )}
        </div>
      )}

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title="Confirm Delete"
        message={
          deleteTarget
            ? `Delete ${deleteTarget.type} "${deleteTarget.name}"?`
            : ''
        }
        confirmLabel="Delete"
        cancelLabel="Cancel"
        variant="danger"
      />
    </MainLayout>
  )
}
