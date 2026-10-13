import PasswordChecklist from '../ui/PasswordChecklist'

const roleOptions = ['Employee', 'Admin']
const statusOptions = ['active', 'inactive', 'terminated']
const inputClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">{label}</label>
      {children}
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

export default function EmployeeForm({ form, setForm, formError, editingId, departments, positions, isPending, onSubmit, onCancel }) {
  const departmentList = Array.isArray(departments) ? departments : []
  const positionList = Array.isArray(positions) ? positions : []
  const availablePositions = form.department_id
    ? positionList.filter((position) => String(position.department_id) === String(form.department_id))
    : positionList

  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          <span>{formError}</span>
        </div>
      )}

      <section aria-labelledby="account-details-heading">
        <div className="mb-3">
          <h3 id="account-details-heading" className="text-sm font-semibold text-slate-900">Account details</h3>
          <p className="mt-0.5 text-xs text-slate-500">Login identity and access role.</p>
        </div>
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
          <Field label="Full name" htmlFor="employee-name">
            <input id="employee-name" required autoComplete="name" value={form.name} onChange={update('name')} placeholder="e.g. Taylor Morgan" className={inputClass} />
          </Field>
          <Field label="Email address" htmlFor="employee-email">
            <input id="employee-email" required type="email" autoComplete="email" value={form.email} onChange={update('email')} placeholder="name@company.com" className={inputClass} />
          </Field>
          <Field label={editingId ? 'New password' : 'Temporary password'} htmlFor="employee-password" hint={editingId ? 'Leave blank to keep the current password.' : 'Minimum 12 characters with upper/lowercase, a number and a symbol.'}>
            <input id="employee-password" required={!editingId} minLength={12} type="password" autoComplete="new-password" value={form.password} onChange={update('password')} placeholder={editingId ? 'Optional' : 'Enter a secure password'} className={inputClass} />
            {form.password && <PasswordChecklist password={form.password} userName={form.name} userEmail={form.email} />}
          </Field>
          <Field label="System role" htmlFor="employee-role">
            <select id="employee-role" value={form.role} onChange={update('role')} className={inputClass}>
              {roleOptions.map((role) => <option key={role} value={role}>{role}</option>)}
            </select>
          </Field>
        </div>
      </section>

      <div className="border-t border-slate-200" />

      <section aria-labelledby="employment-details-heading">
        <div className="mb-3">
          <h3 id="employment-details-heading" className="text-sm font-semibold text-slate-900">Employment details</h3>
          <p className="mt-0.5 text-xs text-slate-500">Organization assignment and employment status.</p>
        </div>
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
          <Field label="Employee code" htmlFor="employee-code">
            <input id="employee-code" required value={form.employee_code} onChange={update('employee_code')} placeholder="e.g. EMP-026" className={inputClass} />
          </Field>
          <Field label="Hire date" htmlFor="employee-hire-date">
            <input id="employee-hire-date" required type="date" value={form.hire_date} onChange={update('hire_date')} className={inputClass} />
          </Field>
          <Field label="Department" htmlFor="employee-department">
            <select id="employee-department" required value={form.department_id} onChange={(event) => setForm({ ...form, department_id: event.target.value, job_position_id: '' })} className={inputClass}>
              <option value="">Select department</option>
              {departmentList.map((department) => <option key={department.id} value={department.id}>{department.name}</option>)}
            </select>
          </Field>
          <Field label="Job position" htmlFor="employee-position">
            <select id="employee-position" required value={form.job_position_id} onChange={update('job_position_id')} className={inputClass}>
              <option value="">Select position</option>
              {availablePositions.map((position) => <option key={position.id} value={position.id}>{position.title}</option>)}
            </select>
          </Field>
          <Field label="Employment status" htmlFor="employee-status">
            <select id="employee-status" value={form.status} onChange={update('status')} className={inputClass}>
              {statusOptions.map((status) => <option key={status} value={status}>{status.charAt(0).toUpperCase() + status.slice(1)}</option>)}
            </select>
          </Field>
        </div>
      </section>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300">Cancel</button>
        <button type="submit" disabled={isPending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-60">
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving employee...' : editingId ? 'Update employee' : 'Add employee'}
        </button>
      </div>
    </form>
  )
}
