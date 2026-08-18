export default function SuccessorForm({
  form,
  setForm,
  formError,
  isPending,
  employees,
  onSubmit,
  onCancel,
}) {
  return (
    <form onSubmit={onSubmit}>
      {formError && (
        <div className="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-600 text-sm flex items-center gap-2">
          <i className="fa-solid fa-circle-exclamation"></i>
          {formError}
        </div>
      )}

      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <select
          required
          value={form.employee_id}
          onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        >
          <option value="">Select employee</option>
          {employees?.map((emp) => (
            <option key={emp.id} value={emp.id}>
              {emp.user?.name} ({emp.employee_code})
            </option>
          ))}
        </select>
        <select
          required
          value={form.readiness_level}
          onChange={(e) => setForm({ ...form, readiness_level: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Readiness level</option>
          <option value="not_ready">Not Ready</option>
          <option value="high_potential">High Potential</option>
          <option value="ready">Ready</option>
        </select>
        <select
          value={form.status}
          onChange={(e) => setForm({ ...form, status: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="active">Active</option>
          <option value="on_hold">On Hold</option>
          <option value="withdrawn">Withdrawn</option>
        </select>
        <textarea
          rows="2"
          placeholder="Notes"
          value={form.notes}
          onChange={(e) => setForm({ ...form, notes: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        ></textarea>
      </div>

      <div className="flex items-center gap-3">
        <button
          type="submit"
          disabled={isPending}
          className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
        >
          {isPending ? 'Saving...' : 'Add Candidate'}
        </button>
        <button
          type="button"
          onClick={onCancel}
          className="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-2 rounded-lg text-sm font-medium transition-colors"
        >
          Cancel
        </button>
      </div>
    </form>
  )
}
