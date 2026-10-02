import { useState } from 'react'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

// Gives one badge or one recognition category to one employee. It is saved as an approved recognition,
// so it shows on the employee's profile and dashboard straight away.
export default function GrantAwardForm({ award, employees, formError, isPending, onSubmit, onCancel }) {
  const [employeeId, setEmployeeId] = useState('')
  const [note, setNote] = useState('')
  const isBadge = award.type === 'badge'

  const submit = (event) => {
    event.preventDefault()
    onSubmit({
      to_employee_id: Number(employeeId),
      [isBadge ? 'badge_id' : 'recognition_category_id']: award.item.id,
      description: note.trim() || null,
      status: 'approved',
    })
  }

  return (
    <form onSubmit={submit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
        <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl ${isBadge ? 'bg-amber-50 text-amber-600' : 'bg-blue-50 text-blue-600'}`}>
          <i className={`fa-solid ${isBadge ? award.item.icon || 'fa-award' : 'fa-tag'}`} aria-hidden="true" />
        </span>
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold text-slate-900">{award.item.name}</p>
          <p className="text-xs text-slate-500">{isBadge ? 'Badge' : 'Recognition category'}{award.item.points > 0 ? ` · ${award.item.points} pts` : ''}</p>
        </div>
      </div>

      <div>
        <label htmlFor="grant-employee" className="text-xs font-semibold text-slate-700">Employee</label>
        <select id="grant-employee" required value={employeeId} onChange={(event) => setEmployeeId(event.target.value)} className={fieldClass}>
          <option value="">Choose an employee</option>
          {employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.user?.name || employee.employee_code}</option>)}
        </select>
      </div>

      <div>
        <label htmlFor="grant-note" className="text-xs font-semibold text-slate-700">Why they earned it (optional)</label>
        <textarea id="grant-note" rows={3} maxLength={1000} value={note} onChange={(event) => setNote(event.target.value)} placeholder="Shown with the award on their profile." className={fieldClass} />
      </div>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" disabled={isPending || !employeeId} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60">
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-award'}`} aria-hidden="true" />
          {isPending ? 'Granting...' : 'Grant'}
        </button>
      </div>
    </form>
  )
}
