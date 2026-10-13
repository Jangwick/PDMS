import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import ConfirmDialog from '../ui/ConfirmDialog'
import ArchiveTabs from '../ui/ArchiveTabs'
import Modal from '../ui/Modal'
import Pagination from '../ui/Pagination'
import KpiAssistant from './KpiAssistant'
import KpiCard from './KpiCard'
import KpiDetails from './KpiDetails'
import KpiForm from './KpiForm'
import KpiMeasurementForm from './KpiMeasurementForm'
import KpiSuggestions from './KpiSuggestions'
import { api } from '../../lib/api'

const emptyFilters = { department_id: '', is_active: '', frequency: '' }
const emptyKpiForm = { name: '', description: '', department_id: '', target_value: '', direction: 'higher', unit: '', frequency: 'monthly', source: 'manual', is_active: true }
const emptyMeasurementForm = { kpiId: null, kpiName: '', employee_id: '', measured_value: '', measured_at: '', notes: '' }

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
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
        <div><p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>{loading ? <div className="mt-2 h-7 w-12 animate-pulse rounded bg-slate-100" /> : <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>}</div>
        <span className={`flex h-10 w-10 items-center justify-center rounded-lg ${tone}`}><i className={`fa-solid ${icon}`} aria-hidden="true" /></span>
      </div>
    </article>
  )
}

