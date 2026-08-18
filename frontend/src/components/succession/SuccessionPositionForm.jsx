export default function SuccessionPositionForm({
  form,
  setForm,
  formError,
  editingId,
  isPending,
  jobPositions,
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
          value={form.job_position_id}
          onChange={(e) => setForm({ ...form, job_position_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        >
          <option value="">Select job position</option>
          {jobPositions?.map((pos) => (
            <option key={pos.id} value={pos.id}>
              {pos.title}
            </option>
          ))}
        </select>
        <select
          value={form.urgency}
          onChange={(e) => setForm({ ...form, urgency: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Urgency</option>
          <option value="low">Low</option>
          <option value="medium">Medium</option>
          <option value="high">High</option>
          <option value="critical">Critical</option>
        </select>
        <select
          value={form.status}
          onChange={(e) => setForm({ ...form, status: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="active">Active</option>
          <option value="filled">Filled</option>
          <option value="closed">Closed</option>
        </select>
        <div>
          <label className="block text-xs font-medium text-slate-500 mb-1">Target Date</label>
          <input
            type="date"
            value={form.target_date}
            onChange={(e) => setForm({ ...form, target_date: e.target.value })}
            className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
          />
        </div>
        <label className="flex items-center gap-2 text-sm text-slate-700 px-3 py-2">
          <input
            type="checkbox"
            checked={form.is_critical}
            onChange={(e) => setForm({ ...form, is_critical: e.target.checked })}
            className="w-4 h-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
          />
          Critical position
        </label>
        <textarea
          rows="3"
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
          {isPending ? 'Saving...' : editingId ? 'Update Position' : 'Save Position'}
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
