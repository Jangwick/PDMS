import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import RecognitionCard from '../components/recognition/RecognitionCard'
import BadgeCard from '../components/recognition/BadgeCard'
import RecognitionCategoryCard from '../components/recognition/RecognitionCategoryCard'
import RecognitionForm from '../components/recognition/RecognitionForm'
import BadgeForm from '../components/recognition/BadgeForm'
import RecognitionCategoryForm from '../components/recognition/RecognitionCategoryForm'
import GrantAwardForm from '../components/recognition/GrantAwardForm'
import AwardRecipients from '../components/recognition/AwardRecipients'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { recognitionStatuses, toDateTimeLocal } from '../lib/recognition'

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

const initialRecognitionForm = {
  from_employee_id: '',
  to_employee_id: '',
  recognition_category_id: '',
  badge_id: '',
  title: '',
  description: '',
  points: '',
  status: 'pending',
  recognized_at: '',
}

const initialBadgeForm = {
  name: '',
  description: '',
  icon: '',
  criteria: '',
  points: '',
}

const initialCategoryForm = {
  name: '',
  description: '',
  points: '',
}

export default function SocialRecognition() {
  const queryClient = useQueryClient()
  const { roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))

  const [activeTab, setActiveTab] = useState('recognitions')

  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')

  const [statusFilter, setStatusFilter] = useState('')
  const [fromEmployeeFilter, setFromEmployeeFilter] = useState('')
  const [toEmployeeFilter, setToEmployeeFilter] = useState('')
  const [categoryFilter, setCategoryFilter] = useState('')
  const [badgeFilter, setBadgeFilter] = useState('')

  const [recognitionModal, setRecognitionModal] = useState(false)
  const [badgeModal, setBadgeModal] = useState(false)
  const [categoryModal, setCategoryModal] = useState(false)

  const [editingRecognitionId, setEditingRecognitionId] = useState(null)
  const [editingBadgeId, setEditingBadgeId] = useState(null)
  const [editingCategoryId, setEditingCategoryId] = useState(null)

  const [recognitionForm, setRecognitionForm] = useState(initialRecognitionForm)
  const [badgeForm, setBadgeForm] = useState(initialBadgeForm)
  const [categoryForm, setCategoryForm] = useState(initialCategoryForm)

  const [recognitionError, setRecognitionError] = useState('')
  const [badgeError, setBadgeError] = useState('')
  const [categoryError, setCategoryError] = useState('')

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [archived, setArchived] = useState('0')
  // The badge or category being granted: { type: 'badge' | 'category', item }.
  const [grantTarget, setGrantTarget] = useState(null)
  const [grantError, setGrantError] = useState('')
  // The badge or category whose recipients are listed, in the same shape.
  const [recipientsTarget, setRecipientsTarget] = useState(null)

  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  useEffect(() => { setPage(1) }, [statusFilter, fromEmployeeFilter, toEmployeeFilter, categoryFilter, badgeFilter, activeTab, archived])

  const recognitionParams = useMemo(() => {
    const query = new URLSearchParams({ page: String(page), archived })
    if (search) query.set('search', search)
    if (statusFilter) query.set('status', statusFilter)
    if (fromEmployeeFilter) query.set('from_employee_id', fromEmployeeFilter)
    if (toEmployeeFilter) query.set('to_employee_id', toEmployeeFilter)
    if (categoryFilter) query.set('recognition_category_id', categoryFilter)
    if (badgeFilter) query.set('badge_id', badgeFilter)
    return query.toString()
  }, [page, search, statusFilter, fromEmployeeFilter, toEmployeeFilter, categoryFilter, badgeFilter, archived])

  const badgeParams = useMemo(() => {
    const query = new URLSearchParams({ page: String(page), archived })
    if (search) query.set('search', search)
    return query.toString()
  }, [page, search, archived])

  const categoryParams = useMemo(() => {
    const query = new URLSearchParams({ page: String(page), archived })
    if (search) query.set('search', search)
    return query.toString()
  }, [page, search, archived])

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const {
    data: recognitions,
    isLoading: recLoading,
    isFetching: recFetching,
    isError: recError,
    error: recErrorObj,
    refetch: refetchRecognitions,
  } = useQuery({
    queryKey: ['recognitions', page, search, statusFilter, { from_employee_id: fromEmployeeFilter, to_employee_id: toEmployeeFilter, recognition_category_id: categoryFilter, badge_id: badgeFilter }, archived],
    queryFn: async () => (await api.get(`/recognitions?${recognitionParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const {
    data: badges,
    isLoading: badgesLoading,
    isFetching: badgesFetching,
    isError: badgesError,
    error: badgesErrorObj,
    refetch: refetchBadges,
  } = useQuery({
    queryKey: ['badges', page, search, archived],
    queryFn: async () => (await api.get(`/badges?${badgeParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const {
    data: categories,
    isLoading: categoriesLoading,
    isFetching: categoriesFetching,
    isError: categoriesError,
    error: categoriesErrorObj,
    refetch: refetchCategories,
  } = useQuery({
    queryKey: ['recognition-categories', page, search, archived],
    queryFn: async () => (await api.get(`/recognition-categories?${categoryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: employeeSelect } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  const recognitionList = asList(recognitions)
  const badgeList = asList(badges)
  const categoryList = asList(categories)
  const employeeList = asList(employeeSelect)

  const currentData = activeTab === 'recognitions' ? recognitions : activeTab === 'badges' ? badges : categories
  const currentList = activeTab === 'recognitions' ? recognitionList : activeTab === 'badges' ? badgeList : categoryList
  const currentLoading = activeTab === 'recognitions' ? recLoading : activeTab === 'badges' ? badgesLoading : categoriesLoading
  const currentFetching = activeTab === 'recognitions' ? recFetching : activeTab === 'badges' ? badgesFetching : categoriesFetching
  const currentError = activeTab === 'recognitions' ? recError : activeTab === 'badges' ? badgesError : categoriesError
  const currentErrorObj = activeTab === 'recognitions' ? recErrorObj : activeTab === 'badges' ? badgesErrorObj : categoriesErrorObj
  const currentRefetch = activeTab === 'recognitions' ? refetchRecognitions : activeTab === 'badges' ? refetchBadges : refetchCategories
  const currentSummary = currentData?.summary || {}

  const refreshAll = () => {
    queryClient.invalidateQueries({ queryKey: ['recognitions'] })
    queryClient.invalidateQueries({ queryKey: ['badges'] })
    queryClient.invalidateQueries({ queryKey: ['recognition-categories'] })
  }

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

  const resetCategoryForm = () => {
    setCategoryForm(initialCategoryForm)
    setCategoryError('')
    setEditingCategoryId(null)
    setCategoryModal(false)
  }

  const createRecognition = useMutation({
    mutationFn: (payload) => api.post('/recognitions', payload),
    onSuccess: () => { refreshAll(); resetRecognitionForm(); showNotice('Recognition created successfully.') },
    onError: (err) => setRecognitionError(apiError(err, 'Failed to create recognition.')),
  })

  // A grant is an approved recognition carrying the badge or the category.
  const grantAward = useMutation({
    mutationFn: (payload) => api.post('/recognitions', payload),
    onSuccess: () => { refreshAll(); showNotice(`${grantTarget?.item.name} granted.`); setGrantTarget(null) },
    onError: (err) => setGrantError(apiError(err, 'Could not grant it. Please try again.')),
  })

  const updateRecognition = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/recognitions/${id}`, payload),
    onSuccess: () => { refreshAll(); resetRecognitionForm(); showNotice('Recognition updated successfully.') },
    onError: (err) => setRecognitionError(apiError(err, 'Failed to update recognition.')),
  })

  const archiveRecognition = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/recognitions/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Recognition archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive recognition.'), 'error'),
  })

  const restoreRecognition = useMutation({
    mutationFn: (id) => api.post(`/recognitions/${id}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Recognition restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore recognition.'), 'error'),
  })

  const approveRecognition = useMutation({
    mutationFn: (id) => api.post(`/recognitions/${id}/approve`),
    onSuccess: () => { refreshAll(); showNotice('Recognition approved.') },
    onError: (err) => showNotice(apiError(err, 'Failed to approve recognition.'), 'error'),
  })

  const rejectRecognition = useMutation({
    mutationFn: (id) => api.post(`/recognitions/${id}/reject`),
    onSuccess: () => { refreshAll(); showNotice('Recognition rejected.') },
    onError: (err) => showNotice(apiError(err, 'Failed to reject recognition.'), 'error'),
  })

  const createBadge = useMutation({
    mutationFn: (payload) => api.post('/badges', payload),
    onSuccess: () => { refreshAll(); resetBadgeForm(); showNotice('Badge created successfully.') },
    onError: (err) => setBadgeError(apiError(err, 'Failed to create badge.')),
  })

  const updateBadge = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/badges/${id}`, payload),
    onSuccess: () => { refreshAll(); resetBadgeForm(); showNotice('Badge updated successfully.') },
    onError: (err) => setBadgeError(apiError(err, 'Failed to update badge.')),
  })

  const archiveBadge = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/badges/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Badge archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive badge.'), 'error'),
  })

  const restoreBadge = useMutation({
    mutationFn: (id) => api.post(`/badges/${id}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Badge restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore badge.'), 'error'),
  })

  const createCategory = useMutation({
    mutationFn: (payload) => api.post('/recognition-categories', payload),
    onSuccess: () => { refreshAll(); resetCategoryForm(); showNotice('Category created successfully.') },
    onError: (err) => setCategoryError(apiError(err, 'Failed to create category.')),
  })

  const updateCategory = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/recognition-categories/${id}`, payload),
    onSuccess: () => { refreshAll(); resetCategoryForm(); showNotice('Category updated successfully.') },
    onError: (err) => setCategoryError(apiError(err, 'Failed to update category.')),
  })

  const archiveCategory = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/recognition-categories/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Category archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive category.'), 'error'),
  })

  const restoreCategory = useMutation({
    mutationFn: (id) => api.post(`/recognition-categories/${id}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Category restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore category.'), 'error'),
  })

  const startRecognitionEdit = (rec) => {
    setRecognitionForm({
      from_employee_id: rec.from_employee_id,
      to_employee_id: rec.to_employee_id,
      recognition_category_id: rec.recognition_category_id || '',
      badge_id: rec.badge_id || '',
      title: rec.title || '',
      description: rec.description || '',
      points: rec.points ?? '',
      status: rec.status || 'pending',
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

  const startCategoryEdit = (category) => {
    setCategoryForm({
      name: category.name,
      description: category.description || '',
      points: category.points ?? '',
    })
    setEditingCategoryId(category.id)
    setCategoryError('')
    setCategoryModal(true)
  }

  const submitRecognition = (event) => {
    event.preventDefault()
    setRecognitionError('')
    const payload = {
      ...recognitionForm,
      from_employee_id: Number(recognitionForm.from_employee_id),
      to_employee_id: Number(recognitionForm.to_employee_id),
      recognition_category_id: recognitionForm.recognition_category_id ? Number(recognitionForm.recognition_category_id) : null,
      badge_id: recognitionForm.badge_id ? Number(recognitionForm.badge_id) : null,
      points: recognitionForm.points ? Number(recognitionForm.points) : 0,
      recognized_at: recognitionForm.recognized_at || null,
    }
    if (editingRecognitionId) updateRecognition.mutate({ id: editingRecognitionId, payload })
    else createRecognition.mutate(payload)
  }

  const submitBadge = (event) => {
    event.preventDefault()
    setBadgeError('')
    const payload = {
      ...badgeForm,
      points: badgeForm.points ? Number(badgeForm.points) : 0,
    }
    if (editingBadgeId) updateBadge.mutate({ id: editingBadgeId, payload })
    else createBadge.mutate(payload)
  }

  const submitCategory = (event) => {
    event.preventDefault()
    setCategoryError('')
    const payload = {
      ...categoryForm,
      points: categoryForm.points ? Number(categoryForm.points) : 0,
    }
    if (editingCategoryId) updateCategory.mutate({ id: editingCategoryId, payload })
    else createCategory.mutate(payload)
  }

  const handleDeleteRecognition = (rec) => setDeleteTarget({ type: 'recognition', id: rec.id, name: rec.title })
  const handleDeleteBadge = (badge) => setDeleteTarget({ type: 'badge', id: badge.id, name: badge.name })
  const handleDeleteCategory = (category) => setDeleteTarget({ type: 'category', id: category.id, name: category.name })

  const handleRestoreRecognition = (rec) => setRestoreTarget({ type: 'recognition', id: rec.id, name: rec.title })
  const handleRestoreBadge = (badge) => setRestoreTarget({ type: 'badge', id: badge.id, name: badge.name })
  const handleRestoreCategory = (category) => setRestoreTarget({ type: 'category', id: category.id, name: category.name })

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'recognition') archiveRecognition.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'badge') archiveBadge.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'category') archiveCategory.mutate({ id: deleteTarget.id, reason })
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    if (restoreTarget.type === 'recognition') restoreRecognition.mutate(restoreTarget.id)
    else if (restoreTarget.type === 'badge') restoreBadge.mutate(restoreTarget.id)
    else if (restoreTarget.type === 'category') restoreCategory.mutate(restoreTarget.id)
    setRestoreTarget(null)
  }

  const clearFilters = () => {
    setSearchInput('')
    setSearch('')
    setStatusFilter('')
    setFromEmployeeFilter('')
    setToEmployeeFilter('')
    setCategoryFilter('')
    setBadgeFilter('')
    setPage(1)
  }

  const tabs = [
    { key: 'recognitions', label: 'Recognitions' },
    { key: 'badges', label: 'Badges' },
    { key: 'categories', label: 'Categories' },
  ]

  const summaryCards = {
    recognitions: [
      { label: 'Total', value: currentSummary.total ?? 0, icon: 'fa-hand-holding-heart', tone: 'bg-slate-100 text-slate-700' },
      { label: 'Pending', value: currentSummary.pending ?? 0, icon: 'fa-clock', tone: 'bg-amber-50 text-amber-700' },
      { label: 'Approved', value: currentSummary.approved ?? 0, icon: 'fa-check-circle', tone: 'bg-emerald-50 text-emerald-700' },
      { label: 'Rejected', value: currentSummary.rejected ?? 0, icon: 'fa-xmark-circle', tone: 'bg-red-50 text-red-700' },
      { label: 'Points', value: currentSummary.total_points ?? 0, icon: 'fa-star', tone: 'bg-blue-50 text-blue-700' },
    ],
    badges: [
      { label: 'Total badges', value: currentSummary.total ?? 0, icon: 'fa-award', tone: 'bg-amber-50 text-amber-700' },
      { label: 'Awarded', value: currentSummary.awarded ?? 0, icon: 'fa-medal', tone: 'bg-emerald-50 text-emerald-700' },
      { label: 'Points', value: currentSummary.total_points ?? 0, icon: 'fa-star', tone: 'bg-blue-50 text-blue-700' },
    ],
    categories: [
      { label: 'Total categories', value: currentSummary.total ?? 0, icon: 'fa-tags', tone: 'bg-blue-50 text-blue-700' },
      { label: 'Recognitions', value: currentSummary.recognitions ?? 0, icon: 'fa-hand-holding-heart', tone: 'bg-slate-100 text-slate-700' },
      { label: 'Points', value: currentSummary.total_points ?? 0, icon: 'fa-star', tone: 'bg-amber-50 text-amber-700' },
    ],
  }

  const renderContent = () => {
    if (currentError) {
      return (
        <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
          <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-900">Could not load {activeTab}</h3>
          <p className="mt-1 text-sm text-slate-500">{apiError(currentErrorObj, 'Please try again.')}</p>
          <button type="button" onClick={currentRefetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
        </div>
      )
    }

    if (currentLoading) {
      return (
        <div className="grid grid-cols-1 gap-4" aria-label={`Loading ${activeTab}`}>
          {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-40 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
        </div>
      )
    }

    if (currentList.length === 0) {
      return (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
          <i className={`fa-solid ${activeTab === 'recognitions' ? 'fa-hand-holding-heart' : activeTab === 'badges' ? 'fa-award' : 'fa-tags'} text-3xl text-slate-300`} aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-800">No {activeTab} found</h3>
          <p className="mt-1 text-sm text-slate-500">Create one or adjust the current filters.</p>
        </div>
      )
    }

    if (activeTab === 'recognitions') {
      return (
        <div className="space-y-3">
          {recognitionList.map((rec) => (
            <RecognitionCard
              key={rec.id}
              recognition={rec}
              canManage={canManage}
              onEdit={startRecognitionEdit}
              onDelete={handleDeleteRecognition}
              onRestore={handleRestoreRecognition}
              onApprove={() => approveRecognition.mutate(rec.id)}
              onReject={() => rejectRecognition.mutate(rec.id)}
            />
          ))}
        </div>
      )
    }

    if (activeTab === 'badges') {
      return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {badgeList.map((badge) => (
            <BadgeCard key={badge.id} badge={badge} canManage={canManage} onEdit={startBadgeEdit} onDelete={handleDeleteBadge} onRestore={handleRestoreBadge} onGrant={(item) => { setGrantError(''); setGrantTarget({ type: 'badge', item }) }} onShowRecipients={(item) => setRecipientsTarget({ type: 'badge', item })} />
          ))}
        </div>
      )
    }

    return (
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {categoryList.map((category) => (
          <RecognitionCategoryCard key={category.id} category={category} canManage={canManage} onEdit={startCategoryEdit} onDelete={handleDeleteCategory} onRestore={handleRestoreCategory} onGrant={(item) => { setGrantError(''); setGrantTarget({ type: 'category', item }) }} onShowRecipients={(item) => setRecipientsTarget({ type: 'category', item })} />
        ))}
      </div>
    )
  }

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Culture</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Social Recognition</h1>
            <p className="mt-1 text-sm text-slate-500">Recognize employee contributions, manage badges, and organize categories.</p>
          </div>
          {canManage && (
            <button
              type="button"
              onClick={() => {
                if (activeTab === 'recognitions') { resetRecognitionForm(); setRecognitionModal(true) }
                else if (activeTab === 'badges') { resetBadgeForm(); setBadgeModal(true) }
                else { resetCategoryForm(); setCategoryModal(true) }
              }}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              {activeTab === 'recognitions' ? 'New recognition' : activeTab === 'badges' ? 'Add badge' : 'Add category'}
            </button>
          )}
        </header>

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        <section aria-label={`${activeTab} summary`} className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {summaryCards[activeTab].map((card) => (
            <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={currentLoading} />
          ))}
        </section>

        <div className="flex items-center gap-2 border-b border-slate-200">
          {tabs.map((tab) => (
            <button
              key={tab.key}
              onClick={() => setActiveTab(tab.key)}
              className={`border-b-2 pb-2 text-sm font-semibold transition-colors ${
                activeTab === tab.key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-700'
              }`}
            >
              {tab.label}
            </button>
          ))}
        </div>

        <section aria-labelledby="recognition-list-heading">
          <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
              <h2 id="recognition-list-heading" className="text-base font-semibold text-slate-900 capitalize">{activeTab}</h2>
              <p className="mt-0.5 text-xs text-slate-500">{currentData?.total ?? 0} matching {activeTab}</p>
            </div>
            <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[1.5fr_repeat(4,1fr)_auto]">
              <label className="relative">
                <span className="sr-only">Search {activeTab}</span>
                <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                <input
                  type="search"
                  value={searchInput}
                  onChange={(event) => setSearchInput(event.target.value)}
                  placeholder={`Search ${activeTab}`}
                  className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </label>

              {activeTab === 'recognitions' && (
                <>
                  <select
                    aria-label="Filter by status"
                    value={statusFilter}
                    onChange={(event) => setStatusFilter(event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All statuses</option>
                    {Object.entries(recognitionStatuses).map(([key, option]) => (
                      <option key={key} value={key}>
                        {option.label}
                      </option>
                    ))}
                  </select>
                  <select
                    aria-label="From employee"
                    value={fromEmployeeFilter}
                    onChange={(event) => setFromEmployeeFilter(event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">From anyone</option>
                    {employeeList.map((emp) => (
                      <option key={emp.id} value={emp.id}>
                        {emp.user?.name}
                      </option>
                    ))}
                  </select>
                  <select
                    aria-label="To employee"
                    value={toEmployeeFilter}
                    onChange={(event) => setToEmployeeFilter(event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">To anyone</option>
                    {employeeList.map((emp) => (
                      <option key={emp.id} value={emp.id}>
                        {emp.user?.name}
                      </option>
                    ))}
                  </select>
                  <select
                    aria-label="Filter by category"
                    value={categoryFilter}
                    onChange={(event) => setCategoryFilter(event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All categories</option>
                    {categoryList.map((cat) => (
                      <option key={cat.id} value={cat.id}>
                        {cat.name}
                      </option>
                    ))}
                  </select>
                  <select
                    aria-label="Filter by badge"
                    value={badgeFilter}
                    onChange={(event) => setBadgeFilter(event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All badges</option>
                    {badgeList.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.name}
                      </option>
                    ))}
                  </select>
                </>
              )}

              <button
                type="button"
                onClick={clearFilters}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear
              </button>
            </div>
            </div>
            <div className="mt-4 max-w-sm"><ArchiveTabs value={archived} onChange={setArchived} label={`${activeTab} archive filter`} /></div>
          </div>

          {renderContent()}

          {currentFetching && !currentLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing {activeTab}...</p>}

          <div className="mt-4">
            <Pagination
              currentPage={currentData?.current_page || 1}
              lastPage={currentData?.last_page || 1}
              total={currentData?.total || 0}
              from={currentData?.from || 0}
              to={currentData?.to || 0}
              onPageChange={setPage}
            />
          </div>
        </section>
      </div>

      <Modal isOpen={recognitionModal} onClose={resetRecognitionForm} title={editingRecognitionId ? 'Edit recognition' : 'New recognition'}>
        <RecognitionForm
          form={recognitionForm}
          setForm={setRecognitionForm}
          formError={recognitionError}
          editingId={editingRecognitionId}
          isPending={createRecognition.isPending || updateRecognition.isPending}
          employees={employeeList}
          categories={categoryList}
          badges={badgeList}
          onSubmit={submitRecognition}
          onCancel={resetRecognitionForm}
        />
      </Modal>

      <Modal isOpen={badgeModal} onClose={resetBadgeForm} title={editingBadgeId ? 'Edit badge' : 'Add badge'}>
        <BadgeForm
          form={badgeForm}
          setForm={setBadgeForm}
          formError={badgeError}
          editingId={editingBadgeId}
          isPending={createBadge.isPending || updateBadge.isPending}
          onSubmit={submitBadge}
          onCancel={resetBadgeForm}
        />
      </Modal>

      <Modal isOpen={categoryModal} onClose={resetCategoryForm} title={editingCategoryId ? 'Edit category' : 'Add category'}>
        <RecognitionCategoryForm
          form={categoryForm}
          setForm={setCategoryForm}
          formError={categoryError}
          editingId={editingCategoryId}
          isPending={createCategory.isPending || updateCategory.isPending}
          onSubmit={submitCategory}
          onCancel={resetCategoryForm}
        />
      </Modal>

      <Modal isOpen={!!grantTarget} onClose={() => setGrantTarget(null)} title={grantTarget?.type === 'badge' ? 'Grant badge' : 'Grant recognition'}>
        {grantTarget && (
          <GrantAwardForm
            key={`${grantTarget.type}-${grantTarget.item.id}`}
            award={grantTarget}
            employees={employeeList}
            formError={grantError}
            isPending={grantAward.isPending}
            onSubmit={(payload) => grantAward.mutate(payload)}
            onCancel={() => setGrantTarget(null)}
          />
        )}
      </Modal>

      <Modal isOpen={!!recipientsTarget} onClose={() => setRecipientsTarget(null)} title={recipientsTarget?.type === 'badge' ? 'Employees with this badge' : 'Employees recognised'}>
        {recipientsTarget && <AwardRecipients award={recipientsTarget} />}
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title={`Archive ${deleteTarget?.type || ''}`}
        message={`Archive "${deleteTarget?.name || ''}"? You can restore it later from the Archived view.`}
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />

      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        title={`Restore ${restoreTarget?.type || ''}`}
        message={`Restore "${restoreTarget?.name || ''}"? It returns to the active list.`}
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </MainLayout>
  )
}