export default function KpiPanel({ employees, canManage }) {
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [filters, setFilters] = useState(emptyFilters)
  const [form, setForm] = useState(emptyKpiForm)
  const [formOpen, setFormOpen] = useState(false)
  const [editingId, setEditingId] = useState(null)
  const [formError, setFormError] = useState('')
  const [measurementForm, setMeasurementForm] = useState(emptyMeasurementForm)
  const [measurementError, setMeasurementError] = useState('')
  const [detailId, setDetailId] = useState(null)
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [archived, setArchived] = useState('0')
  const [explainError, setExplainError] = useState(null)
  const [suggestOpen, setSuggestOpen] = useState(false)
  const [assistantOpen, setAssistantOpen] = useState(false)
  // Kept here so the conversation is still there when the pop-up is opened again.
  const [assistantMessages, setAssistantMessages] = useState([])

  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  useEffect(() => setPage(1), [filters])

  const params = useMemo(() => {
    const query = new URLSearchParams({ page: String(page), per_page: '12', archived })
    if (search) query.set('search', search)
    Object.entries(filters).forEach(([key, value]) => { if (value !== '') query.set(key, value) })
    return query.toString()
  }, [page, search, filters, archived])

  const { data: kpis, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['kpis', page, search, filters, archived],
    queryFn: async () => (await api.get(`/kpis?${params}`)).data,
    placeholderData: keepPreviousData,
    // Automatic KPIs change whenever a goal, course or attendance record does.
    staleTime: 0,
  })

  const { data: departmentPayload } = useQuery({
    queryKey: ['departments-select'],
    queryFn: async () => (await api.get('/departments?per_page=100')).data,
  })

  const { data: detail, isLoading: detailLoading } = useQuery({
    queryKey: ['kpi-details', detailId],
    queryFn: async () => (await api.get(`/kpis/${detailId}`)).data,
    enabled: detailId !== null,
    staleTime: 0,
  })

  const departments = asList(departmentPayload)
  const summary = kpis?.summary || {}
  const sources = kpis?.sources || []
  const sourceOf = (kpi) => sources.find((source) => source.key === kpi?.source)
  const list = kpis?.data || []

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['kpis'] })
  const refreshDetail = () => queryClient.invalidateQueries({ queryKey: ['kpi-details'] })

  const closeForm = () => { setFormOpen(false); setEditingId(null); setForm(emptyKpiForm); setFormError('') }
  const closeMeasurement = () => { setMeasurementForm(emptyMeasurementForm); setMeasurementError('') }

  const createKpi = useMutation({
    mutationFn: (payload) => api.post('/kpis', payload),
    onSuccess: () => { refresh(); closeForm(); showNotice('KPI created successfully.') },
    onError: (err) => setFormError(apiError(err, 'Failed to create KPI.')),
  })
  const updateKpi = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/kpis/${id}`, payload),
    onSuccess: () => { refresh(); refreshDetail(); closeForm(); showNotice('KPI updated successfully.') },
    onError: (err) => setFormError(apiError(err, 'Failed to update KPI.')),
  })
  const archiveKpi = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/kpis/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); setDetailId(null); showNotice('KPI archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive KPI.'), 'error'),
  })
  const restoreKpi = useMutation({
    mutationFn: (id) => api.post(`/kpis/${id}/restore`),
    onSuccess: () => { refresh(); refreshDetail(); showNotice('KPI restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore KPI.'), 'error'),
  })
  const addMeasurement = useMutation({
    mutationFn: ({ id, payload }) => api.post(`/kpis/${id}/measurements`, payload),
    onSuccess: () => { refresh(); refreshDetail(); closeMeasurement(); showNotice('Measurement recorded successfully.') },
    onError: (err) => setMeasurementError(apiError(err, 'Failed to record measurement.')),
  })

  const recalculate = useMutation({
    mutationFn: (id) => api.post(`/kpis/${id}/recalculate`),
    onSuccess: () => { refresh(); refreshDetail(); showNotice('KPI recalculated from the latest records.') },
    onError: (err) => showNotice(apiError(err, 'Failed to recalculate KPI.'), 'error'),
  })
  const explain = useMutation({
    mutationFn: ({ kpiId, employeeId, refresh: regenerate }) => api.post(`/kpis/${kpiId}/employees/${employeeId}/insight`, { refresh: regenerate }),
    onMutate: () => setExplainError(null),
    onSuccess: () => refreshDetail(),
    // Keyed by measurement so a late failure can only ever show on the row it belongs to.
    onError: (err, { measurementId }) => setExplainError({ measurementId, message: apiError(err, 'Could not get an AI note. Try again.') }),
  })

  const startCreate = () => { closeForm(); setFormOpen(true) }
  const startEdit = (kpi) => {
    setForm({ name: kpi.name, description: kpi.description || '', department_id: kpi.department_id || '', target_value: kpi.target_value, direction: kpi.direction || 'higher', unit: kpi.unit || '', frequency: kpi.frequency || 'monthly', source: kpi.source || 'manual', is_active: kpi.is_active })
    setEditingId(kpi.id); setFormError(''); setFormOpen(true); setDetailId(null)
  }
  // A suggestion only fills in the normal form: the Admin can still change anything before saving.
  const acceptProposal = (proposal, departmentId) => {
    setSuggestOpen(false)
    // The reason quotes the average on the day of the suggestion, so it is dated: the KPI's own value moves on.
    setForm({ ...emptyKpiForm, name: proposal.name, description: `${proposal.rationale} (Suggested on ${new Date().toLocaleDateString()}.)`, department_id: departmentId, target_value: proposal.target_value, unit: proposal.unit, frequency: proposal.frequency, source: proposal.source })
    setEditingId(null); setFormError(''); setFormOpen(true)
  }
  const startMeasurement = (kpi) => {
    setMeasurementForm({ ...emptyMeasurementForm, kpiId: kpi.id, kpiName: kpi.name, measured_at: new Date().toISOString().slice(0, 10) })
    setMeasurementError('')
  }
  const submitKpi = (event) => {
    event.preventDefault()
    const payload = { ...form, department_id: form.department_id ? Number(form.department_id) : null, target_value: Number(form.target_value) }
    if (editingId) updateKpi.mutate({ id: editingId, payload })
    else createKpi.mutate(payload)
  }
  const submitMeasurement = (event) => {
    event.preventDefault()
    addMeasurement.mutate({ id: measurementForm.kpiId, payload: { employee_id: Number(measurementForm.employee_id), measured_value: Number(measurementForm.measured_value), measured_at: measurementForm.measured_at, notes: measurementForm.notes } })
  }
  const clearFilters = () => { setSearchInput(''); setSearch(''); setFilters(emptyFilters) }

  const cards = [
    { label: 'Total KPIs', value: summary.total ?? 0, icon: 'fa-gauge-high', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Active', value: summary.active ?? 0, icon: 'fa-circle-check', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Measured', value: summary.measured ?? 0, icon: 'fa-chart-line', tone: 'bg-blue-50 text-brand-blue' },
    { label: 'Inactive', value: summary.inactive ?? 0, icon: 'fa-circle-pause', tone: 'bg-amber-50 text-amber-700' },
  ]

  return (
    <div className="space-y-5">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div><h2 className="text-lg font-semibold text-slate-900">KPI portfolio</h2><p className="mt-0.5 text-sm text-slate-500">Define targets, record results, and monitor progress.</p></div>
        {canManage && (
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => setAssistantOpen(true)} className="inline-flex items-center justify-center gap-2 rounded-lg border border-violet-200 bg-white px-4 py-2.5 text-sm font-semibold text-violet-700 hover:bg-violet-50"><i className="fa-solid fa-comments" aria-hidden="true" />Ask AI</button>
            <button type="button" onClick={() => setSuggestOpen(true)} className="inline-flex items-center justify-center gap-2 rounded-lg border border-violet-200 bg-white px-4 py-2.5 text-sm font-semibold text-violet-700 hover:bg-violet-50"><i className="fa-solid fa-wand-magic-sparkles" aria-hidden="true" />Suggest KPIs</button>
            <button type="button" onClick={startCreate} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800"><i className="fa-solid fa-plus" aria-hidden="true" />Create KPI</button>
          </div>
        )}
      </div>

      {notice && <div role="status" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}><i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />{notice.message}</div>}

      <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="KPI summary">
        {cards.map((card) => <SummaryCard key={card.label} {...card} loading={isLoading} />)}
      </section>

      <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-label="KPI filters">
        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_1fr_auto]">
          <label className="relative"><span className="sr-only">Search KPIs</span><i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" /><input type="search" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} placeholder="Search name or description" className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100" /></label>
          <select aria-label="Filter by department" value={filters.department_id} onChange={(event) => setFilters({ ...filters, department_id: event.target.value })} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All departments</option>{departments.map((department) => <option key={department.id} value={department.id}>{department.name}</option>)}</select>
          <select aria-label="Filter by status" value={filters.is_active} onChange={(event) => setFilters({ ...filters, is_active: event.target.value })} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All statuses</option><option value="1">Active</option><option value="0">Inactive</option></select>
          <select aria-label="Filter by frequency" value={filters.frequency} onChange={(event) => setFilters({ ...filters, frequency: event.target.value })} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All frequencies</option>{['daily', 'weekly', 'monthly', 'quarterly', 'yearly'].map((frequency) => <option key={frequency} value={frequency}>{frequency[0].toUpperCase() + frequency.slice(1)}</option>)}</select>
          <button type="button" onClick={clearFilters} className="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Clear</button>
        </div>
        <div className="mt-3 max-w-sm"><ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="KPI archive filter" /></div>
      </section>

      {isError ? (
        <div className="rounded-xl border border-red-200 bg-white p-10 text-center"><i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" /><h3 className="mt-3 font-semibold text-slate-900">Could not load KPIs</h3><p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p><button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button></div>
      ) : isLoading ? (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" aria-busy="true">{Array.from({ length: 6 }, (_, index) => <div key={index} className="h-64 animate-pulse rounded-xl border border-slate-200 bg-white" />)}</div>
      ) : list.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center"><span className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400"><i className="fa-solid fa-gauge-high" aria-hidden="true" /></span><h3 className="mt-3 font-semibold text-slate-800">No KPIs found</h3><p className="mt-1 text-sm text-slate-500">Adjust the filters or create a KPI to begin tracking performance.</p>{canManage && <button type="button" onClick={startCreate} className="mt-4 rounded-lg bg-brand-blue px-4 py-2 text-sm font-semibold text-white">Create KPI</button>}</div>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">{list.map((kpi) => <KpiCard key={kpi.id} kpi={kpi} source={sourceOf(kpi)} canManage={canManage} onView={(item) => setDetailId(item.id)} onMeasure={startMeasurement} onEdit={startEdit} onDelete={setDeleteTarget} onRestore={setRestoreTarget} />)}</div>
      )}

      {isFetching && !isLoading && <p className="text-xs font-medium text-slate-400">Refreshing KPIs...</p>}
      <div className="overflow-hidden rounded-xl border border-slate-200 bg-white"><Pagination currentPage={kpis?.current_page || 1} lastPage={kpis?.last_page || 1} total={kpis?.total || 0} from={kpis?.from || 0} to={kpis?.to || 0} onPageChange={setPage} /></div>

      <Modal isOpen={formOpen} onClose={closeForm} title={editingId ? 'Edit KPI' : 'Create KPI'}><KpiForm form={form} setForm={setForm} departments={departments} sources={sources} error={formError} editing={!!editingId} pending={createKpi.isPending || updateKpi.isPending} onSubmit={submitKpi} onCancel={closeForm} /></Modal>
      <Modal isOpen={suggestOpen} onClose={() => setSuggestOpen(false)} title="Suggest KPIs"><KpiSuggestions departments={departments} onAccept={acceptProposal} /></Modal>
      <Modal isOpen={assistantOpen} onClose={() => setAssistantOpen(false)} title="Ask about your KPIs"><KpiAssistant messages={assistantMessages} setMessages={setAssistantMessages} /></Modal>
      <Modal isOpen={!!measurementForm.kpiId} onClose={closeMeasurement} title="Record measurement"><KpiMeasurementForm form={measurementForm} setForm={setMeasurementForm} employees={employees} error={measurementError} pending={addMeasurement.isPending} onSubmit={submitMeasurement} onCancel={closeMeasurement} /></Modal>
      <Modal isOpen={detailId !== null} onClose={() => { setDetailId(null); setExplainError(null) }} title="KPI details">
        <KpiDetails
          kpi={detail}
          source={sourceOf(detail)}
          loading={detailLoading}
          canManage={canManage}
          onMeasure={(item) => { setDetailId(null); startMeasurement(item) }}
          onEdit={startEdit}
          onRecalculate={(item) => recalculate.mutate(item.id)}
          recalculating={recalculate.isPending && recalculate.variables === detail?.id}
          onExplain={(item, measurement, regenerate) => explain.mutate({ kpiId: item.id, employeeId: measurement.employee_id, measurementId: measurement.id, refresh: regenerate })}
          explainingMeasurementId={explain.isPending ? explain.variables?.measurementId ?? null : null}
          explainError={explainError}
        />
      </Modal>
      <ConfirmDialog isOpen={!!deleteTarget} onClose={() => setDeleteTarget(null)} onConfirm={(reason) => archiveKpi.mutate({ id: deleteTarget.id, reason })} title="Archive KPI" message={`Archive “${deleteTarget?.name || ''}”? You can restore it later from the Archived view.`} confirmLabel="Archive" variant="warning" showReason />
      <ConfirmDialog isOpen={!!restoreTarget} onClose={() => setRestoreTarget(null)} onConfirm={() => restoreKpi.mutate(restoreTarget.id)} title="Restore KPI" message={`Restore “${restoreTarget?.name || ''}”? It returns to the active list.`} confirmLabel="Restore" variant="primary" />
    </div>
  )
}
