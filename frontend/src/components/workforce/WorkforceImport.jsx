import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import { api } from '../../lib/api'
import { apiError, asList, workforceSourceLabel, workforceSourceTone } from '../../lib/vacancies'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

const cell = (value) => (value === null || value === undefined || value === '' ? '—' : value)

// Admin CSV import of workforce records (Phase 5): the file is previewed with
// per-row validation errors first, then committed with the same payload.
export default function WorkforceImport({ isOpen, onClose, onNotice }) {
  const queryClient = useQueryClient()
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(null)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')

  // A few recent records, so the admin sees what is already in the book.
  const { data: recordsPage, isLoading: recordsLoading } = useQuery({
    queryKey: ['workforce', 'records', 'recent'],
    queryFn: async () => (await api.get('/workforce-records?per_page=5')).data,
    enabled: isOpen,
  })
  const recentRecords = asList(recordsPage)

  const reset = () => {
    setFile(null)
    setPreview(null)
    setResult(null)
    setError('')
  }

  const close = () => {
    reset()
    onClose()
  }

  const send = async (url, upload) => {
    const body = new FormData()
    body.append('file', upload)
    return (await api.post(url, body, { headers: { 'Content-Type': 'multipart/form-data' } })).data
  }

  const previewImport = useMutation({
    mutationFn: (upload) => send('/workforce-records/import/preview', upload),
    onSuccess: (data) => {
      setPreview(data)
      setResult(null)
      setError('')
    },
    onError: (err) => { setPreview(null); setError(apiError(err, 'Could not read the file.')) },
  })

  const commitImport = useMutation({
    mutationFn: (upload) => send('/workforce-records/import', upload),
    onSuccess: (data) => {
      setResult(data)
      setPreview(null)
      setError('')
      queryClient.invalidateQueries({ queryKey: ['workforce'] })
      onNotice?.(`Workforce data imported: ${data?.imported ?? 0} ${data?.imported === 1 ? 'record' : 'records'}.`)
    },
    onError: (err) => setError(apiError(err, 'The import failed.')),
  })

  const pickFile = (event) => {
    setFile(event.target.files?.[0] || null)
    setPreview(null)
    setResult(null)
    setError('')
  }

  const summary = preview?.summary || {}
  const rows = asList(preview?.rows)
  const skipped = asList(result?.skipped)
  const validCount = summary.valid ?? rows.filter((row) => asList(row.errors).length === 0).length
  const pending = previewImport.isPending || commitImport.isPending

  return (
    <Modal isOpen={isOpen} onClose={close} title="Import workforce data">
      <div className="space-y-5">
        <p className="text-sm text-slate-600">
          Upload the HR2 export as CSV — one row per employee and period (employee code, period start/end, presence, lateness, leave, overtime).
          The file is validated first; nothing is written until you confirm.
        </p>

        {error && (
          <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
            {error}
          </div>
        )}

        {result && (
          <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status">
            <p className="flex items-center gap-2 font-semibold">
              <i className="fa-solid fa-circle-check" aria-hidden="true" />
              Imported {result.imported ?? 0} {(result.imported ?? 0) === 1 ? 'record' : 'records'}
              {skipped.length > 0 && ` — ${skipped.length} skipped`}
            </p>
            {skipped.length > 0 && (
              <ul className="mt-2 max-h-32 space-y-1 overflow-y-auto text-xs">
                {skipped.map((row, index) => (
                  <li key={index} className="flex gap-2">
                    <span className="font-semibold">Line {row.line}:</span>
                    <span>{row.reason}</span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}

        <div>
          <label htmlFor="workforce-file" className="text-xs font-semibold text-slate-700">CSV file</label>
          <input id="workforce-file" type="file" accept=".csv,text/csv" onChange={pickFile} className={fieldClass} />
        </div>

        {preview && (
          <div className="space-y-3">
            <div className="grid grid-cols-3 gap-2 text-center">
              {[
                ['Rows', summary.total ?? rows.length],
                ['Valid', preview ? validCount : '—'],
                ['Errors', summary.errors ?? '—'],
              ].map(([label, value]) => (
                <div key={label} className="rounded-lg border border-slate-100 bg-slate-50 px-2 py-3">
                  <p className="text-lg font-bold tabular-nums text-slate-900">{value}</p>
                  <p className="mt-1 text-[11px] font-medium text-slate-500">{label}</p>
                </div>
              ))}
            </div>

            <div className="max-h-56 overflow-auto rounded-lg border border-slate-200">
              <table className="w-full min-w-[520px] text-left text-xs">
                <thead className="sticky top-0 border-b border-slate-200 bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                  <tr>
                    <th className="px-3 py-2">Line</th>
                    <th className="px-3 py-2">Employee</th>
                    <th className="px-3 py-2">Period</th>
                    <th className="px-3 py-2">Present / sched.</th>
                    <th className="px-3 py-2">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rows.map((row, index) => {
                    const data = row.data || {}
                    const rowErrors = asList(row.errors)
                    return (
                      <tr key={row.line ?? index} className={rowErrors.length ? 'bg-red-50/60' : ''}>
                        <td className="px-3 py-2 text-slate-500">{cell(row.line)}</td>
                        <td className="px-3 py-2 font-medium text-slate-800">{cell(data.employee_code ?? data.employee_id)}</td>
                        <td className="px-3 py-2 text-slate-600">{cell(data.period_start)}{data.period_end ? ` – ${data.period_end}` : ''}</td>
                        <td className="px-3 py-2 text-slate-600">{cell(data.days_present)}{data.scheduled_days !== undefined ? ` / ${data.scheduled_days}` : ''}</td>
                        <td className="px-3 py-2">
                          {rowErrors.length === 0 ? (
                            <span className="inline-flex items-center gap-1 font-semibold text-emerald-600"><i className="fa-solid fa-check" aria-hidden="true" />OK</span>
                          ) : (
                            <span className="text-red-600">{rowErrors.join('; ')}</span>
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {!preview && !result && (
          <div className="rounded-lg border border-slate-200">
            <p className="border-b border-slate-100 px-3 py-2 text-xs font-semibold uppercase tracking-wider text-slate-500">Recent records</p>
            {recordsLoading ? (
              <div className="space-y-2 p-3">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-6 animate-pulse rounded bg-slate-100" />)}</div>
            ) : recentRecords.length === 0 ? (
              <p className="p-4 text-center text-xs text-slate-400">No workforce records yet.</p>
            ) : (
              <ul className="divide-y divide-slate-100 text-xs">
                {recentRecords.map((record) => (
                  <li key={record.id} className="flex items-center justify-between gap-3 px-3 py-2">
                    <span className="min-w-0">
                      <span className="block truncate font-medium text-slate-800">
                        {record.employee?.name || record.employee?.user?.name || record.employee_code || `Employee #${record.employee_id ?? '?'}`}
                      </span>
                      <span className="text-slate-400">{cell(record.period_start)}{record.period_end ? ` – ${record.period_end}` : ''}</span>
                    </span>
                    <span className="flex shrink-0 items-center gap-2">
                      {record.attendance_rate !== null && record.attendance_rate !== undefined && (
                        <span className="font-semibold tabular-nums text-slate-700">{Number(record.attendance_rate)}%</span>
                      )}
                      <span className={`inline-flex rounded-full px-2 py-0.5 font-semibold ${workforceSourceTone(record.source)}`}>
                        {workforceSourceLabel(record.source)}
                      </span>
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}

        <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
          <button
            type="button"
            onClick={close}
            className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
          >
            {result ? 'Done' : 'Cancel'}
          </button>
          {preview ? (
            <button
              type="button"
              onClick={() => file && commitImport.mutate(file)}
              disabled={pending || !file}
              title={(summary.errors ?? 0) > 0 ? 'Flagged rows are skipped' : undefined}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${commitImport.isPending ? 'fa-circle-notch animate-spin' : 'fa-file-import'}`} aria-hidden="true" />
              {commitImport.isPending ? 'Importing...' : `Import ${validCount} valid ${validCount === 1 ? 'row' : 'rows'}`}
            </button>
          ) : (
            <button
              type="button"
              onClick={() => file && previewImport.mutate(file)}
              disabled={pending || !file}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${previewImport.isPending ? 'fa-circle-notch animate-spin' : 'fa-magnifying-glass'}`} aria-hidden="true" />
              {previewImport.isPending ? 'Checking...' : 'Preview import'}
            </button>
          )}
        </div>
      </div>
    </Modal>
  )
}
