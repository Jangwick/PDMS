import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

const STEPS = [
  { key: 'departments', label: 'Departments', icon: 'fa-building' },
  { key: 'positions', label: 'Job positions', icon: 'fa-briefcase' },
  { key: 'employees', label: 'Employees', icon: 'fa-users' },
  { key: 'workforce', label: 'WFM workforce records', icon: 'fa-clock' },
  { key: 'competencies', label: 'Competencies → gateway', icon: 'fa-layer-group', push: true },
  { key: 'kpis', label: 'KPIs → gateway', icon: 'fa-gauge', push: true },
  { key: 'goals', label: 'Goals → gateway', icon: 'fa-bullseye', push: true },
  { key: 'reviews', label: 'Reviews → gateway', icon: 'fa-clipboard-check', push: true },
  { key: 'recognitions', label: 'Recognitions → gateway', icon: 'fa-award', push: true },
  { key: 'review-results', label: 'Review results ← gateway', icon: 'fa-clipboard-list' },
]

const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—')
const errorText = (err, fallback) => err?.response?.data?.message || fallback

function StepCard({ step, result }) {
  return (
    <div className="rounded-lg border border-slate-200 bg-slate-50/60 p-4">
      <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-500">
        <i className={`fa-solid ${step.icon} text-slate-400`} aria-hidden="true" />
        {step.label}
      </p>
      {!result ? (
        <p className="mt-2 text-sm text-slate-400">Not synced yet</p>
      ) : result.failed ? (
        <p className="mt-2 text-sm font-medium text-red-600">{result.failed}</p>
      ) : (
        <>
          {step.push ? (
            <p className="mt-2 text-sm text-slate-700">
              <span className="font-bold tabular-nums text-slate-900">{result.created}</span> sent
              {result.skipped ? ` · ${result.skipped} waiting` : ''}
            </p>
          ) : (
            <p className="mt-2 text-sm text-slate-700">
              <span className="font-bold tabular-nums text-slate-900">{result.received ?? 0}</span> received ·{' '}
              {result.created} new · {result.updated} updated
              {result.archived ? ` · ${result.archived} archived` : ''}
              {result.skipped ? ` · ${result.skipped} skipped` : ''}
            </p>
          )}
          {result.errors?.length > 0 && (
            <ul className="mt-2 space-y-0.5 text-xs text-amber-700">
              {result.errors.map((line) => <li key={line}>{line}</li>)}
            </ul>
          )}
        </>
      )}
    </div>
  )
}

