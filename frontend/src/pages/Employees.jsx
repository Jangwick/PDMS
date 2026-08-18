import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import EmployeeForm from '../components/employees/EmployeeForm'
import EmployeeRow from '../components/employees/EmployeeRow'
import EmployeeDetails from '../components/employees/EmployeeDetails'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Pagination from '../components/ui/Pagination'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const initialForm = {
  name: '', email: '', password: '', role: 'Employee', employee_code: '',
  department_id: '', job_position_id: '', hire_date: '', status: 'active',
}

const initialFilters = { department_id: '', job_position_id: '', status: '' }

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

function SummaryCard({ label, value, icon, tone, isLoading }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex items-center justify-between gap-3">
        <div><p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>{isLoading ? <div className="mt-2 h-7 w-12 animate-pulse rounded bg-slate-100" /> : <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>}</div>
        <span className={`flex h-10 w-10 items-center justify-center rounded-lg ${tone}`}><i className={`fa-solid ${icon}`} aria-hidden="true" /></span>
      </div>
    </article>
  )
}

export default function Employees() {
  const queryClient = useQueryClient()
  const { roles } = useAuthStore()
  const canManage = roles.some((role) => ['Manager', 'HR Admin', 'System Admin'].includes(typeof role === 'string' ? role : role?.name))
  const [showForm, setShowForm] = useState(false)
  const [editingId, setEditingId] = useState(null)
  const [form, setForm] = useState(initialForm)
  const [formError, setFormError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [detailId, setDetailId] = useState(null)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [filters, setFilters] = useState(initialFilters)
  const [page, setPage] = useState(1)
  const [selectedIds, setSelectedIds] = useState([])
  const [bulkStatus, setBulkStatus] = useState('')
  const [notice, setNotice] = useState(null)
  const [isExporting, setIsExporting] = useState(false)

  useEffect(() => {
    const timeout = setTimeout(() => {
      setSearch(searchInput.trim())
      setPage(1)
    }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  useEffect(() => setSelectedIds([]), [page, search, filters])

  const queryParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (search) params.set('search', search)
    Object.entries(filters).forEach(([key, value]) => value && params.set(key, value))
    return params.toString()
  }, [page, search, filters])

  const { data: employees, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['employees', page, search, filters],
    queryFn: async () => (await api.get(`/employees?${queryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const { data: departments = [] } = useQuery({
    queryKey: ['departments-select'],
    queryFn: async () => (await api.get('/departments?per_page=100')).data,
    select: asList,
  })

  const { data: positions = [] } = useQuery({
    queryKey: ['job-positions-select'],
    queryFn: async () => (await api.get('/job-positions?per_page=100')).data,
    select: asList,
  })

  const { data: employeeDetails, isLoading: detailsLoading } = useQuery({
    queryKey: ['employee-details', detailId],
    queryFn: async () => (await api.get(`/employees/${detailId}`)).data,
    enabled: detailId !== null,
  })

  const resetForm = () => {
    setForm(initialForm)
    setFormError('')
    setEditingId(null)
    setShowForm(false)
  }

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refreshEmployees = () => {
    queryClient.invalidateQueries({ queryKey: ['employees'] })
    queryClient.invalidateQueries({ queryKey: ['employee-details'] })
  }

  const createEmployee = useMutation({
    mutationFn: (payload) => api.post('/employees', payload),
    onSuccess: () => { refreshEmployees(); resetForm(); showNotice('Employee added successfully.') },
    onError: (mutationError) => setFormError(apiError(mutationError, 'Failed to create employee.')),
  })

  const updateEmployee = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/employees/${id}`, payload),
    onSuccess: () => { refreshEmployees(); resetForm(); setDetailId(null); showNotice('Employee updated successfully.') },
    onError: (mutationError) => setFormError(apiError(mutationError, 'Failed to update employee.')),
  })

  const deleteEmployee = useMutation({
    mutationFn: (id) => api.delete(`/employees/${id}`),
    onSuccess: () => { refreshEmployees(); setSelectedIds([]); showNotice('Employee deleted successfully.') },
    onError: (mutationError) => showNotice(apiError(mutationError, 'Failed to delete employee.'), 'error'),
  })

  const bulkUpdate = useMutation({
    mutationFn: () => api.patch('/employees/bulk-status', { employee_ids: selectedIds, status: bulkStatus }),
    onSuccess: ({ data }) => { refreshEmployees(); setSelectedIds([]); setBulkStatus(''); showNotice(data.message) },
    onError: (mutationError) => showNotice(apiError(mutationError, 'Bulk update failed.'), 'error'),
  })

  const employeesList = asList(employees)
  const departmentList = asList(departments)
  const positionList = asList(positions)
  const summary = employees?.summary || {}
  const pageIds = employeesList.map((employee) => employee.id)
  const allPageSelected = canManage && pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id))
  const filteredPositions = filters.department_id ? positionList.filter((position) => String(position.department_id) === String(filters.department_id)) : positionList

  const updateFilter = (key, value) => {
    setFilters((current) => ({ ...current, [key]: value, ...(key === 'department_id' ? { job_position_id: '' } : {}) }))
    setPage(1)
  }

  const clearFilters = () => {
    setSearchInput('')
    setSearch('')
    setFilters(initialFilters)
    setPage(1)
  }

  const startEdit = (employee) => {
    const role = employee.user?.roles?.[0]
    setForm({
      name: employee.user?.name || '', email: employee.user?.email || '', password: '',
      role: typeof role === 'string' ? role : role?.name || 'Employee', employee_code: employee.employee_code || '',
      department_id: employee.department_id || '', job_position_id: employee.job_position_id || '',
      hire_date: employee.hire_date ? String(employee.hire_date).slice(0, 10) : '', status: employee.status || 'active',
    })
    setEditingId(employee.id)
    setFormError('')
    setShowForm(true)
  }

  const handleSubmit = (event) => {
    event.preventDefault()
    setFormError('')
    const payload = { ...form }
    if (editingId && !form.password) delete payload.password
    if (editingId) updateEmployee.mutate({ id: editingId, payload })
    else createEmployee.mutate(payload)
  }

  const toggleSelected = (id) => setSelectedIds((current) => current.includes(id) ? current.filter((selectedId) => selectedId !== id) : [...current, id])
  const togglePage = () => setSelectedIds(allPageSelected ? selectedIds.filter((id) => !pageIds.includes(id)) : [...new Set([...selectedIds, ...pageIds])])

  const exportEmployees = async () => {
    setIsExporting(true)
    try {
      const response = await api.get(`/employees/export?${queryParams}`, { responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const link = document.createElement('a')
      link.href = url
      link.download = `employees-${new Date().toISOString().slice(0, 10)}.csv`
      link.click()
      URL.revokeObjectURL(url)
      showNotice('Employee export downloaded.')
    } catch (exportError) {
      showNotice(apiError(exportError, 'Failed to export employees.'), 'error')
    } finally {
      setIsExporting(false)
    }
  }

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div><p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">People operations</p><h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Employee management</h1><p className="mt-1 text-sm text-slate-500">Search, organize, and maintain workforce records.</p></div>
          {canManage && <div className="flex flex-wrap gap-2"><button type="button" onClick={exportEmployees} disabled={isExporting} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 disabled:opacity-60"><i className={`fa-solid ${isExporting ? 'fa-circle-notch animate-spin' : 'fa-file-arrow-down'}`} aria-hidden="true" />{isExporting ? 'Exporting...' : 'Export CSV'}</button><button type="button" onClick={() => setShowForm(true)} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"><i className="fa-solid fa-plus" aria-hidden="true" />Add employee</button></div>}
        </header>

        {notice && <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}><i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />{notice.message}</div>}

        <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Employee summary">
          <SummaryCard label="Total employees" value={summary.total ?? 0} icon="fa-users" tone="bg-slate-100 text-slate-700" isLoading={isLoading} />
          <SummaryCard label="Active" value={summary.active ?? 0} icon="fa-user-check" tone="bg-emerald-50 text-emerald-700" isLoading={isLoading} />
          <SummaryCard label="Inactive" value={summary.inactive ?? 0} icon="fa-user-clock" tone="bg-amber-50 text-amber-700" isLoading={isLoading} />
          <SummaryCard label="Terminated" value={summary.terminated ?? 0} icon="fa-user-slash" tone="bg-red-50 text-red-700" isLoading={isLoading} />
        </section>

        <section className="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="directory-heading">
          <div className="border-b border-slate-200 p-4 sm:p-5">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
              <div><h2 id="directory-heading" className="text-base font-semibold text-slate-900">Employee directory</h2><p className="mt-0.5 text-xs text-slate-500">{employees?.total ?? 0} matching records</p></div>
              <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:max-w-4xl xl:grid-cols-[1.5fr_repeat(3,1fr)_auto]">
                <label className="relative"><span className="sr-only">Search employees</span><i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" /><input type="search" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} placeholder="Search name, email, or code" className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100" /></label>
                <select aria-label="Filter by department" value={filters.department_id} onChange={(event) => updateFilter('department_id', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"><option value="">All departments</option>{departmentList.map((department) => <option key={department.id} value={department.id}>{department.name}</option>)}</select>
                <select aria-label="Filter by position" value={filters.job_position_id} onChange={(event) => updateFilter('job_position_id', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"><option value="">All positions</option>{filteredPositions.map((position) => <option key={position.id} value={position.id}>{position.title}</option>)}</select>
                <select aria-label="Filter by status" value={filters.status} onChange={(event) => updateFilter('status', event.target.value)} className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option><option value="terminated">Terminated</option></select>
                <button type="button" onClick={clearFilters} className="rounded-lg px-3 py-2.5 text-sm font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300">Clear</button>
              </div>
            </div>
          </div>

          {canManage && selectedIds.length > 0 && <div className="flex flex-col gap-3 border-b border-blue-200 bg-blue-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"><p className="text-sm font-semibold text-blue-900">{selectedIds.length} employee{selectedIds.length === 1 ? '' : 's'} selected</p><div className="flex flex-col gap-2 sm:flex-row"><select aria-label="Bulk status" value={bulkStatus} onChange={(event) => setBulkStatus(event.target.value)} className="rounded-lg border border-blue-200 bg-white px-3 py-2 text-sm text-slate-700"><option value="">Choose status</option><option value="active">Active</option><option value="inactive">Inactive</option><option value="terminated">Terminated</option></select><button type="button" disabled={!bulkStatus || bulkUpdate.isPending} onClick={() => bulkUpdate.mutate()} className="rounded-lg bg-brand-blue px-3 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{bulkUpdate.isPending ? 'Updating...' : 'Apply to selected'}</button><button type="button" onClick={() => setSelectedIds([])} className="px-3 py-2 text-sm font-semibold text-blue-700">Clear selection</button></div></div>}

          {isError ? (
            <div className="p-10 text-center" role="alert"><i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" /><h3 className="mt-3 font-semibold text-slate-900">Could not load employees</h3><p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p><button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button></div>
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full min-w-[980px] text-left text-sm">
                  <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500"><tr>{canManage && <th className="py-3 pl-4 pr-2"><input type="checkbox" checked={allPageSelected} onChange={togglePage} aria-label="Select all employees on this page" className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-blue-300" /></th>}<th className="py-3 pr-4">Employee</th><th className="py-3 pr-4">Code</th><th className="py-3 pr-4">Department</th><th className="py-3 pr-4">Position / role</th><th className="py-3 pr-4">Hire date</th><th className="py-3 pr-4">Status</th><th className="py-3 pr-4 text-right">Actions</th></tr></thead>
                  <tbody className="divide-y divide-slate-100">{isLoading ? Array.from({ length: 6 }, (_, index) => <tr key={index}><td colSpan={canManage ? 8 : 7} className="px-4 py-3"><div className="h-10 animate-pulse rounded-lg bg-slate-100" /></td></tr>) : employeesList.length === 0 ? <tr><td colSpan={canManage ? 8 : 7} className="px-4 py-14 text-center"><i className="fa-solid fa-users-slash text-2xl text-slate-300" aria-hidden="true" /><h3 className="mt-3 font-semibold text-slate-700">No employees found</h3><p className="mt-1 text-sm text-slate-500">Try adjusting or clearing the current filters.</p></td></tr> : employeesList.map((employee) => <EmployeeRow key={employee.id} emp={employee} canManage={canManage} selected={selectedIds.includes(employee.id)} onSelect={toggleSelected} onView={(item) => setDetailId(item.id)} onEdit={startEdit} onDelete={setDeleteTarget} />)}</tbody>
                </table>
              </div>
              {isFetching && !isLoading && <div className="border-t border-slate-100 px-5 py-2 text-xs font-medium text-slate-400">Refreshing directory...</div>}
              <div className="px-4 pb-4"><Pagination currentPage={employees?.current_page || 1} lastPage={employees?.last_page || 1} total={employees?.total || 0} from={employees?.from || 0} to={employees?.to || 0} onPageChange={setPage} /></div>
            </>
          )}
        </section>
      </div>

      <Modal isOpen={showForm} onClose={resetForm} title={editingId ? 'Edit employee' : 'Add employee'}><EmployeeForm form={form} setForm={setForm} formError={formError} editingId={editingId} departments={departmentList} positions={positionList} isPending={createEmployee.isPending || updateEmployee.isPending} onSubmit={handleSubmit} onCancel={resetForm} /></Modal>
      <Modal isOpen={detailId !== null} onClose={() => setDetailId(null)} title="Employee profile"><EmployeeDetails employee={employeeDetails} isLoading={detailsLoading} canManage={canManage} onEdit={(employee) => { setDetailId(null); startEdit(employee) }} /></Modal>
      <ConfirmDialog isOpen={deleteTarget !== null} onClose={() => setDeleteTarget(null)} onConfirm={() => { deleteEmployee.mutate(deleteTarget.id); setDeleteTarget(null) }} title="Delete employee" message={`Delete ${deleteTarget?.user?.name || deleteTarget?.employee_code}? This permanently removes the employee record, linked account, and related assignments.`} confirmLabel={deleteEmployee.isPending ? 'Deleting...' : 'Delete'} variant="danger" />
    </MainLayout>
  )
}
