import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { apiError, asList, fitLabel, verdictIcon, verdictLabel, verdictTone } from '../../lib/vacancies'

// Every active employee scored against the position's qualifications
// (GET /job-positions/{id}/qualified-employees), sorted fit-desc by the server.
export default function QualifiedEmployees({ position, canManage, onNotice }) {
  const queryClient = useQueryClient()
  const [openItems, setOpenItems] = useState(new Set())
  const [addedIds, setAddedIds] = useState(new Set())

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['qualified', position.id],
    queryFn: async () => (await api.get(`/job-positions/${position.id}/qualified-employees`)).data,
  })

  const items = asList(data?.items ?? data)
  const total = data?.summary?.total ?? items.length

  const addCandidate = useMutation({
    mutationFn: (employeeId) => api.post(`/job-positions/${position.id}/successor-candidates`, { employee_id: employeeId }),
    onSuccess: (response, employeeId) => {
      setAddedIds((current) => new Set(current).add(employeeId))
      // The succession position may have been created just now.
      queryClient.invalidateQueries({ queryKey: ['succession-positions'] })
      onNotice?.(response?.data?.message || 'Candidate added to the succession pool.')
    },
    onError: (err) => onNotice?.(apiError(err, 'Failed to add the candidate.'), 'error'),
  })

  const toggleItems = (id) => {
    setOpenItems((current) => {
      const next = new Set(current)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  const employeeName = (employee) => employee?.name || employee?.user?.name || `Employee #${employee?.id ?? '?'}`

  return (
    <div>
      <div className="flex items-center justify-between gap-3">
        <h4 className="text-xs font-semibold uppercase tracking-wider text-slate-500">
          <i className="fa-solid fa-user-check mr-1.5" aria-hidden="true" />
          Qualified employees
        </h4>
        {total > 0 && <span className="text-xs text-slate-400">{total} scored</span>}
      </div>

      {isLoading ? (
        <div className="mt-3 space-y-2" aria-label="Loading qualified employees">
          {Array.from({ length: 3 }, (_, index) => <div key={index} className="h-9 animate-pulse rounded-lg bg-slate-100" />)}
        </div>
      ) : isError ? (
        <div className="mt-3 flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700" role="alert">
          <span className="inline-flex items-center gap-2">
            <i className="fa-solid fa-circle-exclamation" aria-hidden="true" />
            {apiError(error, 'Could not score employees for this position.')}
          </span>
          <button type="button" onClick={() => refetch()} className="font-semibold underline">Retry</button>
        </div>
      ) : items.length === 0 ? (
        <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500">No active employees to score.</p>
      ) : (
        <div className="mt-3 overflow-x-auto">
          <table className="w-full min-w-[560px] text-left text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                <th className="py-2 pr-4">Employee</th>
                <th className="py-2 pr-4">Fit</th>
                <th className="py-2 pr-4">Checks</th>
                {canManage && <th className="py-2 text-right">Pool</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {items.map((row) => {
                const employee = row.employee || {}
                const fit = row.fit || {}
                const fitItems = asList(fit.items)
                const isOpen = openItems.has(row.id ?? employee.id)
                const rowKey = row.id ?? employee.id
                const added = addedIds.has(employee.id)

                return (
                  <tr key={rowKey} className="align-top">
                    <td className="py-2.5 pr-4">
                      <span className="block font-medium text-slate-800">{employeeName(employee)}</span>
                      {employee.employee_code && <span className="block text-[11px] text-slate-400">{employee.employee_code}</span>}
                    </td>
                    <td className="py-2.5 pr-4">
                      {fit.fit_percent === null ? (
                        <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-600" title="This position's qualifications are all manual checks">
                          <i className="fa-solid fa-user-check" aria-hidden="true" />
                          Manual review needed
                        </span>
                      ) : (
                        <span className="text-xs font-semibold text-slate-700">{fitLabel(fit)}</span>
                      )}
                      {fitItems.length > 0 && (
                        <button
                          type="button"
                          onClick={() => toggleItems(rowKey)}
                          aria-expanded={isOpen}
                          className="mt-0.5 flex items-center gap-1 text-[11px] font-semibold text-brand-blue hover:text-blue-800"
                        >
                          <i className={`fa-solid ${isOpen ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
                          {isOpen ? 'Hide checks' : 'Show checks'}
                        </button>
                      )}
                      {isOpen && (
                        <ul className="mt-1.5 space-y-1">
                          {fitItems.map((item) => (
                            <li key={item.id} className="flex items-center gap-2 text-xs text-slate-600">
                              <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ${verdictTone(item.verdict)}`}>
                                <i className={`fa-solid ${verdictIcon(item.verdict)}`} aria-hidden="true" />
                                {verdictLabel(item.verdict)}
                              </span>
                              <span className="font-medium text-slate-700">{item.label}</span>
                              {item.detail && <span className="text-slate-400">({item.detail})</span>}
                            </li>
                          ))}
                        </ul>
                      )}
                    </td>
                    <td className="py-2.5 pr-4">
                      {(fit.manual_checks ?? 0) > 0 ? (
                        <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-600" title="Qualifications that need a manual review">
                          <i className="fa-solid fa-user-check" aria-hidden="true" />
                          {fit.manual_checks} manual
                        </span>
                      ) : (
                        <span className="text-slate-400">—</span>
                      )}
                    </td>
                    {canManage && (
                      <td className="py-2.5 text-right">
                        {added ? (
                          <span className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-600">
                            <i className="fa-solid fa-circle-check" aria-hidden="true" />Added
                          </span>
                        ) : (
                          <button
                            type="button"
                            onClick={() => addCandidate.mutate(employee.id)}
                            disabled={addCandidate.isPending}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                          >
                            <i className="fa-solid fa-user-plus" aria-hidden="true" />
                            Add as successor
                          </button>
                        )}
                      </td>
                    )}
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
