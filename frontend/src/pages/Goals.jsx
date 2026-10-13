import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import GoalCard from '../components/goals/GoalCard'
import GoalDetails from '../components/goals/GoalDetails'
import GoalForm from '../components/goals/GoalForm'
import GoalKpis from '../components/goals/GoalKpis'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { goalProgress } from '../lib/goals'

// A new goal starts at medium urgency.
const emptyForm = { title: '', description: '', employee_id: '', status: 'active', due_date: '', weight: 50, assignee_ids: [], tasks: [] }
const emptyFilters = { status: '', employee_id: '', urgency: '' }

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
  return <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><div className="flex items-center justify-between gap-3"><div><p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>{loading ? <div className="mt-2 h-7 w-12 animate-pulse rounded bg-slate-100" /> : <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>}</div><span className={`flex h-10 w-10 items-center justify-center rounded-lg ${tone}`}><i className={`fa-solid ${icon}`} aria-hidden="true" /></span></div></article>
}

export default function Goals() {
  const queryClient = useQueryClient()
  const { user, roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))
  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [filters, setFilters] = useState(emptyFilters)
  const [form, setForm] = useState(emptyForm)
  const [editingId, setEditingId] = useState(null)
  const [showForm, setShowForm] = useState(false)
  const [formError, setFormError] = useState('')
  const [detailId, setDetailId] = useState(null)
  const [progressGoal, setProgressGoal] = useState(null)
  const [progress, setProgress] = useState({ progress_percent: '', note: '' })
  const [progressError, setProgressError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [archived, setArchived] = useState('0')

  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  const queryParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(page), archived })
    if (search) params.set('search', search)
    Object.entries(filters).forEach(([key, value]) => value && params.set(key, value))
    return params.toString()
  }, [page, search, filters, archived])

  const { data: goals, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['goals', page, search, filters, archived],
    queryFn: async () => (await api.get(`/goals?${queryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: employeePayload } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  const { data: goalDetails, isLoading: detailsLoading } = useQuery({
    queryKey: ['goal-details', detailId],
    queryFn: async () => (await api.get(`/goals/${detailId}`)).data,
    enabled: detailId !== null,
  })

  const employees = asList(employeePayload)
  const goalList = asList(goals)
  const summary = goals?.summary || {}

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refreshGoals = () => {
    queryClient.invalidateQueries({ queryKey: ['goals'] })
    queryClient.invalidateQueries({ queryKey: ['goal-details'] })
    // Goals feed KPIs: the strip above the list shows the new numbers straight away.
    queryClient.invalidateQueries({ queryKey: ['kpis'] })
  }

  const resetForm = () => { setForm(emptyForm); setEditingId(null); setFormError(''); setShowForm(false) }
  const closeProgress = () => { setProgressGoal(null); setProgress({ progress_percent: '', note: '' }); setProgressError('') }

  useEffect(() => {
    if (progressGoal) setProgress({ progress_percent: goalProgress(progressGoal), note: '' })
  }, [progressGoal])

  const createGoal = useMutation({
    mutationFn: (payload) => api.post('/goals', payload),
    onSuccess: () => { refreshGoals(); resetForm(); showNotice('Goal created successfully.') },
    onError: (mutationError) => setFormError(apiError(mutationError, 'Failed to create goal.')),
  })

  const updateGoal = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/goals/${id}`, payload),
    onSuccess: () => { refreshGoals(); resetForm(); setDetailId(null); showNotice('Goal updated successfully.') },
    onError: (mutationError) => setFormError(apiError(mutationError, 'Failed to update goal.')),
  })

  const archiveGoal = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/goals/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshGoals(); setDetailId(null); showNotice('Goal archived. You can restore it from the Archived view.') },
    onError: (mutationError) => showNotice(apiError(mutationError, 'Failed to archive goal.'), 'error'),
  })

  const restoreGoal = useMutation({
    mutationFn: (id) => api.post(`/goals/${id}/restore`),
    onSuccess: () => { refreshGoals(); showNotice('Goal restored.') },
    onError: (mutationError) => showNotice(apiError(mutationError, 'Failed to restore goal.'), 'error'),
  })

  const addProgress = useMutation({
    mutationFn: () => api.post(`/goals/${progressGoal.id}/updates`, { progress_percent: Number(progress.progress_percent), note: progress.note }),
    onSuccess: () => { refreshGoals(); closeProgress(); showNotice('Progress updated successfully.') },
    onError: (mutationError) => setProgressError(apiError(mutationError, 'Failed to update progress.')),
  })

  // Ticking a task moves the goal's progress, so everything that shows goals or their KPIs refreshes.
  const toggleTask = useMutation({
    mutationFn: ({ goalId, task }) => api.put(`/goals/${goalId}/tasks/${task.id}`, { is_done: !task.is_done }),
    onSuccess: refreshGoals,
  })

  const canEdit = (goal) => canManage || goal.employee?.user?.id === user?.id
  const canTickTask = (goal) => (task) => canEdit(goal) || task.employee?.user?.id === user?.id
  const startEdit = (goal) => {
    setForm({
      title: goal.title || '', description: goal.description || '', employee_id: goal.employee_id || '', status: goal.status || 'active', due_date: goal.due_date ? String(goal.due_date).slice(0, 10) : '', weight: Number(goal.weight || 0),
      assignee_ids: (goal.assignees || []).map((assignee) => assignee.employee_id),
      tasks: (goal.tasks || []).map((task) => ({ id: task.id, title: task.title, employee_id: task.employee_id || '' })),
    })
    setEditingId(goal.id)
    setFormError('')
    setShowForm(true)
  }

  const submitGoal = (event) => {
    event.preventDefault()
    const payload = {
      ...form,
      weight: Number(form.weight) || 0,
      // The whole lists go up each time: what is no longer in them is removed on the server.
      tasks: form.tasks.filter((task) => task.title.trim()).map((task) => ({ id: task.id, title: task.title.trim(), employee_id: task.employee_id ? Number(task.employee_id) : null })),
    }
    if (!canManage) delete payload.employee_id
    if (editingId) updateGoal.mutate({ id: editingId, payload })
    else createGoal.mutate(payload)
  }

  const updateFilter = (key, value) => { setFilters((current) => ({ ...current, [key]: value })); setPage(1) }
  const clearFilters = () => { setSearchInput(''); setSearch(''); setFilters(emptyFilters); setPage(1) }

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"><div><p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Performance planning</p><h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{canManage ? 'Goals management' : 'My goals'}</h1><p className="mt-1 text-sm text-slate-500">{canManage ? 'Set clear outcomes, monitor deadlines, and capture progress.' : 'Your targets, deadlines, and progress check-ins.'}</p></div>{canManage && <button type="button" onClick={() => setShowForm(true)} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"><i className="fa-solid fa-plus" aria-hidden="true" />Create goal</button>}</header>

        {notice && <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}><i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />{notice.message}</div>}

        <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Goal summary"><SummaryCard label="Total goals" value={summary.total ?? 0} icon="fa-bullseye" tone="bg-slate-100 text-slate-700" loading={isLoading} /><SummaryCard label="Active" value={summary.active ?? 0} icon="fa-person-running" tone="bg-blue-50 text-blue-700" loading={isLoading} /><SummaryCard label="Completed" value={summary.completed ?? 0} icon="fa-circle-check" tone="bg-emerald-50 text-emerald-700" loading={isLoading} /><SummaryCard label="Overdue" value={summary.overdue ?? 0} icon="fa-clock" tone="bg-red-50 text-red-700" loading={isLoading} /></section>

        <GoalKpis canManage={canManage} />

        <section aria-labelledby="goal-list-heading"><div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between"><div><h2 id="goal-list-heading" className="text-base font-semibold text-slate-900">Goal portfolio</h2><p className="mt-0.5 text-xs text-slate-500">{goals?.total ?? 0} matching goals</p></div><div className={`grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 ${canManage ? 'xl:max-w-5xl xl:grid-cols-[1.5fr_repeat(3,1fr)_auto]' : 'xl:max-w-3xl xl:grid-cols-[1.5fr_repeat(2,1fr)_auto]'}`}><label className="relative"><span className="sr-only">Search goals</span><i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" /><input type="search" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} placeholder="Search goals" className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100" /></label><select aria-label="Filter by status" value={filters.status} onChange={(event) => updateFilter('status', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All statuses</option><option value="draft">Draft</option><option value="active">Active</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select>{canManage && <select aria-label="Filter by employee" value={filters.employee_id} onChange={(event) => updateFilter('employee_id', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All employees</option>{employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.user?.name}</option>)}</select>}<select aria-label="Filter by urgency" value={filters.urgency} onChange={(event) => updateFilter('urgency', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"><option value="">All urgencies</option><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option></select><button type="button" onClick={clearFilters} className="rounded-lg px-3 py-2.5 text-sm font-semibold text-slate-500 hover:bg-slate-100">Clear</button></div></div><div className="mt-4 max-w-sm"><ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="Goal archive filter" /></div></div>

          {isError ? <div className="rounded-xl border border-red-200 bg-white p-10 text-center"><i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" /><h3 className="mt-3 font-semibold text-slate-900">Could not load goals</h3><p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p><button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button></div> : isLoading ? <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Loading goals">{Array.from({ length: 6 }, (_, index) => <div key={index} className="h-72 animate-pulse rounded-xl border border-slate-200 bg-white" />)}</div> : goalList.length === 0 ? <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center"><i className="fa-solid fa-bullseye text-3xl text-slate-300" aria-hidden="true" /><h3 className="mt-3 font-semibold text-slate-800">No goals found</h3><p className="mt-1 text-sm text-slate-500">Create a goal or adjust the current filters.</p></div> : <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">{goalList.map((goal) => <GoalCard key={goal.id} goal={goal} canEdit={canEdit(goal)} canDelete={canManage} onView={(item) => setDetailId(item.id)} onEdit={startEdit} onDelete={setDeleteTarget} onRestore={setRestoreTarget} onProgress={setProgressGoal} />)}</div>}
          {isFetching && !isLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing goals...</p>}
          <div className="mt-4"><Pagination currentPage={goals?.current_page || 1} lastPage={goals?.last_page || 1} total={goals?.total || 0} from={goals?.from || 0} to={goals?.to || 0} onPageChange={setPage} /></div>
        </section>
      </div>

      <Modal isOpen={showForm} onClose={resetForm} title={editingId ? 'Edit goal' : 'Create goal'}><GoalForm form={form} setForm={setForm} employees={employees} canManage={canManage} editing={editingId !== null} error={formError} isPending={createGoal.isPending || updateGoal.isPending} onSubmit={submitGoal} onCancel={resetForm} selfUserId={user?.id} /></Modal>
      <Modal isOpen={detailId !== null} onClose={() => setDetailId(null)} title="Goal details"><GoalDetails goal={goalDetails} isLoading={detailsLoading} canEdit={goalDetails ? canEdit(goalDetails) : false} canDelete={canManage} onEdit={(goal) => { setDetailId(null); startEdit(goal) }} onDelete={(goal) => { setDetailId(null); setDeleteTarget(goal) }} onRestore={(goal) => { setDetailId(null); setRestoreTarget(goal) }} onProgress={(goal) => { setDetailId(null); setProgressGoal(goal) }} canTickTask={goalDetails ? (task) => !goalDetails.archived_at && canTickTask(task) : () => false} onToggleTask={(task) => toggleTask.mutate({ goalId: goalDetails.id, task })} togglingTaskId={toggleTask.isPending ? toggleTask.variables?.task.id : null} taskError={toggleTask.isError ? apiError(toggleTask.error, 'Could not update the task.') : null} /></Modal>
      <Modal isOpen={progressGoal !== null} onClose={closeProgress} title="Update progress"><form onSubmit={(event) => { event.preventDefault(); setProgressError(''); addProgress.mutate() }} className="space-y-4">{progressError && <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{progressError}</div>}<div><label htmlFor="goal-progress" className="text-xs font-semibold text-slate-700">Progress percentage</label><input id="goal-progress" required type="number" min="0" max="100" step="0.01" value={progress.progress_percent} onChange={(event) => setProgress({ ...progress, progress_percent: event.target.value })} className="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-blue focus:outline-none focus:ring-2 focus:ring-blue-100" /></div><div><label htmlFor="goal-progress-note" className="text-xs font-semibold text-slate-700">Progress note</label><textarea id="goal-progress-note" rows="4" maxLength="2000" value={progress.note} onChange={(event) => setProgress({ ...progress, note: event.target.value })} placeholder="Describe what changed or was completed." className="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-blue focus:outline-none focus:ring-2 focus:ring-blue-100" /></div><div className="flex justify-end gap-3 border-t border-slate-200 pt-4"><button type="button" onClick={closeProgress} className="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Cancel</button><button type="submit" disabled={addProgress.isPending} className="rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{addProgress.isPending ? 'Saving...' : 'Save progress'}</button></div></form></Modal>
      <ConfirmDialog isOpen={deleteTarget !== null} onClose={() => setDeleteTarget(null)} onConfirm={(reason) => archiveGoal.mutate({ id: deleteTarget.id, reason })} title="Archive goal" message={`Archive “${deleteTarget?.title}”? You can restore it later from the Archived view.`} confirmLabel="Archive" variant="warning" showReason />
      <ConfirmDialog isOpen={restoreTarget !== null} onClose={() => setRestoreTarget(null)} onConfirm={() => restoreGoal.mutate(restoreTarget.id)} title="Restore goal" message={`Restore “${restoreTarget?.title}”? It returns to the active list.`} confirmLabel="Restore" variant="primary" />
    </MainLayout>
  )
}
