const statusColors = {
  active: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
  inactive: 'bg-slate-100 text-slate-700 ring-slate-500/20',
  terminated: 'bg-red-50 text-red-700 ring-red-600/20',
}

function roleName(employee) {
  const role = employee.user?.roles?.[0]
  return typeof role === 'string' ? role : role?.name || 'Employee'
}

export default function EmployeeRow({ emp, canManage, onView, onEdit, onArchive, onRestore }) {
  const initials = emp.user?.name?.split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase() || 'NA'

  return (
    <tr className="transition-colors hover:bg-slate-50">
      <td className="py-3.5 pl-4 pr-4">
        <button type="button" onClick={() => onView(emp)} className="flex items-center gap-3 text-left focus:outline-none focus:ring-2 focus:ring-blue-300">
          <span className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-lg bg-brand-dark text-xs font-bold text-white">{initials}</span>
          <span className="min-w-0">
            <span className="block truncate font-semibold text-slate-900">{emp.user?.name || 'Unnamed employee'}</span>
            <span className="block truncate text-xs text-slate-500">{emp.user?.email}</span>
          </span>
        </button>
      </td>
      <td className="py-3.5 pr-4">
        <span className="font-mono text-xs font-semibold text-slate-600">{emp.employee_code}</span>
      </td>
      <td className="py-3.5 pr-4 text-slate-600">{emp.department?.name || '—'}</td>
      <td className="py-3.5 pr-4">
        <span className="block text-slate-700">{emp.job_position?.title || '—'}</span>
        <span className="mt-0.5 block text-xs text-slate-400">{roleName(emp)}</span>
      </td>
      <td className="py-3.5 pr-4 text-slate-500">{emp.hire_date ? new Date(String(emp.hire_date).slice(0, 10) + 'T00:00:00').toLocaleDateString() : '—'}</td>
      <td className="py-3.5 pr-4">
        <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold capitalize ring-1 ring-inset ${statusColors[emp.status] || statusColors.inactive}`}>{emp.status}</span>
        {emp.archived_at && <span className="ml-1.5 inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-500/20"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
      </td>
      <td className="py-3.5 pr-4">
        <div className="flex items-center justify-end gap-1">
          <button type="button" onClick={() => onView(emp)} title="View employee" aria-label={`View ${emp.user?.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300"><i className="fa-regular fa-eye" aria-hidden="true" /></button>
          {canManage && !emp.archived_at && (
            <>
              <button type="button" onClick={() => onEdit(emp)} title="Edit employee" aria-label={`Edit ${emp.user?.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300"><i className="fa-solid fa-pen" aria-hidden="true" /></button>
              <button type="button" onClick={() => onArchive(emp)} title="Archive employee" aria-label={`Archive ${emp.user?.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300"><i className="fa-solid fa-box-archive" aria-hidden="true" /></button>
            </>
          )}
          {canManage && emp.archived_at && (
            <button type="button" onClick={() => onRestore(emp)} title="Restore employee" aria-label={`Restore ${emp.user?.name}`} className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300"><i className="fa-solid fa-rotate-left" aria-hidden="true" /></button>
          )}
        </div>
      </td>
    </tr>
  )
}
