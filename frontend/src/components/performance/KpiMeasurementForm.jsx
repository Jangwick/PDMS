const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

export default function KpiMeasurementForm({ form, setForm, employees, error, pending, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      <div className="rounded-lg border border-blue-100 bg-blue-50 p-3">
        <p className="text-xs font-semibold uppercase tracking-wide text-blue-600">Recording for</p>
        <p className="mt-1 font-semibold text-slate-900">{form.kpiName}</p>
      </div>
      {error && <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error}</div>}
      <div>
        <label htmlFor="measurement-employee" className="text-xs font-semibold text-slate-700">Employee</label>
        <select id="measurement-employee" required value={form.employee_id} onChange={update('employee_id')} className={fieldClass}>
          <option value="">Select employee</option>
          {employees.map((employee) => <option key={employee.id} value={employee.id}>{employee.user?.name} ({employee.employee_code})</option>)}
        </select>
      </div>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div><label htmlFor="measurement-value" className="text-xs font-semibold text-slate-700">Measured value</label><input id="measurement-value" required min="0" step="0.01" type="number" value={form.measured_value} onChange={update('measured_value')} placeholder="0.00" className={fieldClass} /></div>
        <div><label htmlFor="measurement-date" className="text-xs font-semibold text-slate-700">Measurement date</label><input id="measurement-date" required type="date" value={form.measured_at} onChange={update('measured_at')} className={fieldClass} /></div>
      </div>
      <div><label htmlFor="measurement-notes" className="text-xs font-semibold text-slate-700">Notes</label><textarea id="measurement-notes" maxLength={2000} rows={3} value={form.notes} onChange={update('notes')} placeholder="Add context about this result." className={fieldClass} /></div>
      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" disabled={pending} className="rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60">{pending ? 'Saving...' : 'Save measurement'}</button>
      </div>
    </form>
  )
}
