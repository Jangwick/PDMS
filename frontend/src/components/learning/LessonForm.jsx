export default function LessonForm({
  form,
  setForm,
  formError,
  editingId,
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
        <input
          required
          placeholder="Lesson title"
          value={form.title}
          onChange={(e) => setForm({ ...form, title: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        />
        <input
          type="number"
          min="0"
          placeholder="Duration (minutes)"
          value={form.duration_minutes}
          onChange={(e) => setForm({ ...form, duration_minutes: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        />
        <input
          type="number"
          min="0"
          placeholder="Order index"
          value={form.order_index}
          onChange={(e) => setForm({ ...form, order_index: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
        />
        <input
          type="url"
          placeholder="Video URL (optional)"
          value={form.video_url}
          onChange={(e) => setForm({ ...form, video_url: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        />
        <textarea
          rows="3"
          placeholder="Content (optional)"
          value={form.content}
          onChange={(e) => setForm({ ...form, content: e.target.value })}
          className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
        ></textarea>
      </div>

      <div className="flex items-center gap-3">
        <button
          type="submit"
          disabled={isPending}
          className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
        >
          {isPending ? 'Saving...' : editingId ? 'Update Lesson' : 'Save Lesson'}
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
