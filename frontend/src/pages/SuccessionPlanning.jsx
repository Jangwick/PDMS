import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import SuccessionPositionCard from '../components/succession/SuccessionPositionCard'
import SuccessionCandidates from '../components/succession/SuccessionCandidates'
import SuccessionPositionForm from '../components/succession/SuccessionPositionForm'
import SuccessorForm from '../components/succession/SuccessorForm'
import VacanciesPanel from '../components/vacancy/VacanciesPanel'
import PositionDetailsForm from '../components/vacancy/PositionDetailsForm'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { urgencyLevels, positionStatuses } from '../lib/succession'
import { initialPositionDetailsForm, positionDetailsFormFrom, positionDetailsPayload } from '../lib/vacancies'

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

export default function SuccessionPlanning() {
  const queryClient = useQueryClient()
  const { roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))

  const [tab, setTab] = useState('positions')
  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [urgencyFilter, setUrgencyFilter] = useState('')
  const [criticalFilter, setCriticalFilter] = useState('')

  const [positionModal, setPositionModal] = useState(false)
  const [successorModal, setSuccessorModal] = useState(false)
  const [editingPositionId, setEditingPositionId] = useState(null)
  const [selectedPosition, setSelectedPosition] = useState(null)
  const [viewPositionId, setViewPositionId] = useState(null)

  const [positionForm, setPositionForm] = useState(initialPositionForm)
  const [successorForm, setSuccessorForm] = useState(initialSuccessorForm)

  const [positionError, setPositionError] = useState('')
  const [successorError, setSuccessorError] = useState('')

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [archived, setArchived] = useState('0')

  // The job position's staffing fields (headcount, vacancies...) — Phase 5.
  const [staffingTarget, setStaffingTarget] = useState(null)
  const [staffingForm, setStaffingForm] = useState(initialPositionDetailsForm)
  const [staffingError, setStaffingError] = useState('')

  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  useEffect(() => { setPage(1) }, [statusFilter, urgencyFilter, criticalFilter, archived])

  const params = useMemo(() => {
    const query = new URLSearchParams({ page: String(page), archived })
    if (search) query.set('search', search)
    if (statusFilter) query.set('status', statusFilter)
    if (urgencyFilter) query.set('urgency', urgencyFilter)
    if (criticalFilter !== '') query.set('is_critical', criticalFilter)
    return query.toString()
  }, [page, search, statusFilter, urgencyFilter, criticalFilter, archived])

  const {
    data: positions,
    isLoading,
    isFetching,
    isError,
    error,
    refetch,
  } = useQuery({
    queryKey: ['succession-positions', page, search, statusFilter, urgencyFilter, { is_critical: criticalFilter }, archived],
    queryFn: async () => (await api.get(`/succession-positions?${params}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: jobPositionsData } = useQuery({
    queryKey: ['job-positions'],
    queryFn: async () => (await api.get('/job-positions?per_page=100')).data,
  })

  const { data: employeeSelect } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  const positionList = asList(positions)
  // Looked up from the live list so the open modal follows candidate changes.
  const viewedPosition = positionList.find((position) => position.id === viewPositionId)
  const jobPositions = asList(jobPositionsData)
  const employeeList = asList(employeeSelect)
  const summary = positions?.summary || {}

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['succession-positions'] })

  const resetPositionForm = () => {
    setPositionForm(initialPositionForm)
    setPositionError('')
    setEditingPositionId(null)
    setPositionModal(false)
  }

  const resetSuccessorForm = () => {
    setSuccessorForm(initialSuccessorForm)
    setSuccessorError('')
    setSelectedPosition(null)
    setSuccessorModal(false)
  }

  const createPosition = useMutation({
    mutationFn: (payload) => api.post('/succession-positions', payload),
    onSuccess: () => { refresh(); resetPositionForm(); showNotice('Succession position created successfully.') },
    onError: (err) => setPositionError(apiError(err, 'Failed to create position.')),
  })

  const updatePosition = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/succession-positions/${id}`, payload),
    onSuccess: () => { refresh(); resetPositionForm(); showNotice('Succession position updated successfully.') },
    onError: (err) => setPositionError(apiError(err, 'Failed to update position.')),
  })

  const archivePosition = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/succession-positions/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); setViewPositionId(null); showNotice('Succession position archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive position.'), 'error'),
  })

  const restorePosition = useMutation({
    mutationFn: (id) => api.post(`/succession-positions/${id}/restore`),
    onSuccess: () => { refresh(); showNotice('Succession position restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore position.'), 'error'),
  })

  const createSuccessor = useMutation({
    mutationFn: ({ positionId, payload }) => api.post('/successors', { ...payload, succession_position_id: positionId }),
    onSuccess: () => { refresh(); resetSuccessorForm(); showNotice('Candidate added successfully.') },
    onError: (err) => setSuccessorError(apiError(err, 'Failed to add candidate.')),
  })

  // The pool row is archived server-side by this DELETE (see API contract: /successors/candidate/{id}).
  const deleteSuccessor = useMutation({
    mutationFn: (id) => api.delete(`/successors/candidate/${id}`),
    onSuccess: () => { refresh(); showNotice('Candidate removed from the pool.') },
    onError: (err) => showNotice(apiError(err, 'Failed to remove candidate.'), 'error'),
  })

  const restoreSuccessor = useMutation({
    mutationFn: (id) => api.post(`/successors/${id}/restore`),
    onSuccess: () => { refresh(); showNotice('Candidate restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore candidate.'), 'error'),
  })

  const saveStaffing = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/job-positions/${id}`, payload),
    onSuccess: () => {
      refresh()
      queryClient.invalidateQueries({ queryKey: ['job-positions'] })
      queryClient.invalidateQueries({ queryKey: ['vacancies'] })
      setStaffingTarget(null)
      showNotice('Position staffing details saved.')
    },
    onError: (err) => setStaffingError(apiError(err, 'Failed to save the position details.')),
  })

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

  const submitPosition = (event) => {
    event.preventDefault()
    setPositionError('')
    const payload = { ...positionForm, job_position_id: Number(positionForm.job_position_id) }
    if (editingPositionId) updatePosition.mutate({ id: editingPositionId, payload })
    else createPosition.mutate(payload)
  }

  const submitSuccessor = (event) => {
    event.preventDefault()
    setSuccessorError('')
    createSuccessor.mutate({
      positionId: selectedPosition.id,
      payload: {
        employee_id: Number(successorForm.employee_id),
        readiness_level: successorForm.readiness_level,
        status: successorForm.status,
        notes: successorForm.notes || null,
      },
    })
  }

  const handleAddCandidate = (position) => {
    resetSuccessorForm()
    setSelectedPosition(position)
    setSuccessorModal(true)
  }

  // Staffing (headcount/vacancies/...) lives on the job position behind the card.
  const handleEditStaffing = (position) => {
    setStaffingForm(positionDetailsFormFrom(position.job_position || {}))
    setStaffingError('')
    setStaffingTarget(position.job_position)
  }

  const closeStaffing = () => {
    setStaffingTarget(null)
    setStaffingError('')
  }

  const submitStaffing = (event) => {
    event.preventDefault()
    setStaffingError('')
    saveStaffing.mutate({ id: staffingTarget.id, payload: positionDetailsPayload(staffingForm) })
  }

  const handleDeletePosition = (position) => setDeleteTarget({ type: 'position', id: position.id, name: position.job_position?.title || 'this position' })
  const handleDeleteSuccessor = (position, successor) => setDeleteTarget({ type: 'successor', id: successor.id, name: successor.employee?.user?.name || 'this candidate' })

  const handleRestorePosition = (position) => setRestoreTarget({ type: 'position', id: position.id, name: position.job_position?.title || 'this position' })
  const handleRestoreSuccessor = (position, successor) => setRestoreTarget({ type: 'successor', id: successor.id, name: successor.employee?.user?.name || 'this candidate' })

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'position') archivePosition.mutate({ id: deleteTarget.id, reason })
    else deleteSuccessor.mutate(deleteTarget.id)
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    if (restoreTarget.type === 'position') restorePosition.mutate(restoreTarget.id)
    else restoreSuccessor.mutate(restoreTarget.id)
    setRestoreTarget(null)
  }

  const clearFilters = () => {
    setSearchInput('')
    setSearch('')
    setStatusFilter('')
    setUrgencyFilter('')
    setCriticalFilter('')
    setPage(1)
  }

  const summaryCards = [
    { label: 'Total positions', value: summary.total ?? 0, icon: 'fa-sitemap', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Critical', value: summary.critical ?? 0, icon: 'fa-triangle-exclamation', tone: 'bg-red-50 text-red-700' },
    { label: 'Active', value: summary.active ?? 0, icon: 'fa-circle-check', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Candidates', value: summary.candidates ?? 0, icon: 'fa-users', tone: 'bg-blue-50 text-blue-700' },
  ]

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Workforce Planning</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Succession Planning</h1>
            <p className="mt-1 text-sm text-slate-500">Track critical positions and identify future successors.</p>
          </div>
          {canManage && (
            <button
              type="button"
              onClick={() => { resetPositionForm(); setPositionModal(true) }}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              Create position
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
          <div role="tablist" aria-label="Succession planning views" className="flex gap-6 border-b border-slate-200">
            {[
              { key: 'positions', label: 'Positions' },
              { key: 'vacancies', label: 'Vacancies' },
            ].map((item) => (
              <button
                key={item.key}
                type="button"
                role="tab"
                aria-selected={tab === item.key}
                onClick={() => setTab(item.key)}
                className={`border-b-2 pb-2 text-sm font-semibold transition-colors ${tab === item.key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-700'}`}
              >
                {item.label}
              </button>
            ))}
          </div>
        )}

        {canManage && tab === 'vacancies' ? (
          <VacanciesPanel canManage={canManage} onNotice={showNotice} />
        ) : (
        <>
        <section aria-label="Succession summary" className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          {summaryCards.map((card) => (
            <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={isLoading} />
          ))}
        </section>

        <section aria-labelledby="succession-list-heading">
          <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
              <h2 id="succession-list-heading" className="text-base font-semibold text-slate-900">Succession positions</h2>
              <p className="mt-0.5 text-xs text-slate-500">{positions?.total ?? 0} matching positions</p>
            </div>
            <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_1fr_auto]">
              <label className="relative">
                <span className="sr-only">Search positions</span>
                <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                <input
                  type="search"
                  value={searchInput}
                  onChange={(event) => setSearchInput(event.target.value)}
                  placeholder="Search positions"
                  className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </label>
              <select
                aria-label="Filter by status"
                value={statusFilter}
                onChange={(event) => setStatusFilter(event.target.value)}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All statuses</option>
                {Object.entries(positionStatuses).map(([key, option]) => (
                  <option key={key} value={key}>
                    {option.label}
                  </option>
                ))}
              </select>
              <select
                aria-label="Filter by urgency"
                value={urgencyFilter}
                onChange={(event) => setUrgencyFilter(event.target.value)}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All urgencies</option>
                {Object.entries(urgencyLevels).map(([key, option]) => (
                  <option key={key} value={key}>
                    {option.label}
                  </option>
                ))}
              </select>
              <select
                aria-label="Filter by critical"
                value={criticalFilter}
                onChange={(event) => setCriticalFilter(event.target.value)}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All positions</option>
                <option value="1">Critical</option>
                <option value="0">Non-critical</option>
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
            <div className="mt-4 max-w-sm"><ArchiveTabs value={archived} onChange={setArchived} label="Position archive filter" /></div>
          </div>

          {isError ? (
            <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
              <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-900">Could not load positions</h3>
              <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
              <button type="button" onClick={refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
            </div>
          ) : isLoading ? (
            <div className="grid grid-cols-1 gap-4" aria-label="Loading positions">
              {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-40 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
            </div>
          ) : positionList.length === 0 ? (
            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
              <i className="fa-solid fa-sitemap text-3xl text-slate-300" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-800">No succession positions found</h3>
              <p className="mt-1 text-sm text-slate-500">Create one or adjust the filters.</p>
            </div>
          ) : (
            <div className="space-y-4">
              {positionList.map((position) => (
                <SuccessionPositionCard
                  key={position.id}
                  position={position}
                  canManage={canManage}
                  onView={(viewed) => setViewPositionId(viewed.id)}
                  onEdit={startPositionEdit}
                  onDelete={handleDeletePosition}
                  onRestore={handleRestorePosition}
                  onAddCandidate={handleAddCandidate}
                  onEditStaffing={canManage ? handleEditStaffing : undefined}
                />
              ))}
            </div>
          )}
          {isFetching && !isLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing positions...</p>}
          <div className="mt-4">
            <Pagination
              currentPage={positions?.current_page || 1}
              lastPage={positions?.last_page || 1}
              total={positions?.total || 0}
              from={positions?.from || 0}
              to={positions?.to || 0}
              onPageChange={setPage}
            />
          </div>
        </section>
        </>
        )}
      </div>

      {/* Rendered before the forms so that a form opened from inside it sits on top. */}
      <Modal isOpen={!!viewedPosition} onClose={() => setViewPositionId(null)} title={`${viewedPosition?.job_position?.title || 'Position'}: successor candidates`}>
        {viewedPosition && (
          <SuccessionCandidates
            position={viewedPosition}
            canManage={canManage}
            onAddCandidate={handleAddCandidate}
            onDeleteCandidate={handleDeleteSuccessor}
            onRestoreCandidate={handleRestoreSuccessor}
            onNotice={showNotice}
          />
        )}
      </Modal>

      <Modal isOpen={positionModal} onClose={resetPositionForm} title={editingPositionId ? 'Edit succession position' : 'Create succession position'}>
        <SuccessionPositionForm
          form={positionForm}
          setForm={setPositionForm}
          formError={positionError}
          editingId={editingPositionId}
          isPending={createPosition.isPending || updatePosition.isPending}
          jobPositions={jobPositions}
          onSubmit={submitPosition}
          onCancel={resetPositionForm}
        />
      </Modal>

      <Modal isOpen={!!staffingTarget} onClose={closeStaffing} title={`Staffing details — ${staffingTarget?.title || 'position'}`}>
        <PositionDetailsForm
          position={staffingTarget}
          form={staffingForm}
          setForm={setStaffingForm}
          formError={staffingError}
          isPending={saveStaffing.isPending}
          onSubmit={submitStaffing}
          onCancel={closeStaffing}
        />
      </Modal>

      <Modal isOpen={successorModal} onClose={resetSuccessorForm} title={`Add candidate for ${selectedPosition?.job_position?.title || 'position'}`}>
        <SuccessorForm
          form={successorForm}
          setForm={setSuccessorForm}
          formError={successorError}
          isPending={createSuccessor.isPending}
          employees={employeeList}
          onSubmit={submitSuccessor}
          onCancel={resetSuccessorForm}
        />
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title={deleteTarget?.type === 'position' ? 'Archive succession plan' : 'Remove Candidate'}
        message={
          deleteTarget?.type === 'position'
            ? `Archive the succession plan for "${deleteTarget?.name}"? You can restore it later from the Archived view.`
            : `Remove ${deleteTarget?.name} from the successor pool? The record is archived rather than deleted.`
        }
        confirmLabel={deleteTarget?.type === 'position' ? 'Archive' : 'Remove'}
        cancelLabel="Cancel"
        variant={deleteTarget?.type === 'position' ? 'warning' : 'danger'}
        showReason={deleteTarget?.type === 'position'}
      />

      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        title={restoreTarget?.type === 'position' ? 'Restore succession plan' : 'Restore candidate'}
        message={
          restoreTarget?.type === 'position'
            ? `Restore the succession plan for "${restoreTarget?.name}"? It returns to the active list.`
            : `Restore ${restoreTarget?.name} to the successor pool?`
        }
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </MainLayout>
  )
}
