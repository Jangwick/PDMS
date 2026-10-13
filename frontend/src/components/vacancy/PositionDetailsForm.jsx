const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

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

// The job position's staffing fields (Phase 5): how many seats exist, how many
// are open, since when, and the baseline education/experience requirements.
export default function PositionDetailsForm({ position, form, setForm, formError, isPending, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <p className="text-sm text-slate-600">
        Staffing details for <strong>{position?.title || 'this position'}</strong>. A position counts as vacant while vacancies are above zero.
      </p>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Headcount" htmlFor="pos-headcount" hint="Approved seats on this position.">
          <input id="pos-headcount" type="number" required min="0" step="1" value={form.headcount} onChange={update('headcount')} className={fieldClass} />
        </Field>
        <Field label="Open vacancies" htmlFor="pos-vacancies" hint="Seats currently unfilled; 0 means fully staffed.">
          <input id="pos-vacancies" type="number" required min="0" step="1" value={form.vacancies} onChange={update('vacancies')} className={fieldClass} />
        </Field>
        <Field label="Vacant since" htmlFor="pos-vacant-since" hint="Feeds the urgency of a succession plan opened from here.">
          <input id="pos-vacant-since" type="date" value={form.vacant_since} onChange={update('vacant_since')} className={fieldClass} />
        </Field>
        <Field label="Years of experience required" htmlFor="pos-experience">
          <input id="pos-experience" type="number" min="0" step="1" value={form.experience_years_required} onChange={update('experience_years_required')} className={fieldClass} />
        </Field>
      </div>

      <Field label="Education requirement" htmlFor="pos-education" hint='e.g. "Bachelor’s degree in Nursing".'>
        <input id="pos-education" maxLength={255} value={form.education_requirement} onChange={update('education_requirement')} className={fieldClass} />
      </Field>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : 'Save details'}
        </button>
      </div>
    </form>
  )
}
