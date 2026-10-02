const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">{label}</label>
      {children}
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

export default function KpiForm({ form, setForm, departments, sources = [], error, editing, pending, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })
  const modules = [...new Set(sources.map((source) => source.module))]
  const selectedSource = sources.find((source) => source.key === form.source)
  // An automatic source measures in its own unit, so the unit follows the source.
  const updateSource = (event) => {
    const source = sources.find((item) => item.key === event.target.value)
    // Every automatic source is a share or a level, where more is always better.
    setForm({ ...form, source: event.target.value, unit: source ? source.unit : '', direction: source ? 'higher' : form.direction })
  }

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {error && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {error}
        </div>
      )}
      <Field label="KPI name" htmlFor="kpi-name" hint="Use a clear, measurable outcome.">
        <input id="kpi-name" required maxLength={255} value={form.name} onChange={update('name')} placeholder="E.g. Customer satisfaction score" className={fieldClass} />
      </Field>
      <Field
        label="Data source"
        htmlFor="kpi-source"
        hint={editing
          ? 'The data source cannot be changed after the KPI is created.'
          : selectedSource
            ? `Calculated for each employee from their ${selectedSource.module} records. No one enters values by hand.`
            : 'Values are recorded by hand. Pick a module to have them calculated automatically.'}
      >
        <select id="kpi-source" value={form.source} onChange={updateSource} disabled={editing} className={`${fieldClass} disabled:bg-slate-100 disabled:text-slate-500`}>
          <option value="manual">Manual entry</option>
          {modules.map((module) => (
            <optgroup key={module} label={module}>
              {sources.filter((source) => source.module === module).map((source) => <option key={source.key} value={source.key}>{source.label}</option>)}
            </optgroup>
          ))}
        </select>
      </Field>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Target value" htmlFor="kpi-target">
          <input id="kpi-target" required min="0" step="0.01" type="number" value={form.target_value} onChange={update('target_value')} placeholder="95" className={fieldClass} />
        </Field>
        <Field label="Better when" htmlFor="kpi-direction" hint={form.direction === 'lower' ? 'Met by staying at or under the target, like a cost or a response time.' : undefined}>
          <select id="kpi-direction" value={form.direction} onChange={update('direction')} disabled={!!selectedSource} className={`${fieldClass} disabled:bg-slate-100 disabled:text-slate-500`}>
            <option value="higher">Higher is better</option>
            <option value="lower">Lower is better</option>
          </select>
        </Field>
        <Field label="Unit" htmlFor="kpi-unit">
          <input id="kpi-unit" maxLength={50} value={form.unit} onChange={update('unit')} disabled={!!selectedSource} placeholder="%, hours, tickets" className={`${fieldClass} disabled:bg-slate-100 disabled:text-slate-500`} />
        </Field>
        <Field label="Department" htmlFor="kpi-department">
          <select id="kpi-department" value={form.department_id} onChange={update('department_id')} className={fieldClass}>
            <option value="">Organization-wide</option>
            {departments.map((department) => <option key={department.id} value={department.id}>{department.name}</option>)}
          </select>
        </Field>
        <Field label="Measurement frequency" htmlFor="kpi-frequency" hint={selectedSource ? (editing ? 'Fixed for an automatic KPI: it sets the periods of its history.' : 'Sets how often a new history period starts. It cannot be changed later.') : undefined}>
          <select id="kpi-frequency" value={form.frequency} onChange={update('frequency')} disabled={editing && !!selectedSource} className={`${fieldClass} disabled:bg-slate-100 disabled:text-slate-500`}>
            {['daily', 'weekly', 'monthly', 'quarterly', 'yearly'].map((frequency) => <option key={frequency} value={frequency}>{frequency[0].toUpperCase() + frequency.slice(1)}</option>)}
          </select>
        </Field>
      </div>
      <Field label="Description" htmlFor="kpi-description">
        <textarea id="kpi-description" maxLength={2000} rows={4} value={form.description} onChange={update('description')} placeholder="Explain what this KPI measures and why it matters." className={fieldClass} />
      </Field>
      {editing && (
        <label className="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
          <input type="checkbox" checked={form.is_active} onChange={(event) => setForm({ ...form, is_active: event.target.checked })} className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-brand-blue" />
          Active and available for measurements
        </label>
      )}
      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
        <button type="submit" disabled={pending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60">
          <i className={`fa-solid ${pending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {pending ? 'Saving...' : editing ? 'Update KPI' : 'Create KPI'}
        </button>
      </div>
    </form>
  )
}
