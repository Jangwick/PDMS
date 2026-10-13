import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { apiError, attemptStatusLabel, attemptStatusTone, formatAttemptDate, formatScore } from '../../lib/exams'
import { downloadApiCsv } from '../../lib/csv'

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

// The "Results" tab of the exam builder: summary cards and the attempts table,
// which is also what the server's CSV export contains.
export default function ExamResults({ examId }) {
  const [csvError, setCsvError] = useState('')

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['exam-results', examId],
    queryFn: async () => (await api.get(`/exams/${examId}/results`)).data,
    staleTime: 0,
  })

  if (isError) {
    return (
      <div className="rounded-xl border border-red-200 bg-white p-10 text-center" role="alert">
        <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
        <h3 className="mt-3 font-semibold text-slate-900">Could not load the results</h3>
        <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
        <button type="button" onClick={refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
      </div>
    )
  }

  const rows = data?.rows || []
  const summary = data?.summary || {}

  const cards = [
    { label: 'Taken', value: summary.taken ?? 0, icon: 'fa-pen-to-square', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Passed', value: summary.passed ?? 0, icon: 'fa-circle-check', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Pass rate', value: `${Math.round(summary.pass_rate ?? 0)}%`, icon: 'fa-chart-simple', tone: 'bg-blue-50 text-blue-700' },
    { label: 'Average', value: `${Math.round(summary.average_percent ?? 0)}%`, icon: 'fa-chart-line', tone: 'bg-violet-50 text-violet-700' },
  ]

  const employeeName = (row) => row.employee?.name ?? row.employee ?? `Employee #${row.employee_id ?? '—'}`

  return (
    <div className="space-y-4">
      <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Exam results summary">
        {cards.map((card) => <SummaryCard key={card.label} {...card} loading={isLoading} />)}
      </section>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-xs text-slate-500">
          {summary.submitted !== undefined && `${summary.submitted} submitted · `}
          {summary.graded !== undefined && `${summary.graded} graded`}
        </p>
        <button
          type="button"
          onClick={() => { setCsvError(''); downloadApiCsv(`/exams/${examId}/results?format=csv`, `exam-${examId}-results.csv`).catch((err) => setCsvError(apiError(err, 'Could not download the results.'))) }}
          disabled={rows.length === 0}
          className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
        >
          <i className="fa-solid fa-file-csv" aria-hidden="true" />Download CSV
        </button>
      </div>
      <p className="text-xs text-slate-500">Certification shows current eligibility across all published training exams and attendance, not just this attempt.</p>
      {csvError && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{csvError}</p>}

      {isLoading ? (
        <div className="space-y-2">{Array.from({ length: 4 }, (_, index) => <div key={index} className="h-12 animate-pulse rounded-lg bg-slate-100" />)}</div>
      ) : rows.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center">
          <i className="fa-solid fa-file-circle-question text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No attempts yet</p>
          <p className="mt-1 text-xs text-slate-500">Results appear here once employees take the exam.</p>
        </div>
      ) : (
        <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
          <table className="w-full min-w-[640px] text-left text-sm">
            <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
              <tr>
                <th className="py-3 pl-4 pr-4">Employee</th>
                <th className="py-3 pr-4">Attempt</th>
                <th className="py-3 pr-4">Score</th>
                <th className="py-3 pr-4">Percent</th>
                <th className="py-3 pr-4">Status</th>
                <th className="py-3 pr-4">Submitted</th>
                <th scope="col" className="py-3 pr-4">Certification</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {rows.map((row) => (
                <tr key={row.id} className="hover:bg-slate-50">
                  <td className="py-3 pl-4 pr-4 font-medium text-slate-800">{employeeName(row)}</td>
                  <td className="py-3 pr-4 text-slate-600">#{row.attempt_no}</td>
                  <td className="py-3 pr-4 text-slate-600">{formatScore(row.score_points, row.max_points)}</td>
                  <td className="py-3 pr-4 font-semibold text-slate-800">{row.percent !== null && row.percent !== undefined ? `${row.percent}%` : (row.max_points > 0 ? `${Math.round(row.score_points / row.max_points * 100)}%` : '—')}</td>
                  <td className="py-3 pr-4">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${attemptStatusTone(row.status)}`}>{attemptStatusLabel(row.status)}</span>
                    {row.status === 'graded' && row.passed !== null && row.passed !== undefined && (
                      <span className={`ml-1.5 inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${row.passed ? 'bg-emerald-50 text-emerald-600' : 'bg-red-50 text-red-600'}`}>
                        {row.passed ? 'Passed' : 'Failed'}
                      </span>
                    )}
                  </td>
                  <td className="py-3 pr-4 text-slate-500">{formatAttemptDate(row.submitted_at)}</td>
                  <td className="py-3 pr-4">
                    <span className={`inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${row.certificate_eligible === true ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                      {row.certificate_eligible === true ? 'Eligible' : row.certificate_eligible === false ? 'Not eligible' : 'Not available'}
                    </span>
                    <p className="mt-1 min-w-48 text-xs text-slate-500">
                      {row.certificate_eligible === true ? 'Requirements met; certificate issuance remains with Admin.' : row.certificate_eligibility_reason || 'Eligibility has not been reported.'}
                    </p>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
