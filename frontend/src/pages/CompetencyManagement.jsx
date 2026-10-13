import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import CompetencyCard from '../components/competency/CompetencyCard'
import CompetencyForm from '../components/competency/CompetencyForm'
import CompetencyCategoryCard from '../components/competency/CompetencyCategoryCard'
import CompetencyCategoryForm from '../components/competency/CompetencyCategoryForm'
import CompetencyProfileCard from '../components/competency/CompetencyProfileCard'
import CompetencyProfileForm from '../components/competency/CompetencyProfileForm'
import SkillsPanel from '../components/competency/SkillsPanel'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { competencyStatuses, levelCriteriaRows, proficiencyLevels } from '../lib/competencies'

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

const initialCompetencyForm = {
  competency_category_id: '',
  name: '',
  description: '',
  criteria: levelCriteriaRows(),
  is_active: true,
}

const initialCategoryForm = {
  name: '',
  description: '',
}

const initialProfileForm = {
  employee_id: '',
  competency_id: '',
  proficiency_level: '',
  assessed_at: '',
  notes: '',
  suggested_level: null,
}

const emptyCompetencyFilters = { competency_category_id: '', is_active: '' }
const emptyProfileFilters = { employee_id: '', competency_id: '', proficiency_level: '' }

export default function CompetencyManagement() {
  const queryClient = useQueryClient()
  const { roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))

  const [activeTab, setActiveTab] = useState('competencies')

  const [competencyPage, setCompetencyPage] = useState(1)
  const [competencySearchInput, setCompetencySearchInput] = useState('')
  const [competencySearch, setCompetencySearch] = useState('')
  const [competencyFilters, setCompetencyFilters] = useState(emptyCompetencyFilters)

  const [categoryPage, setCategoryPage] = useState(1)
  const [categorySearchInput, setCategorySearchInput] = useState('')
  const [categorySearch, setCategorySearch] = useState('')

  const [profilePage, setProfilePage] = useState(1)
  const [profileSearchInput, setProfileSearchInput] = useState('')
  const [profileSearch, setProfileSearch] = useState('')
  const [profileFilters, setProfileFilters] = useState(emptyProfileFilters)

  const [competencyModal, setCompetencyModal] = useState(false)
  const [categoryModal, setCategoryModal] = useState(false)
  const [profileModal, setProfileModal] = useState(false)
  const [editingCompetencyId, setEditingCompetencyId] = useState(null)
  const [editingCategoryId, setEditingCategoryId] = useState(null)
  const [editingProfileId, setEditingProfileId] = useState(null)
  const [competencyForm, setCompetencyForm] = useState(initialCompetencyForm)
  const [categoryForm, setCategoryForm] = useState(initialCategoryForm)
  const [profileForm, setProfileForm] = useState(initialProfileForm)
  const [competencyError, setCompetencyError] = useState('')
  const [categoryError, setCategoryError] = useState('')
  const [profileError, setProfileError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [competencyArchived, setCompetencyArchived] = useState('0')
  const [categoryArchived, setCategoryArchived] = useState('0')
  const [profileArchived, setProfileArchived] = useState('0')

  useEffect(() => {
    const timeout = setTimeout(() => { setCompetencySearch(competencySearchInput.trim()); setCompetencyPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [competencySearchInput])

  useEffect(() => {
    const timeout = setTimeout(() => { setCategorySearch(categorySearchInput.trim()); setCategoryPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [categorySearchInput])

  useEffect(() => {
    const timeout = setTimeout(() => { setProfileSearch(profileSearchInput.trim()); setProfilePage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [profileSearchInput])

  useEffect(() => { setCompetencyPage(1) }, [competencyFilters])
  useEffect(() => { setProfilePage(1) }, [profileFilters])

  const competencyParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(competencyPage), archived: competencyArchived })
    if (competencySearch) params.set('search', competencySearch)
    if (competencyFilters.competency_category_id) params.set('competency_category_id', competencyFilters.competency_category_id)
    if (competencyFilters.is_active !== '') params.set('is_active', competencyFilters.is_active)
    return params.toString()
  }, [competencyPage, competencySearch, competencyFilters, competencyArchived])

  const categoryParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(categoryPage), archived: categoryArchived })
    if (categorySearch) params.set('search', categorySearch)
    return params.toString()
  }, [categoryPage, categorySearch, categoryArchived])

  const profileParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(profilePage), archived: profileArchived })
    if (profileSearch) params.set('search', profileSearch)
    if (profileFilters.employee_id) params.set('employee_id', profileFilters.employee_id)
    if (profileFilters.competency_id) params.set('competency_id', profileFilters.competency_id)
    if (profileFilters.proficiency_level) params.set('proficiency_level', profileFilters.proficiency_level)
    return params.toString()
  }, [profilePage, profileSearch, profileFilters, profileArchived])

  const { data: competencies, isLoading: competenciesLoading, isFetching: competenciesFetching, isError: competenciesError, error: competenciesErrorObj, refetch: refetchCompetencies } = useQuery({
    queryKey: ['competencies', competencyPage, competencySearch, competencyFilters, competencyArchived],
    queryFn: async () => (await api.get(`/competencies?${competencyParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: competencyCategories, isLoading: categoriesLoading, isFetching: categoriesFetching, isError: categoriesError, error: categoriesErrorObj, refetch: refetchCategories } = useQuery({
    queryKey: ['competency-categories', categoryPage, categorySearch, categoryArchived],
    queryFn: async () => (await api.get(`/competency-categories?${categoryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: competencyProfiles, isLoading: profilesLoading, isFetching: profilesFetching, isError: profilesError, error: profilesErrorObj, refetch: refetchProfiles } = useQuery({
    queryKey: ['competency-profiles', profilePage, profileSearch, profileFilters, profileArchived],
    queryFn: async () => (await api.get(`/competency-profiles?${profileParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: categorySelect } = useQuery({
    queryKey: ['competency-categories-select'],
    queryFn: async () => (await api.get('/competency-categories?per_page=100')).data,
  })

  const { data: competencySelect } = useQuery({
    queryKey: ['competencies-select'],
    queryFn: async () => (await api.get('/competencies?per_page=100&is_active=1')).data,
  })

  const { data: employeeSelect } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  const categorySelectList = asList(categorySelect)
  const competencySelectList = asList(competencySelect)
  const employeeSelectList = asList(employeeSelect)
  const competencyList = asList(competencies)
  const categoryList = asList(competencyCategories)
  const profileList = asList(competencyProfiles)

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refreshCompetencies = () => queryClient.invalidateQueries({ queryKey: ['competencies'] })
  const refreshCategories = () => queryClient.invalidateQueries({ queryKey: ['competency-categories'] })
  const refreshProfiles = () => queryClient.invalidateQueries({ queryKey: ['competency-profiles'] })
  const refreshSelects = () => {
    queryClient.invalidateQueries({ queryKey: ['competency-categories-select'] })
    queryClient.invalidateQueries({ queryKey: ['competencies-select'] })
  }

  const resetCompetencyForm = () => {
    setCompetencyForm(initialCompetencyForm)
    setCompetencyError('')
    setEditingCompetencyId(null)
    setCompetencyModal(false)
  }

  const resetCategoryForm = () => {
    setCategoryForm(initialCategoryForm)
    setCategoryError('')
    setEditingCategoryId(null)
    setCategoryModal(false)
  }

  const resetProfileForm = () => {
    setProfileForm(initialProfileForm)
    setProfileError('')
    setEditingProfileId(null)
    setProfileModal(false)
  }

  const createCompetency = useMutation({
    mutationFn: (payload) => api.post('/competencies', payload),
    onSuccess: () => { refreshCompetencies(); refreshSelects(); resetCompetencyForm(); showNotice('Competency created successfully.') },
    onError: (err) => setCompetencyError(apiError(err, 'Failed to create competency.')),
  })

  const updateCompetency = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/competencies/${id}`, payload),
    onSuccess: () => { refreshCompetencies(); refreshSelects(); resetCompetencyForm(); showNotice('Competency updated successfully.') },
    onError: (err) => setCompetencyError(apiError(err, 'Failed to update competency.')),
  })

  const archiveCompetency = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/competencies/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshCompetencies(); refreshSelects(); showNotice('Competency archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive competency.'), 'error'),
  })

  const restoreCompetency = useMutation({
    mutationFn: (id) => api.post(`/competencies/${id}/restore`),
    onSuccess: () => { refreshCompetencies(); refreshSelects(); showNotice('Competency restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore competency.'), 'error'),
  })

  const createCategory = useMutation({
    mutationFn: (payload) => api.post('/competency-categories', payload),
    onSuccess: () => { refreshCategories(); refreshSelects(); resetCategoryForm(); showNotice('Category created successfully.') },
    onError: (err) => setCategoryError(apiError(err, 'Failed to create category.')),
  })

  const updateCategory = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/competency-categories/${id}`, payload),
    onSuccess: () => { refreshCategories(); refreshSelects(); resetCategoryForm(); showNotice('Category updated successfully.') },
    onError: (err) => setCategoryError(apiError(err, 'Failed to update category.')),
  })

  const archiveCategory = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/competency-categories/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshCategories(); refreshSelects(); showNotice('Category archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive category.'), 'error'),
  })

  const restoreCategory = useMutation({
    mutationFn: (id) => api.post(`/competency-categories/${id}/restore`),
    onSuccess: () => { refreshCategories(); refreshSelects(); showNotice('Category restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore category.'), 'error'),
  })

  const createProfile = useMutation({
    mutationFn: (payload) => api.post('/competency-profiles', payload),
    onSuccess: () => { refreshProfiles(); resetProfileForm(); showNotice('Assessment created successfully.') },
    onError: (err) => setProfileError(apiError(err, 'Failed to create assessment.')),
  })

  const updateProfile = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/competency-profiles/${id}`, payload),
    onSuccess: () => { refreshProfiles(); resetProfileForm(); showNotice('Assessment updated successfully.') },
    onError: (err) => setProfileError(apiError(err, 'Failed to update assessment.')),
  })

  const archiveProfile = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/competency-profiles/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshProfiles(); showNotice('Assessment archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive assessment.'), 'error'),
  })

  const restoreProfile = useMutation({
    mutationFn: (id) => api.post(`/competency-profiles/${id}/restore`),
    onSuccess: () => { refreshProfiles(); showNotice('Assessment restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore assessment.'), 'error'),
  })

  const grantCertificate = useMutation({
    mutationFn: (id) => api.post(`/competency-profiles/${id}/certificate`),
    onSuccess: () => { refreshProfiles(); showNotice('Certificate of competency granted.') },
    onError: (err) => showNotice(apiError(err, 'Failed to grant the certificate.'), 'error'),
  })

  const revokeCertificate = useMutation({
    mutationFn: (id) => api.delete(`/competency-profiles/${id}/certificate`),
    onSuccess: () => { refreshProfiles(); showNotice('Certificate revoked.') },
    onError: (err) => showNotice(apiError(err, 'Failed to revoke the certificate.'), 'error'),
  })

  const startCompetencyEdit = (comp) => {
    setCompetencyForm({
      competency_category_id: comp.competency_category_id,
      name: comp.name,
      description: comp.description || '',
      criteria: levelCriteriaRows(comp),
      is_active: comp.is_active,
    })
    setEditingCompetencyId(comp.id)
    setCompetencyError('')
    setCompetencyModal(true)
  }

  const startCategoryEdit = (cat) => {
    setCategoryForm({ name: cat.name, description: cat.description || '' })
    setEditingCategoryId(cat.id)
    setCategoryError('')
    setCategoryModal(true)
  }

  const startProfileEdit = (profile) => {
    setProfileForm({
      employee_id: profile.employee_id,
      competency_id: profile.competency_id,
      proficiency_level: profile.proficiency_level?.toString() || '',
      assessed_at: profile.assessed_at ? String(profile.assessed_at).slice(0, 10) : '',
      notes: profile.notes || '',
      suggested_level: profile.suggested_level ?? null,
    })
    setEditingProfileId(profile.id)
    setProfileError('')
    setProfileModal(true)
  }

  // CompetencyForm hands over the trimmed copy of its values so whitespace
  // never reaches the payload; fall back to state when called without one.
  const submitCompetency = (event, submitted) => {
    event.preventDefault()
    setCompetencyError('')
    const values = submitted || competencyForm
    // An active competency needs all five criteria filled in; the server
    // validates this too — this check just saves the round trip.
    if (values.is_active && values.criteria.some((row) => !String(row.criteria || '').trim())) {
      setCompetencyError('Fill in all five criteria before activating.')
      return
    }
    const payload = {
      competency_category_id: Number(values.competency_category_id),
      name: values.name,
      description: values.description,
      is_active: values.is_active,
      criteria: values.criteria.map((row) => ({
        level: row.level,
        label: row.label,
        criteria: row.criteria,
        evidence_examples: row.evidence_examples || null,
      })),
    }
    if (editingCompetencyId) updateCompetency.mutate({ id: editingCompetencyId, payload })
    else createCompetency.mutate(payload)
  }

  const submitCategory = (event) => {
    event.preventDefault()
    setCategoryError('')
    if (editingCategoryId) updateCategory.mutate({ id: editingCategoryId, payload: categoryForm })
    else createCategory.mutate(categoryForm)
  }

  const submitProfile = (event) => {
    event.preventDefault()
    setProfileError('')
    // suggested_level is only sent when the skill average produced one, so an
    // update without skill rows never wipes a stored suggestion.
    const { suggested_level, ...profilePayload } = profileForm
    const payload = {
      ...profilePayload,
      employee_id: Number(profileForm.employee_id),
      competency_id: Number(profileForm.competency_id),
      proficiency_level: Number(profileForm.proficiency_level),
      ...(suggested_level ? { suggested_level } : {}),
    }
    if (editingProfileId) updateProfile.mutate({ id: editingProfileId, payload })
    else createProfile.mutate(payload)
  }

  const updateCompetencyFilter = (key, value) => setCompetencyFilters((current) => ({ ...current, [key]: value }))
  const clearCompetencyFilters = () => { setCompetencySearchInput(''); setCompetencySearch(''); setCompetencyFilters(emptyCompetencyFilters) }

  const clearCategoryFilters = () => { setCategorySearchInput(''); setCategorySearch(''); setCategoryPage(1) }

  const updateProfileFilter = (key, value) => setProfileFilters((current) => ({ ...current, [key]: value }))
  const clearProfileFilters = () => { setProfileSearchInput(''); setProfileSearch(''); setProfileFilters(emptyProfileFilters) }

  const handleDeleteCompetency = (comp) => setDeleteTarget({ type: 'competency', id: comp.id, name: comp.name })
  const handleDeleteCategory = (cat) => setDeleteTarget({ type: 'category', id: cat.id, name: cat.name })
  const handleDeleteProfile = (profile) => setDeleteTarget({
    type: 'profile',
    id: profile.id,
    name: profile.employee?.user?.name || `Employee #${profile.employee_id}`,
  })

  const handleRestoreCompetency = (comp) => setRestoreTarget({ type: 'competency', id: comp.id, name: comp.name })
  const handleRestoreCategory = (cat) => setRestoreTarget({ type: 'category', id: cat.id, name: cat.name })
  const handleRestoreProfile = (profile) => setRestoreTarget({
    type: 'profile',
    id: profile.id,
    name: profile.employee?.user?.name || `Employee #${profile.employee_id}`,
  })

  const handleRevokeCertificate = (profile) => setDeleteTarget({
    type: 'certificate',
    id: profile.id,
    name: profile.employee?.user?.name || `Employee #${profile.employee_id}`,
  })

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'competency') archiveCompetency.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'category') archiveCategory.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'profile') archiveProfile.mutate({ id: deleteTarget.id, reason })
    else if (deleteTarget.type === 'certificate') revokeCertificate.mutate(deleteTarget.id)
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    if (restoreTarget.type === 'competency') restoreCompetency.mutate(restoreTarget.id)
    else if (restoreTarget.type === 'category') restoreCategory.mutate(restoreTarget.id)
    else if (restoreTarget.type === 'profile') restoreProfile.mutate(restoreTarget.id)
    setRestoreTarget(null)
  }

  const competencySummary = competencies?.summary || {}
  const categorySummary = competencyCategories?.summary || {}
  const profileSummary = competencyProfiles?.summary || {}

  const summaryForCompetencies = [
    { label: 'Total competencies', value: competencySummary.total ?? 0, icon: 'fa-clipboard-list', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Active', value: competencySummary.active ?? 0, icon: 'fa-check-circle', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Inactive', value: competencySummary.inactive ?? 0, icon: 'fa-pause-circle', tone: 'bg-slate-50 text-slate-600' },
  ]

  const summaryForCategories = [
    { label: 'Total categories', value: categorySummary.total ?? 0, icon: 'fa-folder', tone: 'bg-slate-100 text-slate-700' },
    { label: 'With competencies', value: categorySummary.with_competencies ?? 0, icon: 'fa-folder-open', tone: 'bg-blue-50 text-blue-700' },
  ]

  const summaryForProfiles = [
    { label: 'Total assessments', value: profileSummary.total ?? 0, icon: 'fa-clipboard-check', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Average level', value: profileSummary.average ?? 0, icon: 'fa-chart-line', tone: 'bg-purple-50 text-purple-700' },
    { label: 'Expert', value: profileSummary.level_5 ?? 0, icon: 'fa-star', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Beginner', value: profileSummary.level_1 ?? 0, icon: 'fa-seedling', tone: 'bg-red-50 text-red-700' },
  ]

  const addButtonLabel = {
    competencies: 'Create competency',
    categories: 'Create category',
    profiles: 'Create assessment',
  }

  const handleAddClick = () => {
    if (activeTab === 'competencies') { resetCompetencyForm(); setCompetencyModal(true) }
    else if (activeTab === 'categories') { resetCategoryForm(); setCategoryModal(true) }
    else { resetProfileForm(); setProfileModal(true) }
  }

  const activeConfig = {
    competencies: {
      loading: competenciesLoading,
      isError: competenciesError,
      errorObj: competenciesErrorObj,
      isFetching: competenciesFetching,
      list: competencyList,
      data: competencies,
      page: competencyPage,
      setPage: setCompetencyPage,
      searchInput: competencySearchInput,
      setSearchInput: setCompetencySearchInput,
      summary: summaryForCompetencies,
      label: 'competencies',
      refetch: refetchCompetencies,
      archived: competencyArchived,
      setArchived: setCompetencyArchived,
    },
    categories: {
      loading: categoriesLoading,
      isError: categoriesError,
      errorObj: categoriesErrorObj,
      isFetching: categoriesFetching,
      list: categoryList,
      data: competencyCategories,
      page: categoryPage,
      setPage: setCategoryPage,
      searchInput: categorySearchInput,
      setSearchInput: setCategorySearchInput,
      summary: summaryForCategories,
      label: 'categories',
      refetch: refetchCategories,
      archived: categoryArchived,
      setArchived: setCategoryArchived,
    },
    profiles: {
      loading: profilesLoading,
      isError: profilesError,
      errorObj: profilesErrorObj,
      isFetching: profilesFetching,
      list: profileList,
      data: competencyProfiles,
      page: profilePage,
      setPage: setProfilePage,
      searchInput: profileSearchInput,
      setSearchInput: setProfileSearchInput,
      summary: summaryForProfiles,
      label: 'assessments',
      refetch: refetchProfiles,
      archived: profileArchived,
      setArchived: setProfileArchived,
    },
  }

  const active = activeConfig[activeTab]

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Competency</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Competency Management</h1>
            <p className="mt-1 text-sm text-slate-500">Define competency frameworks, categories, and employee proficiency assessments.</p>
          </div>
          {canManage && activeTab !== 'skills' && (
            <button
              type="button"
              onClick={handleAddClick}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              {addButtonLabel[activeTab]}
            </button>
          )}
        </header>

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        <div className="flex items-center gap-4 border-b border-slate-200">
          {['competencies', 'categories', 'profiles', ...(canManage ? ['skills'] : [])].map((tab) => (
            <button
              key={tab}
              onClick={() => setActiveTab(tab)}
              className={`pb-2 text-sm font-medium capitalize transition-colors ${
                activeTab === tab
                  ? 'border-b-2 border-brand-blue text-brand-blue'
                  : 'text-slate-500 hover:text-slate-700'
              }`}
            >
              {tab === 'profiles' ? 'Assessments' : tab}
            </button>
          ))}
        </div>

        {activeTab === 'skills' ? (
          canManage && (
            <SkillsPanel
              showNotice={showNotice}
              employees={employeeSelectList}
              competencies={competencySelectList}
            />
          )
        ) : (
          <>
        <section className={`grid grid-cols-2 gap-3 ${activeTab === 'profiles' ? 'lg:grid-cols-4' : activeTab === 'categories' ? 'lg:grid-cols-2' : 'lg:grid-cols-3'}`} aria-label={`${active.label} summary`}>
          {active.summary.map((card) => (
            <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={active.loading} />
          ))}
        </section>

        <section aria-labelledby="competency-list-heading">
          <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
              <h2 id="competency-list-heading" className="text-base font-semibold text-slate-900 capitalize">
                {active.label} portfolio
              </h2>
              <p className="mt-0.5 text-xs text-slate-500">{active.data?.total ?? 0} matching {active.label}</p>
            </div>
            <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[1.5fr_repeat(3,_1fr)_auto]">
              <label className="relative">
                <span className="sr-only">Search {active.label}</span>
                <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                <input
                  type="search"
                  value={active.searchInput}
                  onChange={(event) => active.setSearchInput(event.target.value)}
                  placeholder={`Search ${active.label}`}
                  className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </label>

              {activeTab === 'competencies' && (
                <>
                  <select
                    aria-label="Filter by category"
                    value={competencyFilters.competency_category_id}
                    onChange={(event) => updateCompetencyFilter('competency_category_id', event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All categories</option>
                    {categorySelectList.map((cat) => (
                      <option key={cat.id} value={cat.id}>{cat.name}</option>
                    ))}
                  </select>
                  <select
                    aria-label="Filter by status"
                    value={competencyFilters.is_active}
                    onChange={(event) => updateCompetencyFilter('is_active', event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All statuses</option>
                    {Object.entries(competencyStatuses).map(([key, option]) => (
                      <option key={key} value={key === 'active' ? '1' : '0'}>{option.label}</option>
                    ))}
                  </select>
                </>
              )}

              {activeTab === 'profiles' && (
                <>
                  <select
                    aria-label="Filter by employee"
                    value={profileFilters.employee_id}
                    onChange={(event) => updateProfileFilter('employee_id', event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All employees</option>
                    {employeeSelectList.map((emp) => (
                      <option key={emp.id} value={emp.id}>{emp.user?.name} ({emp.employee_code})</option>
                    ))}
                  </select>
                  <select
                    aria-label="Filter by competency"
                    value={profileFilters.competency_id}
                    onChange={(event) => updateProfileFilter('competency_id', event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All competencies</option>
                    {competencySelectList.map((comp) => (
                      <option key={comp.id} value={comp.id}>{comp.name}</option>
                    ))}
                  </select>
                  <select
                    aria-label="Filter by proficiency"
                    value={profileFilters.proficiency_level}
                    onChange={(event) => updateProfileFilter('proficiency_level', event.target.value)}
                    className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                  >
                    <option value="">All levels</option>
                    {Object.entries(proficiencyLevels).map(([level, option]) => (
                      <option key={level} value={level}>{level} – {option.label}</option>
                    ))}
                  </select>
                </>
              )}

              <button
                type="button"
                onClick={activeTab === 'competencies' ? clearCompetencyFilters : activeTab === 'profiles' ? clearProfileFilters : clearCategoryFilters}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear
              </button>
            </div>
            </div>
            <div className="mt-4 max-w-sm"><ArchiveTabs value={active.archived} onChange={(value) => { active.setArchived(value); active.setPage(1) }} label={`${active.label} archive filter`} /></div>
          </div>

          {active.isError ? (
            <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
              <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-900">Could not load {active.label}</h3>
              <p className="mt-1 text-sm text-slate-500">{apiError(active.errorObj, 'Please try again.')}</p>
              <button type="button" onClick={active.refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
            </div>
          ) : active.loading ? (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label={`Loading ${active.label}`}>
              {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-64 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
            </div>
          ) : active.list.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
              <i className="fa-solid fa-clipboard-list text-3xl text-slate-300" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-800">No {active.label} found</h3>
              <p className="mt-1 text-sm text-slate-500">Create one or adjust the current filters.</p>
            </div>
          ) : activeTab === 'competencies' ? (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {competencyList.map((competency) => (
                <CompetencyCard
                  key={competency.id}
                  competency={competency}
                  canManage={canManage}
                  onEdit={startCompetencyEdit}
                  onDelete={handleDeleteCompetency}
                  onRestore={handleRestoreCompetency}
                />
              ))}
            </div>
          ) : activeTab === 'categories' ? (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {categoryList.map((category) => (
                <CompetencyCategoryCard
                  key={category.id}
                  category={category}
                  canManage={canManage}
                  onEdit={startCategoryEdit}
                  onDelete={handleDeleteCategory}
                  onRestore={handleRestoreCategory}
                />
              ))}
            </div>
          ) : (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {profileList.map((profile) => (
                <CompetencyProfileCard
                  key={profile.id}
                  profile={profile}
                  canManage={canManage}
                  onEdit={startProfileEdit}
                  onDelete={handleDeleteProfile}
                  onRestore={handleRestoreProfile}
                  onGrant={(item) => grantCertificate.mutate(item.id)}
                  onRevoke={handleRevokeCertificate}
                  granting={grantCertificate.isPending && grantCertificate.variables === profile.id}
                />
              ))}
            </div>
          )}
          {activeTab === 'competencies' && competenciesFetching && !competenciesLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing competencies...</p>}
          {activeTab === 'categories' && categoriesFetching && !categoriesLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing categories...</p>}
          {activeTab === 'profiles' && profilesFetching && !profilesLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing assessments...</p>}
          <div className="mt-4">
            <Pagination
              currentPage={active.data?.current_page || 1}
              lastPage={active.data?.last_page || 1}
              total={active.data?.total || 0}
              from={active.data?.from || 0}
              to={active.data?.to || 0}
              onPageChange={active.setPage}
            />
          </div>
        </section>
          </>
        )}
      </div>

      <Modal isOpen={competencyModal} onClose={resetCompetencyForm} title={editingCompetencyId ? 'Edit competency' : 'Create competency'}>
        <CompetencyForm
          form={competencyForm}
          setForm={setCompetencyForm}
          formError={competencyError}
          editingId={editingCompetencyId}
          categories={categorySelectList}
          isPending={createCompetency.isPending || updateCompetency.isPending}
          onSubmit={submitCompetency}
          onCancel={resetCompetencyForm}
        />
      </Modal>

      <Modal isOpen={categoryModal} onClose={resetCategoryForm} title={editingCategoryId ? 'Edit category' : 'Create category'}>
        <CompetencyCategoryForm
          form={categoryForm}
          setForm={setCategoryForm}
          formError={categoryError}
          editingId={editingCategoryId}
          isPending={createCategory.isPending || updateCategory.isPending}
          onSubmit={submitCategory}
          onCancel={resetCategoryForm}
        />
      </Modal>

      <Modal isOpen={profileModal} onClose={resetProfileForm} title={editingProfileId ? 'Edit assessment' : 'Create assessment'}>
        <CompetencyProfileForm
          form={profileForm}
          setForm={setProfileForm}
          formError={profileError}
          editingId={editingProfileId}
          employees={employeeSelectList}
          competencies={competencySelectList}
          isPending={createProfile.isPending || updateProfile.isPending}
          onSubmit={submitProfile}
          onCancel={resetProfileForm}
        />
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title={
          deleteTarget?.type === 'certificate'
            ? 'Revoke certificate'
            : deleteTarget?.type === 'competency'
            ? 'Archive competency'
            : deleteTarget?.type === 'category'
            ? 'Archive category'
            : 'Archive assessment'
        }
        message={
          deleteTarget?.type === 'certificate'
            ? `Revoke the certificate of competency granted to ${deleteTarget?.name || 'this employee'}? They will no longer be able to open it.`
            : deleteTarget?.type === 'competency'
            ? `Archive "${deleteTarget?.name || ''}"? You can restore it later from the Archived view.`
            : deleteTarget?.type === 'category'
            ? `Archive "${deleteTarget?.name || ''}"? You can restore it later from the Archived view.`
            : `Archive the assessment for ${deleteTarget?.name || 'this employee'}? You can restore it later from the Archived view.`
        }
        confirmLabel={deleteTarget?.type === 'certificate' ? 'Revoke' : 'Archive'}
        cancelLabel="Cancel"
        variant={deleteTarget?.type === 'certificate' ? 'danger' : 'warning'}
        showReason={deleteTarget?.type !== 'certificate'}
      />
      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        title={
          restoreTarget?.type === 'competency'
            ? 'Restore competency'
            : restoreTarget?.type === 'category'
            ? 'Restore category'
            : 'Restore assessment'
        }
        message={
          restoreTarget?.type === 'profile'
            ? `Restore the assessment for ${restoreTarget?.name || 'this employee'}? It returns to the active list.`
            : `Restore "${restoreTarget?.name || ''}"? It returns to the active list.`
        }
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </MainLayout>
  )
}
