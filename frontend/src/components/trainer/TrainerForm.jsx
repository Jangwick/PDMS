import { useState } from 'react'
import PasswordChecklist from '../ui/PasswordChecklist'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, help, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {help && <p className="mt-1 text-xs text-slate-500">{help}</p>}
    </div>
  )
}

// Chips plus an input: Enter or a comma commits the typed value as a tag; the
// form keeps them as a plain list of strings, which is what the API stores.
function TagInput({ id, values, onChange, placeholder }) {
  const [text, setText] = useState('')

  const commit = () => {
    const value = text.trim().replace(/,$/, '')
    if (value && !values.includes(value)) onChange([...values, value])
    setText('')
  }

  return (
    <div className="mt-1.5 rounded-lg border border-slate-300 bg-white px-2 py-1.5 focus-within:border-brand-blue focus-within:ring-2 focus-within:ring-blue-100">
      <div className="flex flex-wrap items-center gap-1.5">
        {values.map((value) => (
          <span key={value} className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-brand-blue">
            {value}
            <button type="button" onClick={() => onChange(values.filter((item) => item !== value))} aria-label={`Remove ${value}`} className="text-brand-blue/60 hover:text-brand-blue">
              <i className="fa-solid fa-xmark" aria-hidden="true" />
            </button>
          </span>
        ))}
        <input
          id={id}
          value={text}
          onChange={(event) => {
            const next = event.target.value
            if (next.endsWith(',')) { setText(next); setTimeout(commit, 0) } else setText(next)
          }}
          onKeyDown={(event) => {
            if (event.key === 'Enter' || event.key === ',') { event.preventDefault(); commit() }
            else if (event.key === 'Backspace' && !text && values.length) onChange(values.slice(0, -1))
          }}
          onBlur={commit}
          placeholder={values.length === 0 ? placeholder : ''}
          className="min-w-[8rem] flex-1 bg-transparent px-1 py-1 text-sm outline-none placeholder:text-slate-400"
        />
      </div>
    </div>
  )
}

// One form creates the user account (name, email, optional password) and the
// trainer profile together; on edit only the profile pieces stay writable.
export default function TrainerForm({ form, setForm, formError, fieldErrors = {}, editing, employees = [], isPending, onSubmit, onCancel }) {
  const update = (field) => (event) =>
    setForm({ ...form, [field]: event.target.type === 'checkbox' ? event.target.checked : event.target.value })

  const errors = (list) =>
    Array.isArray(list) ? list.map((message) => <p key={message} className="mt-1 text-xs text-red-600">{message}</p>) : null

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Name" htmlFor="trainer-name">
          <input id="trainer-name" required maxLength={255} value={form.name} onChange={update('name')} className={fieldClass} />
          {errors(fieldErrors.name)}
        </Field>
        {!editing && (
          <Field label="Email" htmlFor="trainer-email">
            <input id="trainer-email" type="email" required maxLength={255} value={form.email} onChange={update('email')} placeholder="name@example.com" className={fieldClass} />
            {errors(fieldErrors.email)}
          </Field>
        )}
      </div>

      <fieldset className="rounded-lg border border-slate-200 p-4">
        <legend className="px-1 text-xs font-semibold text-slate-700">Trainer type</legend>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <label className={`flex cursor-pointer items-center gap-3 rounded-lg border p-3 ${form.is_external ? 'border-slate-200 bg-slate-50' : 'border-brand-blue bg-blue-50'}`}>
            <input type="radio" name="trainer-kind" checked={!form.is_external} onChange={() => setForm({ ...form, is_external: false })} className="h-4 w-4 border-slate-300 text-brand-blue focus:ring-brand-blue" />
            <span>
              <span className="block text-sm font-semibold text-slate-700">Internal</span>
              <span className="block text-xs text-slate-500">Also an employee of the company</span>
            </span>
          </label>
          <label className={`flex cursor-pointer items-center gap-3 rounded-lg border p-3 ${form.is_external ? 'border-brand-blue bg-blue-50' : 'border-slate-200 bg-slate-50'}`}>
            <input type="radio" name="trainer-kind" checked={form.is_external} onChange={() => setForm({ ...form, is_external: true, employee_id: '' })} className="h-4 w-4 border-slate-300 text-brand-blue focus:ring-brand-blue" />
            <span>
              <span className="block text-sm font-semibold text-slate-700">External</span>
              <span className="block text-xs text-slate-500">Brought in from outside</span>
            </span>
          </label>
        </div>
        {!form.is_external && (
          <div className="mt-3">
            <Field label="Linked employee" htmlFor="trainer-employee" help="The employee record this trainer belongs to.">
              <select id="trainer-employee" value={form.employee_id} onChange={update('employee_id')} className={fieldClass}>
                <option value="">Select employee</option>
                {employees.map((emp) => (
                  <option key={emp.id} value={emp.id}>
                    {emp.user?.name}{emp.employee_code ? ` (${emp.employee_code})` : ''}
                  </option>
                ))}
              </select>
              {errors(fieldErrors.employee_id)}
            </Field>
          </div>
        )}
      </fieldset>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Specializations" htmlFor="trainer-specializations" help="Press Enter or comma to add one.">
          <TagInput id="trainer-specializations" values={form.specializations} onChange={(list) => setForm({ ...form, specializations: list })} placeholder="e.g. Leadership, Safety" />
        </Field>
        <Field label="Certifications" htmlFor="trainer-certifications" help="Press Enter or comma to add one.">
          <TagInput id="trainer-certifications" values={form.certifications} onChange={(list) => setForm({ ...form, certifications: list })} placeholder="e.g. First Aid, PMP" />
        </Field>
      </div>

      <Field label="Bio" htmlFor="trainer-bio">
        <textarea id="trainer-bio" rows="3" value={form.bio} onChange={update('bio')} placeholder="Background and teaching focus" className={fieldClass} />
        {errors(fieldErrors.bio)}
      </Field>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Years of experience" htmlFor="trainer-experience">
          <input id="trainer-experience" type="number" min="0" max="80" value={form.years_experience} onChange={update('years_experience')} className={fieldClass} />
          {errors(fieldErrors.years_experience)}
        </Field>
        <Field label="Availability notes" htmlFor="trainer-availability">
          <input id="trainer-availability" maxLength={500} value={form.availability_notes} onChange={update('availability_notes')} placeholder="e.g. Weekdays after 3 PM" className={fieldClass} />
          {errors(fieldErrors.availability_notes)}
        </Field>
      </div>

      {!editing && (
        <Field label="Password" htmlFor="trainer-password" help="Leave blank to generate a temporary password, shown once after saving.">
          <input id="trainer-password" type="password" autoComplete="new-password" minLength={12} value={form.password} onChange={update('password')} className={fieldClass} />
          {form.password && <PasswordChecklist password={form.password} userName={form.name} userEmail={form.email} />}
          {errors(fieldErrors.password)}
        </Field>
      )}

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.name || (!editing && !form.email)}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editing ? 'Update trainer' : 'Create trainer'}
        </button>
      </div>
    </form>
  )
}