// Admin page for the cluster integration: the central gateway (HR1 HRMS and
// HR2 WFM pulled into PDMS) and the inbox of batches other subsystems sent.
export default function Integrations() {
  const queryClient = useQueryClient()
  const [notice, setNotice] = useState(null)

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['integrations', 'gateway'],
    queryFn: async () => (await api.get('/integrations/gateway')).data,
  })

  const sync = useMutation({
    mutationFn: async () => (await api.post('/integrations/gateway/sync')).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['integrations'] })
      queryClient.invalidateQueries({ queryKey: ['employees'] })
      setNotice({ type: 'success', message: 'Sync finished. The results are below.' })
    },
    onError: (err) => setNotice({ type: 'error', message: errorText(err, 'The sync could not run.') }),
  })

  const results = data?.last_sync?.results || {}

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">HRMS cluster</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Integrations</h1>
            <p className="mt-1 text-sm text-slate-500">HR1 employees and organization and HR2 workforce records come in from the central gateway; PDMS competencies, KPIs, goals, reviews and recognitions go out to its PDMS module; and performance results other subsystems post there (such as ESFA) come back in as reviews.</p>
          </div>
          <button
            type="button"
            onClick={() => { setNotice(null); sync.mutate() }}
            disabled={sync.isPending || !data?.configured}
            className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
          >
            <i className={`fa-solid fa-rotate ${sync.isPending ? 'fa-spin' : ''}`} aria-hidden="true" />
            {sync.isPending ? 'Syncing...' : 'Sync now'}
          </button>
        </header>

        {notice && (
          <div
            role="status"
            className={`rounded-lg border px-4 py-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}
          >
            {notice.message}
          </div>
        )}

        {isError ? (
          <div className="rounded-xl border border-red-200 bg-white p-8 text-center text-sm text-red-600">{errorText(error, 'Could not load the integration status.')}</div>
        ) : isLoading ? (
          <div className="h-48 animate-pulse rounded-xl border border-slate-200 bg-white" aria-label="Loading" />
        ) : (
          <>
            <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="gateway-heading">
              <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <h2 id="gateway-heading" className="text-base font-semibold text-slate-900">Central gateway</h2>
                  <p className="mt-0.5 break-all text-xs text-slate-500">{data.url}</p>
                  <p className="mt-1 break-all text-xs text-slate-600">Signs in as: <span className="font-semibold text-slate-900">{data.account || 'not set'}</span></p>
                </div>
                <div className="flex flex-wrap gap-2 text-xs font-semibold">
                  <span className={`rounded-full px-2.5 py-1 ${data.configured ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'}`}>
                    {data.configured ? 'Service account set' : 'Service account missing'}
                  </span>
                  <span className={`rounded-full px-2.5 py-1 ${data.nightly ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                    {data.nightly ? 'Nightly sync on' : 'Nightly sync off'}
                  </span>
                </div>
              </div>

              {!data.configured && (
                <p className="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                  Set <code>PDMS_GATEWAY_EMAIL</code> and <code>PDMS_GATEWAY_PASSWORD</code> (the gateway account the HRMS team created for PDMS) in the server settings, then sync.
                </p>
              )}

              <p className="mt-4 text-sm text-slate-600">
                Last sync: <span className="font-semibold text-slate-900">{when(data.last_sync?.at)}</span>
                {data.last_sync?.status === 'failure' && <span className="ml-2 text-xs font-semibold text-red-600">(some steps failed)</span>}
                <span className="ml-3 text-xs text-slate-500">
                  Linked: {data.linked.departments} departments · {data.linked.positions} positions · {data.linked.employees} employees
                </span>
              </p>

              <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {STEPS.map((step) => <StepCard key={step.key} step={step} result={(sync.data?.results || results)[step.key]} />)}
              </div>
            </section>

            <section className="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="inbox-heading">
              <div className="border-b border-slate-100 p-5">
                <h2 id="inbox-heading" className="text-base font-semibold text-slate-900">Received from other subsystems</h2>
                <p className="mt-0.5 text-xs text-slate-500">Batches sent to <code>POST /api/integrations/receive</code> with the shared key.</p>
              </div>
              {data.inbox.length === 0 ? (
                <p className="p-8 text-center text-sm text-slate-400">Nothing received yet.</p>
              ) : (
                <div className="overflow-x-auto">
                  <table className="min-w-full text-sm">
                    <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                      <tr>
                        <th className="px-5 py-3">Received</th>
                        <th className="px-5 py-3">From</th>
                        <th className="px-5 py-3">Type</th>
                        <th className="px-5 py-3">Rows</th>
                        <th className="px-5 py-3">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {data.inbox.map((message) => (
                        <tr key={message.id}>
                          <td className="whitespace-nowrap px-5 py-3 text-slate-600">{when(message.created_at)}</td>
                          <td className="px-5 py-3 font-medium text-slate-900">{message.source}</td>
                          <td className="px-5 py-3 text-slate-700">{message.type}</td>
                          <td className="px-5 py-3 tabular-nums text-slate-700">{message.accepted} / {message.record_count}</td>
                          <td className="px-5 py-3">
                            <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${message.status === 'processed' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                              {message.status === 'processed' ? 'Applied' : 'Stored for later'}
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
          </>
        )}
      </div>
    </MainLayout>
  )
}
