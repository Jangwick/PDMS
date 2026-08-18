const statusColors = {
  active: 'bg-emerald-50 text-emerald-600',
  inactive: 'bg-slate-100 text-slate-600',
  terminated: 'bg-red-50 text-brand-red',
}

export default function EmployeeRow({ emp, onEdit, onDelete }) {
  return (
    <tr className="hover:bg-slate-50">
      <td className="py-3 pr-4">
        <div className="flex items-center gap-3">
          <div className="w-8 h-8 rounded-full bg-brand-blue text-white flex items-center justify-center text-xs font-semibold">
            {emp.user?.name?.charAt(0)}
          </div>
          <div>
            <p className="font-medium text-slate-800">{emp.user?.name}</p>
            <p className="text-xs text-slate-500">{emp.user?.email}</p>
          </div>
        </div>
      </td>
      <td className="py-3 pr-4 text-slate-600">{emp.employee_code}</td>
      <td className="py-3 pr-4 text-slate-600">{emp.department?.name}</td>
      <td className="py-3 pr-4 text-slate-600">{emp.job_position?.title}</td>
      <td className="py-3 pr-4 text-slate-500">
        {emp.hire_date ? new Date(emp.hire_date).toLocaleDateString() : '-'}
      </td>
      <td className="py-3 pr-4">
        <span
          className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusColors[emp.status] || 'bg-slate-100 text-slate-600'}`}
        >
          {emp.status}
        </span>
      </td>
      <td className="py-3">
        <div className="flex items-center gap-1">
          <button
            onClick={() => onEdit(emp)}
            title="Edit"
            aria-label="Edit"
            className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
          >
            <i className="bi bi-pencil-square"></i>
          </button>
          <button
            onClick={() => onDelete(emp)}
            title="Delete"
            aria-label="Delete"
            className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
          >
            <i className="bi bi-trash"></i>
          </button>
        </div>
      </td>
    </tr>
  )
}
