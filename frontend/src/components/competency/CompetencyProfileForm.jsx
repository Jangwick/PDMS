import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { levelCriteria, levelLabel, proficiencyTone } from '../../lib/competencies'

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
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  const selectedCompetency = competencies?.find((comp) => String(comp.id) === String(form.competency_id))

  // The employee's rated skills under the picked competency drive the level suggestion.
  const { data: employeeSkills } = useQuery({
    queryKey: ['employee-skills', 'suggestion', form.employee_id, form.competency_id],
    queryFn: async () =>
      (await api.get(`/employee-skills?employee_id=${form.employee_id}&competency_id=${form.competency_id}&archived=0&per_page=100`)).data,
    enabled: Boolean(form.employee_id && form.competency_id),
  })

  const skillRows = Array.isArray(employeeSkills?.data) ? employeeSkills.data : Array.isArray(employeeSkills) ? employeeSkills : []
  const suggestedLevel = skillRows.length
    ? Math.round(skillRows.reduce((total, row) => total + (Number(row.level) || 0), 0) / skillRows.length)
    : null

  // Mirror the suggestion into the form so the page can send it on submit.
  useEffect(() => {
    setForm((current) => (current.suggested_level === suggestedLevel ? current : { ...current, suggested_level: suggestedLevel }))
  }, [suggestedLevel, setForm])

  const pickedCriteria = form.proficiency_level ? levelCriteria(selectedCompetency, form.proficiency_level) : ''

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label="Employee" htmlFor="profile-employee">
          <select
            id="profile-employee"
            required
            value={form.employee_id}
            onChange={update('employee_id')}
            className={fieldClass}
          >
            <option value="">Select employee</option>
            {employees?.map((emp) => (
              <option key={emp.id} value={emp.id}>
                {emp.user?.name} ({emp.employee_code})
              </option>
            ))}
          </select>
        </Field>

        <Field label="Competency" htmlFor="profile-competency">
          <select
            id="profile-competency"
            required
            value={form.competency_id}
            onChange={update('competency_id')}
            className={fieldClass}
          >
            <option value="">Select competency</option>
            {competencies?.map((comp) => (
              <option key={comp.id} value={comp.id}>
                {comp.name}
              </option>
            ))}
          </select>
        </Field>

        <Field label="Proficiency level" htmlFor="profile-level">
          <select
            id="profile-level"
            required
            value={form.proficiency_level}
            onChange={update('proficiency_level')}
            className={fieldClass}
          >
            <option value="">Select level</option>
            {[1, 2, 3, 4, 5].map((level) => (
              <option key={level} value={level}>
                {level} – {levelLabel(selectedCompetency, level)}
              </option>
            ))}
          </select>
          {pickedCriteria && (
            <p aria-live="polite" className="mt-2 rounded-lg border border-blue-100 bg-blue-50/70 p-3 text-xs leading-5 text-slate-600">
              <span className="font-semibold text-slate-700">Level {form.proficiency_level} criteria — </span>
              {pickedCriteria}
            </p>
          )}
        </Field>

        <Field label="Assessed at" htmlFor="profile-assessed">
          <input
            id="profile-assessed"
            type="date"
            value={form.assessed_at}
            onChange={update('assessed_at')}
            className={fieldClass}
          />
        </Field>
      </div>

      {form.employee_id && form.competency_id && skillRows.length > 0 && (
        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
          <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Skill ratings for this competency</p>
          <ul className="mt-2 space-y-1.5">
            {skillRows.map((row) => (
              <li key={row.id} className="flex items-center justify-between gap-3">
                <span className="truncate text-sm font-medium text-slate-700">{row.skill?.name || `Skill #${row.skill_id}`}</span>
                <span className={`inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-semibold ${proficiencyTone(row.level)}`}>
                  {row.level} – {levelLabel(selectedCompetency, row.level)}
                </span>
              </li>
            ))}
          </ul>
          {suggestedLevel && (
            <p className="mt-3 border-t border-slate-200 pt-2 text-xs font-semibold text-slate-600">
              Suggested: {suggestedLevel} – {levelLabel(selectedCompetency, suggestedLevel)}
            </p>
          )}
        </div>
      )}

      <Field label="Evidence" htmlFor="profile-notes" hint="Describe the observed evidence (min 10 characters).">
        <textarea
          id="profile-notes"
          required
          minLength={10}
          rows="3"
          value={form.notes}
          onChange={update('notes')}
          placeholder="Observed evidence for this assessment"
          className={fieldClass}
        />
      </Field>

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
          disabled={isPending || !form.employee_id || !form.competency_id || !form.proficiency_level}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update assessment' : 'Create assessment'}
        </button>
      </div>
    </form>
  )
}
