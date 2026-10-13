import AwardList from '../recognition/AwardList'
import { proficiencyLabel, proficiencyTone } from '../../lib/competencies'

const statusColors = {
  active: 'bg-emerald-50 text-emerald-700',
  inactive: 'bg-slate-100 text-slate-700',
  terminated: 'bg-red-50 text-red-700',
}

function Detail({ label, value, icon }) {
  return (
    <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
      <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-500">
        <i className={`fa-solid ${icon}`} aria-hidden="true" />
        {label}
      </div>
      <p className="mt-2 text-sm font-medium text-slate-900">{value || '—'}</p>
    </div>
  )
}

export default function EmployeeDetails({ employee, isLoading }) {
  if (isLoading || !employee) {
    return <div className="space-y-3" aria-label="Loading employee details">{Array.from({ length: 5 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-lg bg-slate-100" />)}</div>
  }

  const initials = employee.user?.name?.split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase() || 'NA'
  const role = employee.user?.roles?.[0]
  const roleName = typeof role === 'string' ? role : role?.name || 'Employee'
  const competencies = employee.competencies || []
  const skills = employee.skills || []

  return (
    <div className="space-y-5">
      <div className="flex flex-col gap-4 rounded-xl bg-brand-dark p-5 text-white sm:flex-row sm:items-center">
        <div className="flex h-14 w-14 items-center justify-center rounded-xl bg-white/10 text-lg font-bold">{initials}</div>
        <div className="min-w-0 flex-1">
          <h3 className="truncate text-lg font-bold">{employee.user?.name}</h3>
          <p className="mt-0.5 truncate text-sm text-slate-300">{employee.user?.email}</p>
          <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
            <span className="rounded-full bg-white/10 px-2.5 py-1">{employee.employee_code}</span>
            <span className={`rounded-full px-2.5 py-1 font-semibold capitalize ${statusColors[employee.status]}`}>{employee.status}</span>
            {employee.archived_at && <span className="rounded-full bg-white/10 px-2.5 py-1 font-semibold text-slate-200"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <Detail label="Department" value={employee.department?.name} icon="fa-building" />
        <Detail label="Job position" value={employee.job_position?.title} icon="fa-briefcase" />
        <Detail label="System role" value={roleName} icon="fa-user-shield" />
        <Detail label="Hire date" value={employee.hire_date ? new Date(String(employee.hire_date).slice(0, 10) + 'T00:00:00').toLocaleDateString() : null} icon="fa-calendar-day" />
      </div>

      <section aria-labelledby="awards-heading">
        <div className="flex items-center justify-between">
          <h3 id="awards-heading" className="text-sm font-semibold text-slate-900">Badges and recognition</h3>
          <span className="text-xs font-medium text-slate-400">{employee.awards?.length || 0} received</span>
        </div>
        <div className="mt-3"><AwardList awards={employee.awards} empty="No badges or recognition yet." /></div>
      </section>

      <section aria-labelledby="competencies-heading">
        <div className="flex items-center justify-between">
          <h3 id="competencies-heading" className="text-sm font-semibold text-slate-900">Competencies</h3>
          <span className="text-xs font-medium text-slate-400">{competencies.length} recorded</span>
        </div>
        {competencies.length === 0 ? (
          <div className="mt-3 rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">No competency assessments recorded.</div>
        ) : (
          <div className="mt-3 space-y-2">
            {competencies.map((entry) => (
              <div key={entry.id} className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2.5">
                <div><p className="text-sm font-medium text-slate-900">{entry.competency?.name}</p><p className="text-xs text-slate-500">{entry.competency?.category?.name}</p></div>
                <span className="rounded-md bg-blue-50 px-2.5 py-1 text-xs font-bold text-blue-700">Level {entry.proficiency_level}</span>
              </div>
            ))}
          </div>
        )}
      </section>

      {skills.length > 0 && (
        <section aria-labelledby="skills-heading">
          <div className="flex items-center justify-between">
            <h3 id="skills-heading" className="text-sm font-semibold text-slate-900">Skills</h3>
            <span className="text-xs font-medium text-slate-400">{skills.length} rated</span>
          </div>
          <div className="mt-3 space-y-2">
            {skills.map((entry) => (
              <div key={entry.id} className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2.5">
                <p className="text-sm font-medium text-slate-900">{entry.skill?.name}</p>
                <span className={`shrink-0 rounded-md px-2.5 py-1 text-xs font-bold ${proficiencyTone(entry.level)}`}>
                  {entry.level} – {proficiencyLabel(entry.level)}
                </span>
              </div>
            ))}
          </div>
        </section>
      )}
    </div>
  )
}
