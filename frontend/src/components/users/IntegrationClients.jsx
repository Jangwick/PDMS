import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import { api } from '../../lib/api'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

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

function Field({ label, htmlFor, help, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {help && <p className="mt-1 text-xs text-slate-500">{help}</p>}
    </div>
  )
}

function formatDate(value) {
  if (!value) return '—'
  return new Date(value).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
}

// External systems (HR2 first) that may push workforce records. The bearer
// token is shown once at creation; only its hash is stored server-side.
export default function IntegrationClients({ onNotice }) {
  const queryClient = useQueryClient()
  const [modalOpen, setModalOpen] = useState(false)
  const [form, setForm] = useState({ name: '', system_code: '' })
  const [formError, setFormError] = useState('')
  // The plain token comes back exactly once on create.
  const [tokenResult, setTokenResult] = useState(null)
  const [copied, setCopied] = useState(false)

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['integration-clients'],
    queryFn: async () => (await api.get('/integration-clients')).data,
  })

  const clients = asList(data)

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['integration-clients'] })

  const createClient = useMutation({
    mutationFn: (payload) => api.post('/integration-clients', payload),
    onSuccess: (response) => {
      refresh()
      const body = response?.data || {}
      const client = body.client || body.data || body
      setModalOpen(false)
      setForm({ name: '', system_code: '' })
      setFormError('')
      if (client?.token || body.token) {
        setTokenResult({ name: client.name || form.name, token: client.token || body.token })
        setCopied(false)
      }
      onNotice?.('Integration client created.')
    },
    onError: (err) => setFormError(apiError(err, 'Could not create the client.')),
  })

  const toggleClient = useMutation({
    mutationFn: (client) => api.put(`/integration-clients/${client.id}`, { is_active: !client.is_active }),
    onSuccess: (_response, client) => {
      refresh()
      onNotice?.(`Client ${client.is_active ? 'deactivated' : 'activated'}.`)
    },
    onError: (err) => onNotice?.(apiError(err, 'Could not update the client.'), 'error'),
  })

  const submit = (event) => {
    event.preventDefault()
    setFormError('')
    createClient.mutate({ name: form.name.trim(), system_code: form.system_code.trim() })
  }

  const copyToken = async () => {
    try {
      await navigator.clipboard.writeText(tokenResult?.token || '')
      setCopied(true)
      setTimeout(() => setCopied(false), 2000)
    } catch {
      // Clipboard unavailable (insecure context): the field is read-only and selectable.
    }
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="integration-clients-heading">
      <div className="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-end sm:justify-between sm:p-5">
        <div>
          <h2 id="integration-clients-heading" className="text-base font-semibold text-slate-900">Integration clients</h2>
          <p className="mt-0.5 text-xs text-slate-500">Systems allowed to push workforce records (HR2) with a bearer token.</p>
        </div>
        <button
          type="button"
          onClick={() => { setForm({ name: '', system_code: '' }); setFormError(''); setModalOpen(true) }}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300"
        >
          <i className="fa-solid fa-plus" aria-hidden="true" />
          New client
        </button>
      </div>

      {isError ? (
        <div className="p-10 text-center" role="alert">
          <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-900">Could not load integration clients</h3>
          <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
          <button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
        </div>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[720px] text-left text-sm">
            <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
              <tr>
                <th className="py-3 pl-4 pr-4">Client</th>
                <th className="py-3 pr-4">Abilities</th>
                <th className="py-3 pr-4">Status</th>
                <th className="py-3 pr-4">Last used</th>
                <th className="py-3 pr-4">Created</th>
                <th className="py-3 pr-4 text-right">Toggle</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                Array.from({ length: 2 }, (_, index) => (
                  <tr key={index}><td colSpan={6} className="px-4 py-3"><div className="h-10 animate-pulse rounded-lg bg-slate-100" /></td></tr>
                ))
              ) : clients.length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center">
                    <i className="fa-solid fa-plug text-2xl text-slate-300" aria-hidden="true" />
                    <h3 className="mt-3 font-semibold text-slate-700">No integration clients</h3>
                    <p className="mt-1 text-sm text-slate-500">Create one to let an external system send workforce records.</p>
                  </td>
                </tr>
              ) : (
                clients.map((client) => (
                  <tr key={client.id} className="transition-colors hover:bg-slate-50">
                    <td className="py-3.5 pl-4 pr-4">
                      <span className="block font-semibold text-slate-900">{client.name}</span>
                      <span className="block font-mono text-xs text-slate-500">{client.system_code}</span>
                    </td>
                    <td className="py-3.5 pr-4">
                      <div className="flex flex-wrap gap-1.5">
                        {asList(client.abilities).length === 0 ? (
                          <span className="text-slate-400">—</span>
                        ) : (
                          asList(client.abilities).map((ability) => (
                            <span key={ability} className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-brand-blue">
                              {ability === '*' ? 'all' : ability}
                            </span>
                          ))
                        )}
                      </div>
                    </td>
                    <td className="py-3.5 pr-4">
                      <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${client.is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-slate-100 text-slate-600 ring-slate-500/20'}`}>
                        {client.is_active ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="py-3.5 pr-4 text-slate-600">{formatDate(client.last_used_at)}</td>
                    <td className="py-3.5 pr-4 text-slate-600">{formatDate(client.created_at)}</td>
                    <td className="py-3.5 pr-4">
                      <div className="flex justify-end">
                        <button
                          type="button"
                          onClick={() => toggleClient.mutate(client)}
                          disabled={toggleClient.isPending}
                          aria-label={`${client.is_active ? 'Deactivate' : 'Activate'} ${client.name}`}
                          title={client.is_active ? 'Deactivate' : 'Activate'}
                          className={`relative h-6 w-11 rounded-full transition disabled:opacity-50 ${client.is_active ? 'bg-brand-blue' : 'bg-slate-300'}`}
                        >
                          <span className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all ${client.is_active ? 'left-[22px]' : 'left-0.5'}`} />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      <Modal isOpen={modalOpen} onClose={() => setModalOpen(false)} title="New integration client">
        <form onSubmit={submit} className="space-y-5">
          {formError && (
            <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
              <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
              {formError}
            </div>
          )}

          <Field label="Name" htmlFor="client-name">
            <input id="client-name" required maxLength={255} value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} placeholder="e.g. HR2 payroll system" className={fieldClass} />
          </Field>

          <Field label="System code" htmlFor="client-code" help="Unique identifier for the calling system (e.g. hr2).">
            <input id="client-code" required maxLength={100} value={form.system_code} onChange={(event) => setForm({ ...form, system_code: event.target.value })} placeholder="hr2" className={fieldClass} />
          </Field>

          <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button type="button" onClick={() => setModalOpen(false)} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
              Cancel
            </button>
            <button
              type="submit"
              disabled={createClient.isPending || !form.name.trim() || !form.system_code.trim()}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${createClient.isPending ? 'fa-circle-notch animate-spin' : 'fa-key'}`} aria-hidden="true" />
              {createClient.isPending ? 'Creating...' : 'Create client'}
            </button>
          </div>
        </form>
      </Modal>

      <Modal isOpen={tokenResult !== null} onClose={() => setTokenResult(null)} title="Client token">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-amber-50">
            <i className="fa-solid fa-triangle-exclamation text-lg text-amber-500" aria-hidden="true" />
          </div>
          <p className="pt-2 text-sm text-slate-600">
            This is the bearer token for <strong>{tokenResult?.name}</strong>. It is shown once — store it now; only its hash is kept.
          </p>
        </div>
        <div className="mt-4 flex gap-2">
          <input
            readOnly
            value={tokenResult?.token || ''}
            onFocus={(event) => event.target.select()}
            aria-label="Client bearer token"
            className="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-900 outline-none"
          />
          <button
            type="button"
            onClick={copyToken}
            className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
          >
            <i className={`fa-solid ${copied ? 'fa-check' : 'fa-copy'}`} aria-hidden="true" />
            {copied ? 'Copied' : 'Copy'}
          </button>
        </div>
        <div className="flex justify-end pt-4">
          <button
            type="button"
            onClick={() => setTokenResult(null)}
            className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
          >
            Done
          </button>
        </div>
      </Modal>
    </section>
  )
}
