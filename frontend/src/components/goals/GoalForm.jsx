import { useState } from 'react'
import GoalPeopleAndTasks from './GoalPeopleAndTasks'
import { earliestDate } from '../../lib/dates'
import { goalUrgencies, goalUrgency } from '../../lib/goals'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, hint, children }) {
  return <div><label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">{label}</label>{children}{hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}</div>
}

export default function GoalForm({ form, setForm, employees, canManage, editing, error, isPending, onSubmit, onCancel, selfUserId }) {
  const employeeList = Array.isArray(employees) ? employees : []
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })
  // The values the form opened with: a record whose date has already passed may keep it.
  const [opened] = useState(form)

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {error && <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"><i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />{error}</div>}
      <Field label="Goal title" htmlFor="goal-title" hint="Use a clear, measurable outcome."><input id="goal-title" required maxLength={255} value={form.title} onChange={update('title')} placeholder="e.g. Reduce customer response time by 20%" className={fieldClass} /></Field>
      <Field label="Description" htmlFor="goal-description"><textarea id="goal-description" rows="4" value={form.description} onChange={update('description')} placeholder="Describe the expected outcome and success criteria." className={fieldClass} /></Field>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        {canManage && <Field label="Goal owner" htmlFor="goal-owner"><select id="goal-owner" required value={form.employee_id} onChange={update('employee_id')} className={fieldClass}><option value="">Select employee</option>{employeeList.map((employee) => <option key={employee.id} value={employee.id}>{employee.user?.name} ({employee.employee_code})</option>)}</select></Field>}
        <Field label="Due date" htmlFor="goal-due-date"><input id="goal-due-date" type="date" min={earliestDate(opened.due_date)} value={form.due_date} onChange={update('due_date')} className={fieldClass} /></Field>
        {/* The stored number only changes when a different level is picked, so editing a goal keeps its exact weight. */}
        <Field label="Urgency" htmlFor="goal-urgency" hint="A more urgent goal also counts more in the Goal progress KPI."><select id="goal-urgency" value={goalUrgency(form.weight).key} onChange={(event) => setForm({ ...form, weight: goalUrgencies.find((level) => level.key === event.target.value).value })} className={fieldClass}>{goalUrgencies.map((level) => <option key={level.key} value={level.key}>{level.label}</option>)}</select></Field>
        {canManage && <Field label="Status" htmlFor="goal-status"><select id="goal-status" value={form.status} onChange={update('status')} className={fieldClass}><option value="draft">Draft</option><option value="active">Active</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select></Field>}
      </div>
      <GoalPeopleAndTasks form={form} setForm={setForm} employees={employeeList} selfUserId={selfUserId} />
      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button type="button" onClick={onCancel} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300">Cancel</button>
        <button type="submit" disabled={isPending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"><i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />{isPending ? 'Saving...' : editing ? 'Update goal' : 'Create goal'}</button>
      </div>
    </form>
  )
}
