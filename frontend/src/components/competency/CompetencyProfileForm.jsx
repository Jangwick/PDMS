export default function CompetencyProfileForm({
  form,
  setForm,
  formError,
  editingId,
  employees,
  competencies,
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
          value={form.employee_id}
          onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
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
          value={form.competency_id}
          onChange={(e) => setForm({ ...form, competency_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Select competency</option>
          {competencies?.map((comp) => (
            <option key={comp.id} value={comp.id}>
              {comp.name}
            </option>
          ))}
        </select>
        <select
          required
          value={form.proficiency_level}
          onChange={(e) => setForm({ ...form, proficiency_level: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Proficiency level</option>
          <option value="1">1 - Beginner</option>
          <option value="2">2 - Basic</option>
          <option value="3">3 - Intermediate</option>
          <option value="4">4 - Advanced</option>
          <option value="5">5 - Expert</option>
        </select>
        <input
          type="date"
          value={form.assessed_at}
          onChange={(e) => setForm({ ...form, assessed_at: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        />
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
          {isPending ? 'Saving...' : editingId ? 'Update Assessment' : 'Save Assessment'}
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
