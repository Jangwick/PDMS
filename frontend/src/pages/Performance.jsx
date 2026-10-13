import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import PerformanceCycleCard from '../components/performance/PerformanceCycleCard'
import PerformanceCycleForm from '../components/performance/PerformanceCycleForm'
import PerformanceReviewCard from '../components/performance/PerformanceReviewCard'
import PerformanceReviewDetails from '../components/performance/PerformanceReviewDetails'
import PerformanceReviewForm from '../components/performance/PerformanceReviewForm'
import KpiPanel from '../components/performance/KpiPanel'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { reviewStatuses, cycleStatuses, reviewEmployeeName } from '../lib/performance'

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

const emptyReviewForm = {
  performance_cycle_id: '',
  employee_id: '',
  manager_id: '',
  status: 'pending',
  overall_score: '',
  summary: '',
}

const emptyCycleForm = {
  name: '',
  start_date: '',
  end_date: '',
  status: 'planning',
}

const emptyReviewFilters = { status: '', performance_cycle_id: '' }
const emptyCycleFilters = { status: '' }

export default function Performance() {
  const queryClient = useQueryClient()
  const { user, roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))

  const [activeTab, setActiveTab] = useState('reviews')

  const [reviewPage, setReviewPage] = useState(1)
  const [reviewSearchInput, setReviewSearchInput] = useState('')
  const [reviewSearch, setReviewSearch] = useState('')
  const [reviewFilters, setReviewFilters] = useState(emptyReviewFilters)

  const [cyclePage, setCyclePage] = useState(1)
  const [cycleSearchInput, setCycleSearchInput] = useState('')
  const [cycleSearch, setCycleSearch] = useState('')
  const [cycleFilters, setCycleFilters] = useState(emptyCycleFilters)

  const [reviewModal, setReviewModal] = useState(false)
  const [cycleModal, setCycleModal] = useState(false)
  const [editingReviewId, setEditingReviewId] = useState(null)
  const [editingCycleId, setEditingCycleId] = useState(null)
  const [reviewForm, setReviewForm] = useState(emptyReviewForm)
  const [cycleForm, setCycleForm] = useState(emptyCycleForm)
  const [reviewFormError, setReviewFormError] = useState('')
  const [cycleFormError, setCycleFormError] = useState('')
  const [detailId, setDetailId] = useState(null)
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [reviewArchived, setReviewArchived] = useState('0')
  const [cycleArchived, setCycleArchived] = useState('0')

  useEffect(() => {
    const timeout = setTimeout(() => { setReviewSearch(reviewSearchInput.trim()); setReviewPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [reviewSearchInput])

  useEffect(() => {
    const timeout = setTimeout(() => { setCycleSearch(cycleSearchInput.trim()); setCyclePage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [cycleSearchInput])

  useEffect(() => {
    setReviewPage(1)
  }, [reviewFilters])

  useEffect(() => {
    setCyclePage(1)
  }, [cycleFilters])

  const reviewParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(reviewPage), archived: reviewArchived })
    if (reviewSearch) params.set('search', reviewSearch)
    if (reviewFilters.status) params.set('status', reviewFilters.status)
    if (reviewFilters.performance_cycle_id) params.set('performance_cycle_id', reviewFilters.performance_cycle_id)
    return params.toString()
  }, [reviewPage, reviewSearch, reviewFilters, reviewArchived])

  const cycleParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(cyclePage), archived: cycleArchived })
    if (cycleSearch) params.set('search', cycleSearch)
    if (cycleFilters.status) params.set('status', cycleFilters.status)
    return params.toString()
  }, [cyclePage, cycleSearch, cycleFilters, cycleArchived])

  const { data: reviews, isLoading: reviewsLoading, isFetching: reviewsFetching, isError: reviewsError, error: reviewsErrorObj, refetch: refetchReviews } = useQuery({
    queryKey: ['performance-reviews', reviewPage, reviewSearch, reviewFilters, reviewArchived],
    queryFn: async () => (await api.get(`/performance-reviews?${reviewParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: cycles, isLoading: cyclesLoading, isFetching: cyclesFetching, isError: cyclesError, error: cyclesErrorObj, refetch: refetchCycles } = useQuery({
    queryKey: ['performance-cycles', cyclePage, cycleSearch, cycleFilters, cycleArchived],
    queryFn: async () => (await api.get(`/performance-cycles?${cycleParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: employeePayload } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  const { data: reviewDetails, isLoading: detailsLoading } = useQuery({
    queryKey: ['performance-review-details', detailId],
    queryFn: async () => (await api.get(`/performance-reviews/${detailId}`)).data,
    enabled: detailId !== null,
  })

  // Employee-only: open development recommendations ("your next steps").
  const { data: recommendationsPayload } = useQuery({
    queryKey: ['my-recommendations'],
    queryFn: async () => (await api.get('/recommendations?scope=open&per_page=10')).data,
    enabled: !canManage,
  })
  const recommendations = asList(recommendationsPayload)

  const acceptRecommendation = useMutation({
    mutationFn: async (id) => api.post(`/recommendations/${id}/accept`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['my-recommendations'] })
      showNotice('Added to your development plan.')
    },
    onError: (err) => showNotice(apiError(err, 'Failed to accept the recommendation.'), 'error'),
  })

  const dismissRecommendation = useMutation({
    mutationFn: async (id) => api.post(`/recommendations/${id}/dismiss`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['my-recommendations'] }),
    onError: (err) => showNotice(apiError(err, 'Failed to dismiss the recommendation.'), 'error'),
  })

  const employees = asList(employeePayload)
  const reviewList = asList(reviews)
  const cycleList = asList(cycles)
  const reviewSummary = reviews?.summary || {}
  const cycleSummary = cycles?.summary || {}

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refreshReviews = () => queryClient.invalidateQueries({ queryKey: ['performance-reviews'] })
  const refreshCycles = () => queryClient.invalidateQueries({ queryKey: ['performance-cycles'] })
  const refreshReviewDetails = () => queryClient.invalidateQueries({ queryKey: ['performance-review-details'] })

  const resetReviewForm = () => {
    setReviewForm(emptyReviewForm)
    setReviewFormError('')
    setEditingReviewId(null)
    setReviewModal(false)
  }

  const resetCycleForm = () => {
    setCycleForm(emptyCycleForm)
    setCycleFormError('')
    setEditingCycleId(null)
    setCycleModal(false)
  }

  const createReview = useMutation({
    mutationFn: (payload) => api.post('/performance-reviews', payload),
    onSuccess: () => { refreshReviews(); resetReviewForm(); showNotice('Review created successfully.') },
    onError: (err) => setReviewFormError(apiError(err, 'Failed to create review.')),
  })

  const updateReview = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/performance-reviews/${id}`, payload),
    onSuccess: () => { refreshReviews(); refreshReviewDetails(); resetReviewForm(); setDetailId(null); showNotice('Review updated successfully.') },
    onError: (err) => setReviewFormError(apiError(err, 'Failed to update review.')),
  })

  const archiveReview = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/performance-reviews/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshReviews(); setDetailId(null); showNotice('Review archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive review.'), 'error'),
  })

  const restoreReview = useMutation({
    mutationFn: (id) => api.post(`/performance-reviews/${id}/restore`),
    onSuccess: () => { refreshReviews(); refreshReviewDetails(); showNotice('Review restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore review.'), 'error'),
  })

  const createCycle = useMutation({
    mutationFn: (payload) => api.post('/performance-cycles', payload),
    onSuccess: () => { refreshCycles(); resetCycleForm(); showNotice('Cycle created successfully.') },
    onError: (err) => setCycleFormError(apiError(err, 'Failed to create cycle.')),
  })

  const updateCycle = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/performance-cycles/${id}`, payload),
    onSuccess: () => { refreshCycles(); resetCycleForm(); showNotice('Cycle updated successfully.') },
    onError: (err) => setCycleFormError(apiError(err, 'Failed to update cycle.')),
  })

  const archiveCycle = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/performance-cycles/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshCycles(); showNotice('Cycle archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive cycle.'), 'error'),
  })

  const restoreCycle = useMutation({
    mutationFn: (id) => api.post(`/performance-cycles/${id}/restore`),
    onSuccess: () => { refreshCycles(); showNotice('Cycle restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore cycle.'), 'error'),
  })

  const addFeedback = useMutation({
    mutationFn: (payload) => api.post(`/performance-reviews/${detailId}/feedbacks`, payload),
    onSuccess: () => { refreshReviewDetails(); refreshReviews(); showNotice('Feedback submitted.') },
    onError: (err) => showNotice(apiError(err, 'Failed to submit feedback.'), 'error'),
  })

  const addAssessor = useMutation({
    mutationFn: (payload) => api.post(`/performance-reviews/${detailId}/assessors`, payload),
    onSuccess: () => { refreshReviewDetails(); refreshReviews(); showNotice('Assessor added.') },
    onError: (err) => showNotice(apiError(err, 'Failed to add assessor.'), 'error'),
  })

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
    setDetailId(null)
  }

  const startCycleEdit = (cycle) => {
    setCycleForm({
      name: cycle.name,
      start_date: cycle.start_date ? String(cycle.start_date).slice(0, 10) : '',
      end_date: cycle.end_date ? String(cycle.end_date).slice(0, 10) : '',
      status: cycle.status,
    })
    setEditingCycleId(cycle.id)
    setCycleFormError('')
    setCycleModal(true)
  }

  const submitReview = (event) => {
    event.preventDefault()
    setReviewFormError('')
    const payload = {
      ...reviewForm,
      manager_id: user?.id,
      performance_cycle_id: Number(reviewForm.performance_cycle_id),
      employee_id: Number(reviewForm.employee_id),
      overall_score: reviewForm.overall_score === '' ? null : Number(reviewForm.overall_score),
    }
    if (editingReviewId) updateReview.mutate({ id: editingReviewId, payload })
    else createReview.mutate(payload)
  }

  const submitCycle = (event) => {
    event.preventDefault()
    setCycleFormError('')
    if (editingCycleId) updateCycle.mutate({ id: editingCycleId, payload: cycleForm })
    else createCycle.mutate(cycleForm)
  }

  const updateReviewFilter = (key, value) => setReviewFilters((current) => ({ ...current, [key]: value }))
  const clearReviewFilters = () => { setReviewSearchInput(''); setReviewSearch(''); setReviewFilters(emptyReviewFilters) }

  const updateCycleFilter = (key, value) => setCycleFilters((current) => ({ ...current, [key]: value }))
  const clearCycleFilters = () => { setCycleSearchInput(''); setCycleSearch(''); setCycleFilters(emptyCycleFilters) }

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'review') archiveReview.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'cycle') archiveCycle.mutate({ id: deleteTarget.id, reason })
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    if (restoreTarget.type === 'review') restoreReview.mutate(restoreTarget.id)
    else if (restoreTarget.type === 'cycle') restoreCycle.mutate(restoreTarget.id)
    setRestoreTarget(null)
  }

  const summaryForReviews = [
    { label: 'Total reviews', value: reviewSummary.total ?? 0, icon: 'fa-clipboard-list', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Pending', value: reviewSummary.pending ?? 0, icon: 'fa-hourglass-half', tone: 'bg-amber-50 text-amber-700' },
    { label: 'Self review', value: reviewSummary.self_review ?? 0, icon: 'fa-user-pen', tone: 'bg-blue-50 text-blue-700' },
    { label: 'Manager review', value: reviewSummary.manager_review ?? 0, icon: 'fa-user-tie', tone: 'bg-purple-50 text-purple-700' },
    { label: 'Completed', value: reviewSummary.completed ?? 0, icon: 'fa-circle-check', tone: 'bg-emerald-50 text-emerald-700' },
  ]

  const summaryForCycles = [
    { label: 'Total cycles', value: cycleSummary.total ?? 0, icon: 'fa-rotate', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Planning', value: cycleSummary.planning ?? 0, icon: 'fa-pen-ruler', tone: 'bg-slate-50 text-slate-600' },
    { label: 'Active', value: cycleSummary.active ?? 0, icon: 'fa-play', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Closed', value: cycleSummary.closed ?? 0, icon: 'fa-lock', tone: 'bg-blue-50 text-blue-700' },
  ]

  const isKpi = activeTab === 'kpis'
  const loading = activeTab === 'reviews' ? reviewsLoading : activeTab === 'cycles' ? cyclesLoading : false
  const errorObj = activeTab === 'reviews' ? reviewsErrorObj : activeTab === 'cycles' ? cyclesErrorObj : null
  const isError = activeTab === 'reviews' ? reviewsError : activeTab === 'cycles' ? cyclesError : false
  const currentList = activeTab === 'reviews' ? reviewList : activeTab === 'cycles' ? cycleList : []
  const currentData = activeTab === 'reviews' ? reviews : activeTab === 'cycles' ? cycles : null
  const setCurrentPage = activeTab === 'reviews' ? setReviewPage : setCyclePage
  const summaryCards = activeTab === 'reviews' ? summaryForReviews : activeTab === 'cycles' ? summaryForCycles : []

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Performance</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{canManage ? 'Performance Management' : 'My performance'}</h1>
            <p className="mt-1 text-sm text-slate-500">{canManage ? 'Manage review cycles, employee evaluations, and 360° feedback.' : 'Your reviews, feedback, and results.'}</p>
          </div>
          {canManage && activeTab !== 'kpis' && (
            <button
              type="button"
              onClick={() => {
                if (activeTab === 'reviews') { resetReviewForm(); setReviewModal(true) }
                else { resetCycleForm(); setCycleModal(true) }
              }}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              {activeTab === 'reviews' ? 'Create review' : 'Create cycle'}
            </button>
          )}
        </header>

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        {!canManage && recommendations.length > 0 && (
          <section aria-labelledby="next-steps-heading" className="rounded-xl border border-blue-200 bg-blue-50/50 p-4">
            <div className="flex items-center justify-between">
              <h2 id="next-steps-heading" className="text-sm font-semibold text-blue-900">
                <i className="fa-solid fa-route mr-2" aria-hidden="true" />
                Your next steps
              </h2>
              <span className="text-xs text-blue-500">{recommendations.length}</span>
            </div>
            <ul className="mt-3 space-y-2">
              {recommendations.map((rec) => (
                <li key={rec.id} className="flex flex-col gap-2 rounded-lg border border-blue-100 bg-white p-3 sm:flex-row sm:items-center sm:justify-between">
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-slate-900">
                      {rec.title}
                      <span className="ml-2 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-brand-blue">
                        {rec.course_id ? 'Course' : 'Training'}
                      </span>
                    </p>
                    <p className="mt-1 text-xs text-slate-500">{rec.reason}</p>
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    {rec.course_id && (
                      <Link
                        to={`/learning?course=${rec.course_id}`}
                        onClick={() => acceptRecommendation.mutate(rec.id)}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                      >
                        <i className="fa-solid fa-play" aria-hidden="true" />Start
                      </Link>
                    )}
                    {rec.training_id && (
                      <button
                        type="button"
                        onClick={() => acceptRecommendation.mutate(rec.id)}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                      >
                        <i className="fa-solid fa-check" aria-hidden="true" />Plan to attend
                      </button>
                    )}
                    <button
                      type="button"
                      onClick={() => dismissRecommendation.mutate(rec.id)}
                      className="text-xs font-medium text-slate-400 hover:text-slate-600"
                    >
                      Dismiss
                    </button>
                  </div>
                </li>
              ))}
            </ul>
          </section>
        )}

        <div className="flex items-center gap-4 border-b border-slate-200">
          {['reviews', 'cycles', 'kpis'].map((tab) => (
            <button
              key={tab}
              onClick={() => setActiveTab(tab)}
              className={`pb-2 text-sm font-medium transition-colors ${
                activeTab === tab
                  ? 'border-b-2 border-brand-blue text-brand-blue'
                  : 'text-slate-500 hover:text-slate-700'
              }`}
            >
              {tab === 'reviews' ? 'Reviews' : tab === 'cycles' ? 'Cycles' : 'KPIs'}
            </button>
          ))}
        </div>

        {isKpi && (
          <KpiPanel employees={employees} canManage={canManage} />
        )}

        {!isKpi && (<>
          <section className={`grid grid-cols-2 gap-3 ${activeTab === 'reviews' ? 'lg:grid-cols-5' : 'lg:grid-cols-4'}`} aria-label={activeTab === 'reviews' ? 'Review summary' : 'Cycle summary'}>
          {summaryCards.map((card) => (
            <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={loading} />
          ))}
        </section>

        <section aria-labelledby="performance-list-heading">
          <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
              <h2 id="performance-list-heading" className="text-base font-semibold text-slate-900">
                {activeTab === 'reviews' ? 'Review portfolio' : 'Cycle portfolio'}
              </h2>
              <p className="mt-0.5 text-xs text-slate-500">{currentData?.total ?? 0} matching {activeTab}</p>
            </div>
            <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_auto]">
              <label className="relative">
                <span className="sr-only">Search {activeTab}</span>
                <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                <input
                  type="search"
                  value={activeTab === 'reviews' ? reviewSearchInput : cycleSearchInput}
                  onChange={(event) => activeTab === 'reviews' ? setReviewSearchInput(event.target.value) : setCycleSearchInput(event.target.value)}
                  placeholder={`Search ${activeTab}`}
                  className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </label>
              <select aria-label={`Filter by status`} value={activeTab === 'reviews' ? reviewFilters.status : cycleFilters.status} onChange={(event) => activeTab === 'reviews' ? updateReviewFilter('status', event.target.value) : updateCycleFilter('status', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                <option value="">All statuses</option>
                {(activeTab === 'reviews' ? Object.entries(reviewStatuses) : Object.entries(cycleStatuses)).map(([key, option]) => (
                  <option key={key} value={key}>{option.label}</option>
                ))}
              </select>
              {activeTab === 'reviews' && (
                <select aria-label="Filter by cycle" value={reviewFilters.performance_cycle_id} onChange={(event) => updateReviewFilter('performance_cycle_id', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                  <option value="">All cycles</option>
                  {cycleList.map((cycle) => (
                    <option key={cycle.id} value={cycle.id}>{cycle.name}</option>
                  ))}
                </select>
              )}
              <button
                type="button"
                onClick={activeTab === 'reviews' ? clearReviewFilters : clearCycleFilters}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear
              </button>
            </div>
            </div>
            <div className="mt-4 max-w-sm"><ArchiveTabs value={activeTab === 'reviews' ? reviewArchived : cycleArchived} onChange={(value) => { if (activeTab === 'reviews') { setReviewArchived(value); setReviewPage(1) } else { setCycleArchived(value); setCyclePage(1) } }} label={`${activeTab} archive filter`} /></div>
          </div>

          {isError ? (
            <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
              <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-900">Could not load {activeTab}</h3>
              <p className="mt-1 text-sm text-slate-500">{apiError(errorObj, 'Please try again.')}</p>
              <button type="button" onClick={() => activeTab === 'reviews' ? refetchReviews() : refetchCycles()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
            </div>
          ) : loading ? (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label={`Loading ${activeTab}`}>
              {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-64 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
            </div>
          ) : currentList.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
              <i className="fa-solid fa-clipboard-list text-3xl text-slate-300" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-800">No {activeTab} found</h3>
              <p className="mt-1 text-sm text-slate-500">Create one or adjust the current filters.</p>
            </div>
          ) : activeTab === 'reviews' ? (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {reviewList.map((review) => (
                <PerformanceReviewCard
                  key={review.id}
                  review={review}
                  canManage={canManage}
                  onView={(item) => setDetailId(item.id)}
                  onEdit={startReviewEdit}
                  onDelete={(item) => setDeleteTarget({ type: 'review', id: item.id, name: reviewEmployeeName(item) })}
                  onRestore={(item) => setRestoreTarget({ type: 'review', id: item.id, name: reviewEmployeeName(item) })}
                />
              ))}
            </div>
          ) : (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {cycleList.map((cycle) => (
                <PerformanceCycleCard
                  key={cycle.id}
                  cycle={cycle}
                  canManage={canManage}
                  onEdit={startCycleEdit}
                  onDelete={(item) => setDeleteTarget({ type: 'cycle', id: item.id, name: item.name })}
                  onRestore={(item) => setRestoreTarget({ type: 'cycle', id: item.id, name: item.name })}
                />
              ))}
            </div>
          )}
          {activeTab === 'reviews' && reviewsFetching && !reviewsLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing reviews...</p>}
          {activeTab === 'cycles' && cyclesFetching && !cyclesLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing cycles...</p>}
          <div className="mt-4">
            <Pagination currentPage={currentData?.current_page || 1} lastPage={currentData?.last_page || 1} total={currentData?.total || 0} from={currentData?.from || 0} to={currentData?.to || 0} onPageChange={setCurrentPage} />
          </div>
        </section>
        </>)}
      </div>

      <Modal isOpen={reviewModal} onClose={resetReviewForm} title={editingReviewId ? 'Edit performance review' : 'Create performance review'}>
        <PerformanceReviewForm
          form={reviewForm}
          setForm={setReviewForm}
          formError={reviewFormError}
          editingId={editingReviewId}
          cycles={cycleList}
          employees={employees}
          employeesLoading={employeePayload === undefined}
          user={user}
          isPending={createReview.isPending || updateReview.isPending}
          onSubmit={submitReview}
          onCancel={resetReviewForm}
        />
      </Modal>

      <Modal isOpen={cycleModal} onClose={resetCycleForm} title={editingCycleId ? 'Edit performance cycle' : 'Create performance cycle'}>
        <PerformanceCycleForm
          form={cycleForm}
          setForm={setCycleForm}
          formError={cycleFormError}
          editingId={editingCycleId}
          isPending={createCycle.isPending || updateCycle.isPending}
          onSubmit={submitCycle}
          onCancel={resetCycleForm}
        />
      </Modal>

      <Modal isOpen={detailId !== null} onClose={() => setDetailId(null)} title="Review details">
        <PerformanceReviewDetails
          review={reviewDetails}
          isLoading={detailsLoading}
          employees={employees}
          canManage={canManage}
          onEdit={startReviewEdit}
          onDelete={(item) => setDeleteTarget({ type: 'review', id: item.id, name: reviewEmployeeName(item) })}
          onRestore={(item) => { setDetailId(null); setRestoreTarget({ type: 'review', id: item.id, name: reviewEmployeeName(item) }) }}
          onAddFeedback={addFeedback.mutate}
          onAddAssessor={addAssessor.mutate}
          feedbackPending={addFeedback.isPending}
          assessorPending={addAssessor.isPending}
        />
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title={deleteTarget?.type === 'review' ? 'Archive review' : 'Archive cycle'}
        message={`Archive ${deleteTarget?.type === 'review' ? `review for ${deleteTarget?.name || 'this employee'}` : `"${deleteTarget?.name || ''}"`}? You can restore it later from the Archived view.`}
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />
      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        title={restoreTarget?.type === 'review' ? 'Restore review' : 'Restore cycle'}
        message={`Restore ${restoreTarget?.type === 'review' ? `the review for ${restoreTarget?.name || 'this employee'}` : `"${restoreTarget?.name || ''}"`}? It returns to the active list.`}
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </MainLayout>
  )
}
