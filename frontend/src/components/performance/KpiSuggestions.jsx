import { useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api } from '../../lib/api'

// Proposes automatic KPIs a department does not track yet. The current average and the target are worked
// out on the server; the AI only writes the name and the reason. Nothing is created until a proposal is
// accepted into the KPI form and saved there.
export default function KpiSuggestions({ departments, onAccept }) {
  const [departmentId, setDepartmentId] = useState('')
  const suggest = useMutation({
    mutationFn: async (id) => (await api.post('/kpis/suggestions', { department_id: id ? Number(id) : null })).data,
  })
  const result = suggest.data
  const proposals = result?.proposals || []

  return (
    <div className="space-y-5">
      <p className="text-sm text-slate-500">Pick who the KPIs are for. Each proposal is calculated automatically from module records, with a target one step above today&apos;s average.</p>

      <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div className="flex-1">
          <label htmlFor="kpi-suggest-department" className="text-xs font-semibold text-slate-700">Department</label>
          <select id="kpi-suggest-department" value={departmentId} onChange={(event) => { setDepartmentId(event.target.value); suggest.reset() }} className="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <option value="">Organization-wide</option>
            {departments.map((department) => <option key={department.id} value={department.id}>{department.name}</option>)}
          </select>
        </div>
        <button type="button" onClick={() => suggest.mutate(departmentId)} disabled={suggest.isPending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-60">
          <i className={`fa-solid ${suggest.isPending ? 'fa-circle-notch animate-spin' : 'fa-wand-magic-sparkles'}`} aria-hidden="true" />
          {suggest.isPending ? 'Working it out...' : result ? 'Suggest again' : 'Suggest KPIs'}
        </button>
      </div>

      <div aria-live="polite" className="space-y-3">
        {suggest.isError && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{suggest.error.response?.data?.message || 'Could not get suggestions. Try again.'}</p>}

        {result && !result.ai_written && proposals.length > 0 && (
          <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
            <i className="fa-solid fa-circle-info mr-1.5" aria-hidden="true" />
            The AI wording is not available right now{result.ai_message ? ` (${result.ai_message})` : ''}. The numbers below do not depend on it.
          </p>
        )}

        {result && proposals.length === 0 && (
          <p className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">Nothing to suggest: every automatic KPI is already tracked here, or there are no records to calculate from yet.</p>
        )}

        {proposals.map((proposal) => (
          <article key={proposal.source} className="rounded-xl border border-slate-200 p-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
              <div className="min-w-0">
                <span className="rounded-full bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700"><i className="fa-solid fa-bolt mr-1" aria-hidden="true" />Auto · {proposal.module}: {proposal.label}</span>
                <h3 className="mt-2 font-semibold text-slate-900">{proposal.name}</h3>
                <p className="mt-1 text-sm leading-6 text-slate-600">{proposal.rationale}</p>
              </div>
              <button type="button" onClick={() => onAccept(proposal, departmentId)} className="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                <i className="fa-solid fa-plus mr-2" aria-hidden="true" />Use this
              </button>
            </div>
            <dl className="mt-3 grid grid-cols-3 gap-3 rounded-lg bg-slate-50 p-3 text-sm">
              <div><dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Now</dt><dd className="mt-1 font-bold text-slate-900">{proposal.current_average} {proposal.unit}</dd><dd className="text-xs text-slate-500">{proposal.employees_measured} {proposal.employees_measured === 1 ? 'employee' : 'employees'}</dd></div>
              <div><dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Suggested target</dt><dd className="mt-1 font-bold text-slate-900">{proposal.target_value} {proposal.unit}</dd></div>
              <div><dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Measured</dt><dd className="mt-1 font-bold capitalize text-slate-900">{proposal.frequency}</dd></div>
            </dl>
          </article>
        ))}
      </div>
    </div>
  )
}
