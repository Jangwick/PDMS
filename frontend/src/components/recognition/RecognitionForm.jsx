export default function RecognitionForm({
  form,
  setForm,
  formError,
  editingId,
  isPending,
  employees,
  categories,
  badges,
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
        <div>
          <label className="block text-xs font-medium text-slate-500 mb-1">From (Recognizer)</label>
          <select
            required
            value={form.from_employee_id}
            onChange={(e) => setForm({ ...form, from_employee_id: e.target.value })}
            className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
          >
            <option value="">Select employee</option>
            {employees?.map((emp) => (
              <option key={emp.id} value={emp.id}>
                {emp.user?.name} ({emp.employee_code})
              </option>
            ))}
          </select>
        </div>
        <div>
          <label className="block text-xs font-medium text-slate-500 mb-1">To (Recognized)</label>
          <select
            required
            value={form.to_employee_id}
            onChange={(e) => setForm({ ...form, to_employee_id: e.target.value })}
            className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
          >
            <option value="">Select employee</option>
            {employees?.map((emp) => (
              <option key={emp.id} value={emp.id}>
                {emp.user?.name} ({emp.employee_code})
              </option>
            ))}
          </select>
        </div>
        <select
          value={form.recognition_category_id}
          onChange={(e) => setForm({ ...form, recognition_category_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Category (optional)</option>
          {categories?.map((cat) => (
            <option key={cat.id} value={cat.id}>
              {cat.name} (+{cat.points} pts)
            </option>
          ))}
        </select>
        <select
          value={form.badge_id}
          onChange={(e) => setForm({ ...form, badge_id: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        >
          <option value="">Badge (optional)</option>
          {badges?.map((b) => (
            <option key={b.id} value={b.id}>
              {b.name} (+{b.points} pts)
            </option>
          ))}
        </select>
        <input
          required
          placeholder="Title"
          value={form.title}
          onChange={(e) => setForm({ ...form, title: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        />
        <textarea
          rows="3"
          placeholder="Description"
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        ></textarea>
        <input
          type="number"
          min="0"
          placeholder="Points"
          value={form.points}
          onChange={(e) => setForm({ ...form, points: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        />
        <div>
          <label className="block text-xs font-medium text-slate-500 mb-1">Recognized At</label>
          <input
            type="datetime-local"
            value={form.recognized_at}
            onChange={(e) => setForm({ ...form, recognized_at: e.target.value })}
            className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
          />
        </div>
      </div>

      <div className="flex items-center gap-3">
        <button
          type="submit"
          disabled={isPending}
          className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
        >
          {isPending ? 'Saving...' : editingId ? 'Update Recognition' : 'Create Recognition'}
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
