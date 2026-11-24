import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import { api } from '../../lib/api'
import { apiError, asList } from '../../lib/vacancies'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

const peso = (value) => (value === null || value === undefined || value === '' ? null : `₱${Number(value).toLocaleString()}`)

// HR1's open job postings, live from the central gateway's public job list, and the
// Admin action that puts a PDMS employee forward as an applicant (integration flow 3).
export default function Hr1Openings({ onNotice }) {
  const queryClient = useQueryClient()
  const [target, setTarget] = useState(null)
  const [employeeId, setEmployeeId] = useState('')
  const [phone, setPhone] = useState('')
  const [formError, setFormError] = useState('')

  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['hr1', 'jobs'],
    queryFn: async () => (await api.get('/integrations/hr1/jobs')).data,
  })
  const jobs = asList(data)

  const { data: employeesData } = useQuery({
    queryKey: ['hr1', 'employees'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
    enabled: !!target,
  })
  const referredIds = new Set(asList(target?.referrals).map((r) => r.employee_id))
  const employees = asList(employeesData).filter((employee) => !referredIds.has(employee.id))

  const refer = useMutation({
    mutationFn: () => api.post(`/integrations/hr1/jobs/${target.id}/refer`, { employee_id: Number(employeeId), phone, job_title: target.title }),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['hr1', 'jobs'] })
      onNotice?.(response?.data?.message || 'Sent to HR1.')
      close()
    },
    onError: (err) => setFormError(apiError(err, 'HR1 did not accept the application.')),
  })

  const open = (job) => {
    setTarget(job)
    setEmployeeId('')
    setPhone('')
    setFormError('')
  }

  function close() {
    setTarget(null)
    setFormError('')
  }

  const submit = (event) => {
    event.preventDefault()
    setFormError('')
    refer.mutate()
  }

  return (
    <section className="mt-8" aria-labelledby="hr1-openings-heading">
      <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <h2 id="hr1-openings-heading" className="text-base font-semibold text-slate-900">HR1 job openings</h2>
        <p className="mt-0.5 text-xs text-slate-500">Open jobs on HR1's careers page (central gateway). Put a PDMS employee forward as an internal applicant.</p>
      </div>

      {isError ? (
        <div className="rounded-xl border border-red-200 bg-white p-6 text-center text-sm text-red-600">
          {apiError(error, 'Could not load HR1 job openings.')}
          <button type="button" onClick={() => refetch()} className="ml-3 font-semibold text-brand-blue">Try again</button>
        </div>
      ) : isLoading ? (
        <div className="h-24 animate-pulse rounded-xl border border-slate-200 bg-white" aria-label="Loading HR1 job openings" />
      ) : jobs.length === 0 ? (
        <p className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">HR1 has no open jobs right now.</p>
      ) : (
        <ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {jobs.map((job) => {
            const pay = [peso(job.salary_min), peso(job.salary_max)].filter(Boolean).join(' – ')
            const referrals = asList(job.referrals)
            return (
              <li key={job.id} className="flex flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 className="font-semibold text-slate-900">{job.title}</h3>
                <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                  {job.department_name && <span><i className="fa-solid fa-building mr-1" aria-hidden="true" />{job.department_name}</span>}
                  {job.location && <span><i className="fa-solid fa-location-dot mr-1" aria-hidden="true" />{job.location}</span>}
                  {job.job_type && <span><i className="fa-solid fa-briefcase mr-1" aria-hidden="true" />{job.job_type}</span>}
                  {pay && <span><i className="fa-solid fa-peso-sign mr-1" aria-hidden="true" />{pay}</span>}
                </div>
                {job.requirements && <p className="mt-3 line-clamp-3 text-sm text-slate-600">{job.requirements}</p>}
                {referrals.length > 0 && (
                  <p className="mt-3 text-xs text-emerald-700">
                    <i className="fa-solid fa-circle-check mr-1" aria-hidden="true" />
                    Put forward: {referrals.map((r) => r.name).join(', ')}
                  </p>
                )}
                <div className="mt-4 flex justify-end">
                  <button
                    type="button"
                    onClick={() => open(job)}
                    className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                  >
                    <i className="fa-solid fa-user-plus" aria-hidden="true" />
                    Put forward an employee
                  </button>
                </div>
              </li>
            )
          })}
        </ul>
      )}

      <Modal isOpen={!!target} onClose={close} title={`Put forward for ${target?.title || 'this job'}`}>
        <form onSubmit={submit} className="space-y-4">
          <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
            This sends the employee's name, work email and the phone below to HR1's live recruitment as an applicant.
          </p>
          <label className="block text-sm font-medium text-slate-700">
            Employee
            <select required value={employeeId} onChange={(event) => setEmployeeId(event.target.value)} className={fieldClass}>
              <option value="">Choose an employee</option>
              {employees.map((employee) => (
                <option key={employee.id} value={employee.id}>{employee.user?.name} ({employee.employee_code})</option>
              ))}
            </select>
          </label>
          <label className="block text-sm font-medium text-slate-700">
            Phone
            <input required type="tel" value={phone} onChange={(event) => setPhone(event.target.value)} placeholder="0922-333-4444" className={fieldClass} />
          </label>
          {formError && <p role="alert" className="text-sm font-medium text-red-600">{formError}</p>}
          <div className="flex justify-end gap-2">
            <button type="button" onClick={close} className="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
            <button
              type="submit"
              disabled={refer.isPending || !employeeId || !phone}
              className="rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
            >
              {refer.isPending ? 'Sending...' : 'Send to HR1'}
            </button>
          </div>
        </form>
      </Modal>
    </section>
  )
}
