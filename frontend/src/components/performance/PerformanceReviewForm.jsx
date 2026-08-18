const reviewStatusOptions = ['pending', 'self_review', 'manager_review', 'completed']

export default function PerformanceReviewForm({
  form,
  setForm,
  formError,
  editingId,
  cycles,
  employees,
  employeesLoading,
  user,
  isPending,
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
          value={form.performance_cycle_id}
          onChange={(e) => setForm({ ...form, performance_cycle_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Select cycle</option>
          {cycles?.map((cycle) => (
            <option key={cycle.id} value={cycle.id}>
              {cycle.name}
            </option>
          ))}
        </select>

        <select
          required
          value={form.employee_id}
          onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
          disabled={employeesLoading}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue disabled:opacity-70"
        >
          <option value="">Select employee</option>
          {employees?.map((emp) => (
            <option key={emp.id} value={emp.id}>
              {emp.user?.name} ({emp.employee_code})
            </option>
          ))}
        </select>

        <select
          value={form.status}
          onChange={(e) => setForm({ ...form, status: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          {reviewStatusOptions.map((status) => (
            <option key={status} value={status}>
              {status.replace('_', ' ')}
            </option>
          ))}
        </select>

        <input
          type="number"
          min="0"
          max="100"
          step="0.01"
          placeholder="Overall score"
          value={form.overall_score}
          onChange={(e) => setForm({ ...form, overall_score: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        />

        <input
          type="text"
          readOnly
          value={`Manager: ${user?.name || 'Current user'}`}
          className="w-full px-3 py-2 bg-slate-100 border border-slate-200 rounded-lg text-sm text-slate-600 md:col-span-2 cursor-not-allowed"
        />

        <textarea
          rows="3"
          placeholder="Summary / notes"
          value={form.summary}
          onChange={(e) => setForm({ ...form, summary: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        ></textarea>
      </div>

      <div className="flex items-center gap-3">
        <button
          type="submit"
          disabled={isPending || !form.performance_cycle_id || !form.employee_id}
          className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
        >
          {isPending ? 'Saving...' : editingId ? 'Update Review' : 'Save Review'}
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
