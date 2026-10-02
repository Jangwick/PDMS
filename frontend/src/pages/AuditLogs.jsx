import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import Pagination from '../components/ui/Pagination'
import { api } from '../lib/api'
const statusColors = {
  success: 'bg-emerald-50 text-emerald-700 border-emerald-100',
  failure: 'bg-red-50 text-red-700 border-red-100',
}

const actionColors = {
  created: 'bg-blue-50 text-blue-700',
  updated: 'bg-amber-50 text-amber-700',
  deleted: 'bg-red-50 text-red-700',
  viewed: 'bg-slate-100 text-slate-600',
  login: 'bg-purple-50 text-purple-700',
  logout: 'bg-purple-50 text-purple-700',
  failed_login: 'bg-red-50 text-red-700',
  registered: 'bg-emerald-50 text-emerald-700',
}

function buildQueryParams(filters, page) {
  const params = new URLSearchParams()
  if (filters.search) params.set('search', filters.search)
  if (filters.user_id) params.set('user_id', filters.user_id)
  if (filters.action) params.set('action', filters.action)
  if (filters.entity_type) params.set('entity_type', filters.entity_type)
  if (filters.status) params.set('status', filters.status)
  if (filters.date_from) params.set('date_from', filters.date_from)
  if (filters.date_to) params.set('date_to', filters.date_to)
  params.set('page', page)
  params.set('per_page', '15')
  return params.toString()
}

function toPairs(object) {
  if (!object || typeof object !== 'object') return []
  return Object.entries(object).map(([key, value]) => ({ key, value }))
}

