import { standardLevelLabels } from '../../lib/competencies'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

const CUSTOM_LABEL = '__custom__'

function Field({ label, htmlFor, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

// One row of the level editor: a label (standard pick or custom text), the
// observable-behaviors criteria and optional evidence examples.
function LevelRow({ row, onChange }) {
  return (
    <section className="rounded-lg border border-slate-200 bg-slate-50/60 p-3" aria-label={`Level ${row.level} criteria`}>
      <div className="flex items-center gap-2">
        <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-dark text-xs font-bold text-white" aria-hidden="true">
          {row.level}
        </span>
        <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">Level {row.level}</span>
      </div>

      <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <label htmlFor={`level-${row.level}-label`} className="text-xs font-semibold text-slate-700">
            Label
          </label>
          <select
            id={`level-${row.level}-label`}
            value={row.customLabel ? CUSTOM_LABEL : row.label}
            onChange={(event) =>
              onChange(row.level, event.target.value === CUSTOM_LABEL
                ? { customLabel: true, label: standardLevelLabels.includes(row.label) ? '' : row.label }
                : { customLabel: false, label: event.target.value })
            }
            className={fieldClass}
          >
            {standardLevelLabels.map((label) => (
              <option key={label} value={label}>{label}</option>
            ))}
            <option value={CUSTOM_LABEL}>Other…</option>
          </select>
        </div>
        {row.customLabel && (
          <div>
            <label htmlFor={`level-${row.level}-custom`} className="text-xs font-semibold text-slate-700">
              Custom label
            </label>
            <input
              id={`level-${row.level}-custom`}
              required
              maxLength={100}
              value={row.label}
              onChange={(event) => onChange(row.level, { label: event.target.value })}
              placeholder="Custom level label"
              className={fieldClass}
            />
          </div>
        )}
      </div>

      <div className="mt-3">
        <label htmlFor={`level-${row.level}-criteria`} className="text-xs font-semibold text-slate-700">
          Criteria
        </label>
        <textarea
          id={`level-${row.level}-criteria`}
          required
          rows="2"
          value={row.criteria}
          onChange={(event) => onChange(row.level, { criteria: event.target.value })}
          placeholder="Describe the observable behaviors that earn this level"
          className={fieldClass}
        />
      </div>

      <div className="mt-3">
        <label htmlFor={`level-${row.level}-evidence`} className="text-xs font-semibold text-slate-700">
          Evidence examples <span className="font-normal text-slate-400">(optional)</span>
        </label>
        <textarea
          id={`level-${row.level}-evidence`}
          rows="2"
          value={row.evidence_examples}
          onChange={(event) => onChange(row.level, { evidence_examples: event.target.value })}
          placeholder="Examples of proof a reviewer would accept"
          className={fieldClass}
        />
      </div>
    </section>
  )
}

export default function CompetencyForm({
  form,
  setForm,
  formError,
  editingId,
  categories,
  isPending,
  onSubmit,
  onCancel,
}) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })

  const updateRow = (level, patch) =>
    setForm({ ...form, criteria: (form.criteria || []).map((row) => (row.level === level ? { ...row, ...patch } : row)) })

  // A criteria box holding only spaces passes `required`; trim the values so
  // the payload — and the parent's active-check — never see stray whitespace.
  // The trimmed copy goes straight to onSubmit because setForm lands too late.
  const handleSubmit = (event) => {
    const criteria = (form.criteria || []).map((row) => ({
      ...row,
      label: String(row.label ?? '').trim(),
      criteria: String(row.criteria ?? '').trim(),
      evidence_examples: String(row.evidence_examples ?? '').trim(),
    }))
    const trimmed = { ...form, criteria }
    setForm(trimmed)
    onSubmit(event, trimmed)
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Competency name" htmlFor="competency-name" hint="E.g. Project management">
        <input
          id="competency-name"
          required
          maxLength={255}
          value={form.name}
          onChange={update('name')}
          placeholder="Competency name"
          className={fieldClass}
        />
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Category" htmlFor="competency-category">
          <select
            id="competency-category"
            required
            value={form.competency_category_id}
            onChange={update('competency_category_id')}
            className={fieldClass}
          >
            <option value="">Select category</option>
            {categories?.map((cat) => (
              <option key={cat.id} value={cat.id}>
                {cat.name}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Status" htmlFor="competency-active" hint="Active requires all five criteria written.">
          <select
            id="competency-active"
            value={form.is_active ? 'true' : 'false'}
            onChange={(event) => setForm({ ...form, is_active: event.target.value === 'true' })}
            className={fieldClass}
          >
            <option value="true">Active</option>
            <option value="false">Inactive</option>
          </select>
        </Field>
      </div>

      <Field label="Description" htmlFor="competency-description">
        <textarea
          id="competency-description"
          rows="3"
          value={form.description}
          onChange={update('description')}
          placeholder="What this competency measures"
          className={fieldClass}
        />
      </Field>

      <fieldset className="rounded-lg border border-slate-200 p-4">
        <legend className="px-1 text-xs font-semibold text-slate-700">Level criteria</legend>
        <p className="text-xs text-slate-500">
          What someone must demonstrably do to earn each level. All five criteria are required before the competency can be active.
        </p>
        <div className="mt-4 space-y-4">
          {(form.criteria || []).map((row) => (
            <LevelRow key={row.level} row={row} onChange={updateRow} />
          ))}
        </div>
      </fieldset>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.competency_category_id}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update competency' : 'Create competency'}
        </button>
      </div>
    </form>
  )
}
