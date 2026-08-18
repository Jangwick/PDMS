import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Pagination from '../components/ui/Pagination'
import PerformanceReviewForm from '../components/performance/PerformanceReviewForm'
import PerformanceCycleForm from '../components/performance/PerformanceCycleForm'
import PerformanceReviewList from '../components/performance/PerformanceReviewList'
import PerformanceCycleList from '../components/performance/PerformanceCycleList'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const initialReviewForm = {
  performance_cycle_id: '',
  employee_id: '',
  manager_id: '',
  status: 'pending',
  overall_score: '',
  summary: '',
}

const initialCycleForm = {
  name: '',
  start_date: '',
  end_date: '',
  status: 'planning',
}

export default function Performance() {
  const queryClient = useQueryClient()
  const { user } = useAuthStore()
  const [activeTab, setActiveTab] = useState('reviews')
  const [reviewModal, setReviewModal] = useState(false)
  const [cycleModal, setCycleModal] = useState(false)
  const [editingReviewId, setEditingReviewId] = useState(null)
  const [editingCycleId, setEditingCycleId] = useState(null)
  const [reviewForm, setReviewForm] = useState(initialReviewForm)
  const [cycleForm, setCycleForm] = useState(initialCycleForm)
  const [reviewFormError, setReviewFormError] = useState('')
  const [cycleFormError, setCycleFormError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [page, setPage] = useState(1)

  const { data: combined, isLoading: reviewsLoading } = useQuery({
    queryKey: ['performance-data', page],
    queryFn: async () => {
      const { data } = await api.get(`/combined/performance-data?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const reviews = combined?.reviews
  const cycles = combined?.cycles
  const employees = combined?.employees

  const createReview = useMutation({
    mutationFn: (payload) => api.post('/performance-reviews', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['performance-data'] })
      resetReviewForm()
    },
    onError: (err) => setReviewFormError(err?.response?.data?.message || 'Failed to create review.'),
  })

  const updateReview = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/performance-reviews/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['performance-data'] })
      resetReviewForm()
    },
    onError: (err) => setReviewFormError(err?.response?.data?.message || 'Failed to update review.'),
  })

  const deleteReview = useMutation({
    mutationFn: (id) => api.delete(`/performance-reviews/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['performance-data'] }),
  })

  const createCycle = useMutation({
    mutationFn: (payload) => api.post('/performance-cycles', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['performance-data'] })
      resetCycleForm()
    },
    onError: (err) => setCycleFormError(err?.response?.data?.message || 'Failed to create cycle.'),
  })

  const updateCycle = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/performance-cycles/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['performance-data'] })
      resetCycleForm()
    },
    onError: (err) => setCycleFormError(err?.response?.data?.message || 'Failed to update cycle.'),
  })

  const deleteCycle = useMutation({
    mutationFn: (id) => api.delete(`/performance-cycles/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['performance-data'] }),
  })

  const resetReviewForm = () => {
    setReviewForm(initialReviewForm)
    setReviewFormError('')
    setEditingReviewId(null)
    setReviewModal(false)
  }

  const resetCycleForm = () => {
    setCycleForm(initialCycleForm)
    setCycleFormError('')
    setEditingCycleId(null)
    setCycleModal(false)
  }

  const startReviewEdit = (review) => {
    setReviewForm({
      performance_cycle_id: review.performance_cycle_id,
      employee_id: review.employee_id,
      manager_id: review.manager_id,
      status: review.status,
      overall_score: review.overall_score ?? '',
      summary: review.summary ?? '',
    })
    setEditingReviewId(review.id)
    setReviewFormError('')
    setReviewModal(true)
  }

  const startCycleEdit = (cycle) => {
    setCycleForm({
      name: cycle.name,
      start_date: cycle.start_date,
      end_date: cycle.end_date,
      status: cycle.status,
    })
    setEditingCycleId(cycle.id)
    setCycleFormError('')
    setCycleModal(true)
  }

  const handleReviewSubmit = (e) => {
    e.preventDefault()
    setReviewFormError('')

    const payload = {
      ...reviewForm,
      manager_id: user?.id,
      performance_cycle_id: Number(reviewForm.performance_cycle_id),
      employee_id: Number(reviewForm.employee_id),
      overall_score: reviewForm.overall_score === '' ? null : Number(reviewForm.overall_score),
    }

    if (editingReviewId) {
      updateReview.mutate({ id: editingReviewId, payload })
    } else {
      createReview.mutate(payload)
    }
  }

  const handleCycleSubmit = (e) => {
    e.preventDefault()
    setCycleFormError('')

    if (editingCycleId) {
      updateCycle.mutate({ id: editingCycleId, payload: cycleForm })
    } else {
      createCycle.mutate(cycleForm)
    }
  }

  const handleDeleteReview = (review) => {
    setDeleteTarget({ type: 'review', id: review.id, name: review.employee?.user?.name })
  }

  const handleDeleteCycle = (cycle) => {
    setDeleteTarget({ type: 'cycle', id: cycle.id, name: cycle.name })
  }

  const handleConfirmDelete = () => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'review') {
      deleteReview.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'cycle') {
      deleteCycle.mutate(deleteTarget.id)
    }
    setDeleteTarget(null)
  }

  return (
    <MainLayout>
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Performance Management</h1>
          <p className="text-sm text-slate-500 mt-1">Manage employee performance reviews and evaluation cycles.</p>
        </div>
        <div className="flex items-center gap-2">
          {activeTab === 'reviews' ? (
            <button
              onClick={() => {
                resetReviewForm()
                setReviewModal(true)
              }}
              className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
            >
              <i className="fa-solid fa-plus text-xs"></i>
              Add Review
            </button>
          ) : (
            <button
              onClick={() => {
                resetCycleForm()
                setCycleModal(true)
              }}
              className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
            >
              <i className="fa-solid fa-plus text-xs"></i>
              Add Cycle
            </button>
          )}
        </div>
      </div>

      <div className="flex items-center gap-4 border-b border-slate-200 mb-6">
        <button
          onClick={() => setActiveTab('reviews')}
          className={`pb-2 text-sm font-medium transition-colors ${
            activeTab === 'reviews'
              ? 'text-brand-blue border-b-2 border-brand-blue'
              : 'text-slate-500 hover:text-slate-700'
          }`}
        >
          Reviews
        </button>
        <button
          onClick={() => setActiveTab('cycles')}
          className={`pb-2 text-sm font-medium transition-colors ${
            activeTab === 'cycles'
              ? 'text-brand-blue border-b-2 border-brand-blue'
              : 'text-slate-500 hover:text-slate-700'
          }`}
        >
          Cycles
        </button>
      </div>

      <Modal
        isOpen={reviewModal}
        onClose={resetReviewForm}
        title={editingReviewId ? 'Edit Performance Review' : 'Add Performance Review'}
      >
        <PerformanceReviewForm
          form={reviewForm}
          setForm={setReviewForm}
          formError={reviewFormError}
          editingId={editingReviewId}
          cycles={cycles?.data || []}
          employees={employees}
          employeesLoading={reviewsLoading}
          user={user}
          isPending={createReview.isPending || updateReview.isPending}
          onSubmit={handleReviewSubmit}
          onCancel={resetReviewForm}
        />
      </Modal>

      <Modal
        isOpen={cycleModal}
        onClose={resetCycleForm}
        title={editingCycleId ? 'Edit Performance Cycle' : 'Add Performance Cycle'}
      >
        <PerformanceCycleForm
          form={cycleForm}
          setForm={setCycleForm}
          formError={cycleFormError}
          editingId={editingCycleId}
          isPending={createCycle.isPending || updateCycle.isPending}
          onSubmit={handleCycleSubmit}
          onCancel={resetCycleForm}
        />
      </Modal>

      {activeTab === 'reviews' ? (
        <PerformanceReviewList
          reviews={reviews}
          isLoading={reviewsLoading}
          onEdit={startReviewEdit}
          onDelete={handleDeleteReview}
        />
      ) : (
        <PerformanceCycleList
          cycles={cycles}
          isLoading={reviewsLoading}
          onEdit={startCycleEdit}
          onDelete={handleDeleteCycle}
        />
      )}

      {activeTab === 'reviews' && reviews && (
        <div className="mt-4 bg-white rounded-xl border border-slate-200 shadow-sm">
          <Pagination
            currentPage={reviews?.current_page || 1}
            lastPage={reviews?.last_page || 1}
            total={reviews?.total || 0}
            from={reviews?.from || 0}
            to={reviews?.to || 0}
            onPageChange={setPage}
          />
        </div>
      )}
      {activeTab === 'cycles' && cycles && (
        <div className="mt-4 bg-white rounded-xl border border-slate-200 shadow-sm">
          <Pagination
            currentPage={cycles?.current_page || 1}
            lastPage={cycles?.last_page || 1}
            total={cycles?.total || 0}
            from={cycles?.from || 0}
            to={cycles?.to || 0}
            onPageChange={setPage}
          />
        </div>
      )}

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleConfirmDelete}
        title="Confirm Delete"
        message={
          deleteTarget?.type === 'review'
            ? `Delete review for ${deleteTarget?.name || 'this employee'}?`
            : deleteTarget?.type === 'cycle'
              ? `Delete cycle "${deleteTarget?.name}"?`
              : ''
        }
        confirmLabel="Delete"
        cancelLabel="Cancel"
        variant="danger"
      />
    </MainLayout>
  )
}