function ValueList({ title, values, empty }) {
  return (
    <div className="rounded-lg border border-slate-200 bg-white p-3">
      <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">{title}</p>
      {values ? (
        <ul className="space-y-1 text-xs text-slate-600">
          {toPairs(values).map(({ key, value }) => (
            <li key={key} className="break-words">
              <span className="font-medium text-slate-800">{key}:</span> {typeof value === 'object' ? JSON.stringify(value) : String(value ?? '-')}
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-xs text-slate-400">{empty}</p>
      )}
    </div>
  )
}

export default function AuditLogs() {
  const [filters, setFilters] = useState({
    search: '',
    user_id: '',
    action: '',
    entity_type: '',
    status: '',
    date_from: '',
    date_to: '',
  })
  const [page, setPage] = useState(1)
  const [selectedLog, setSelectedLog] = useState(null)

  const params = useMemo(() => buildQueryParams(filters, page), [filters, page])

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['audit-logs', filters, page],
    queryFn: async () => (await api.get(`/audit-logs?${params}`)).data,
  })

  const summary = data?.summary || {}
  const logs = data?.data || []

  const uniqueActions = useMemo(() => [...new Set((data?.data || []).map((l) => l.action).filter(Boolean))].sort(), [data])
  const uniqueTypes = useMemo(() => [...new Set((data?.data || []).map((l) => l.entity_type).filter(Boolean))].sort(), [data])

  const handleFilterChange = (key, value) => {
    setFilters((prev) => ({ ...prev, [key]: value }))
    setPage(1)
  }

  const clearFilters = () => {
    setFilters({
      search: '',
      user_id: '',
      action: '',
      entity_type: '',
      status: '',
      date_from: '',
      date_to: '',
    })
    setPage(1)
  }

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Monitoring</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Audit Logs</h1>
            <p className="mt-1 text-sm text-slate-500">Track every action across the system.</p>
          </div>
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => refetch()}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
              <i className="fa-solid fa-rotate" aria-hidden="true" />
              Refresh
            </button>
          </div>
        </header>

        <section className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Total events</p>
            <p className="mt-1 text-2xl font-bold text-slate-900">{summary.total_count ?? 0}</p>
          </article>
          <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Today</p>
            <p className="mt-1 text-2xl font-bold text-slate-900">{summary.today ?? 0}</p>
          </article>
          <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Failures</p>
            <p className="mt-1 text-2xl font-bold text-red-600">{summary.failures ?? 0}</p>
          </article>
          <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Pages</p>
            <p className="mt-1 text-2xl font-bold text-slate-900">
              {summary.current_page ?? 1} / {summary.last_page ?? 1}
            </p>
          </article>
        </section>

        <section className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
              <label className="text-xs font-semibold text-slate-700">Search</label>
              <input
                type="text"
                value={filters.search}
                onChange={(e) => handleFilterChange('search', e.target.value)}
                placeholder="Action, entity, description..."
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              />
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">User ID</label>
              <input
                type="number"
                value={filters.user_id}
                onChange={(e) => handleFilterChange('user_id', e.target.value)}
                placeholder="User ID"
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              />
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">Action</label>
              <select
                value={filters.action}
                onChange={(e) => handleFilterChange('action', e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              >
                <option value="">All actions</option>
                {uniqueActions.map((action) => (
                  <option key={action} value={action}>
                    {action}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">Entity type</label>
              <select
                value={filters.entity_type}
                onChange={(e) => handleFilterChange('entity_type', e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              >
                <option value="">All types</option>
                {uniqueTypes.map((type) => (
                  <option key={type} value={type}>
                    {type}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">Status</label>
              <select
                value={filters.status}
                onChange={(e) => handleFilterChange('status', e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              >
                <option value="">All statuses</option>
                <option value="success">Success</option>
                <option value="failure">Failure</option>
              </select>
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">From</label>
              <input
                type="date"
                value={filters.date_from}
                onChange={(e) => handleFilterChange('date_from', e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              />
            </div>
            <div>
              <label className="text-xs font-semibold text-slate-700">To</label>
              <input
                type="date"
                value={filters.date_to}
                onChange={(e) => handleFilterChange('date_to', e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              />
            </div>
            <div className="flex items-end">
              <button
                type="button"
                onClick={clearFilters}
                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear filters
              </button>
            </div>
          </div>
        </section>

        <section className="rounded-xl border border-slate-200 bg-white shadow-sm">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                  <th className="px-4 py-3">Time</th>
                  <th className="px-4 py-3">User</th>
                  <th className="px-4 py-3">Action</th>
                  <th className="px-4 py-3">Entity</th>
                  <th className="px-4 py-3">Description</th>
                  <th className="px-4 py-3">Status</th>
                  <th className="px-4 py-3">IP</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {isLoading ? (
                  <tr>
                    <td colSpan="7" className="py-8 text-center text-slate-500">Loading audit logs...</td>
                  </tr>
                ) : isError ? (
                  <tr>
                    <td colSpan="7" className="py-8 text-center text-red-600">
                      {error?.response?.data?.message || 'Failed to load audit logs.'}
                    </td>
                  </tr>
                ) : logs.length === 0 ? (
                  <tr>
                    <td colSpan="7" className="py-8 text-center text-slate-500">No audit logs found.</td>
                  </tr>
                ) : (
                  logs.map((log) => (
                    <tr
                      key={log.id}
                      onClick={() => setSelectedLog(log)}
                      onKeyDown={(e) => { if (e.key === 'Enter') setSelectedLog(log) }}
                      tabIndex={0}
                      title="View details"
                      className="cursor-pointer hover:bg-slate-50 focus:bg-slate-50 focus:outline-none"
                    >
                      <td className="px-4 py-3 text-slate-500">
                        {log.created_at ? new Date(log.created_at).toLocaleString() : '-'}
                      </td>
                      <td className="px-4 py-3 text-slate-700">
                        {log.user ? log.user.name : <span className="text-slate-400">System</span>}
                      </td>
                      <td className="px-4 py-3">
                        <span className={`inline-flex rounded px-2 py-0.5 text-xs font-semibold ${actionColors[log.action] || 'bg-slate-100 text-slate-600'}`}>
                          {log.action}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-slate-600">
                        {log.entity_type}
                        {log.entity_id ? ` #${log.entity_id}` : ''}
                      </td>
                      <td className="px-4 py-3 text-slate-600 max-w-xs truncate" title={log.description}>
                        {log.description || '-'}
                      </td>
                      <td className="px-4 py-3">
                        <span className={`inline-flex rounded border px-2 py-0.5 text-xs font-semibold ${statusColors[log.status] || 'bg-slate-100 text-slate-600'}`}>
                          {log.status}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-slate-500">{log.ip_address || '-'}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
          {!isLoading && !isError && summary && (
            <Pagination
              currentPage={summary.current_page}
              lastPage={summary.last_page}
              total={summary.total_count}
              from={summary.from}
              to={summary.to}
              onPageChange={setPage}
            />
          )}
        </section>
      </div>

      <Modal isOpen={!!selectedLog} onClose={() => setSelectedLog(null)} title={`Audit log #${selectedLog?.id ?? ''}`}>
        {selectedLog && (
          <div className="space-y-4">
            <dl className="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Time</dt>
                <dd className="mt-0.5 text-slate-800">{selectedLog.created_at ? new Date(selectedLog.created_at).toLocaleString() : '-'}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">User</dt>
                <dd className="mt-0.5 text-slate-800">{selectedLog.user ? selectedLog.user.name : 'System'}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Action</dt>
                <dd className="mt-0.5">
                  <span className={`inline-flex rounded px-2 py-0.5 text-xs font-semibold ${actionColors[selectedLog.action] || 'bg-slate-100 text-slate-600'}`}>{selectedLog.action}</span>
                </dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Status</dt>
                <dd className="mt-0.5">
                  <span className={`inline-flex rounded border px-2 py-0.5 text-xs font-semibold ${statusColors[selectedLog.status] || 'bg-slate-100 text-slate-600'}`}>{selectedLog.status}</span>
                </dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Entity</dt>
                <dd className="mt-0.5 break-words text-slate-800">{selectedLog.entity_type}{selectedLog.entity_id ? ` #${selectedLog.entity_id}` : ''}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">IP address</dt>
                <dd className="mt-0.5 text-slate-800">{selectedLog.ip_address || '-'}</dd>
              </div>
              <div className="sm:col-span-2">
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Description</dt>
                <dd className="mt-0.5 break-words text-slate-800">{selectedLog.description || '-'}</dd>
              </div>
            </dl>

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
              <ValueList title="Old values" values={selectedLog.old_values} empty="No old values." />
              <ValueList title="New values" values={selectedLog.new_values} empty="No new values." />
            </div>
            {selectedLog.metadata && Object.keys(selectedLog.metadata).length > 0 && (
              <div className="rounded-lg border border-slate-200 bg-white p-3">
                <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Metadata</p>
                <pre className="overflow-x-auto text-xs text-slate-600">{JSON.stringify(selectedLog.metadata, null, 2)}</pre>
              </div>
            )}
          </div>
        )}
      </Modal>
    </MainLayout>
  )
}
