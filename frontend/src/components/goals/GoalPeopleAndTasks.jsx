const fieldClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

// The part of the goal form that says who else works on the goal and which tasks it is broken into.
// form.assignee_ids are employee ids; a task's employee_id is one of them, or '' for the goal's owner.
export default function GoalPeopleAndTasks({ form, setForm, employees, selfUserId }) {
  // The owner is not "also involved" in their own goal.
  const others = employees.filter((employee) => (form.employee_id ? String(employee.id) !== String(form.employee_id) : employee.user?.id !== selfUserId))
  const involved = others.filter((employee) => form.assignee_ids.includes(employee.id))

  const toggleEmployee = (id) => {
    const assigneeIds = form.assignee_ids.includes(id) ? form.assignee_ids.filter((other) => other !== id) : [...form.assignee_ids, id]
    // A task of someone taken off the goal goes back to the owner.
    const tasks = form.tasks.map((task) => (task.employee_id && !assigneeIds.includes(Number(task.employee_id)) ? { ...task, employee_id: '' } : task))
    setForm({ ...form, assignee_ids: assigneeIds, tasks })
  }
  const setTask = (index, changes) => setForm({ ...form, tasks: form.tasks.map((task, position) => (position === index ? { ...task, ...changes } : task)) })

  return (
    <>
      <fieldset>
        <legend className="text-xs font-semibold text-slate-700">Employees involved</legend>
        <p className="mt-1 text-xs text-slate-500">Besides the owner. They see this goal and can be given tasks. {form.assignee_ids.length > 0 && <strong className="text-slate-700">{form.assignee_ids.length} selected.</strong>}</p>
        <div className="mt-1.5 max-h-40 overflow-y-auto rounded-lg border border-slate-300 bg-white p-2">
          {others.length === 0 ? <p className="p-2 text-sm text-slate-500">No other employees.</p> : others.map((employee) => (
            <label key={employee.id} className="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm text-slate-800 hover:bg-slate-50">
              <input type="checkbox" checked={form.assignee_ids.includes(employee.id)} onChange={() => toggleEmployee(employee.id)} className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-blue-300" />
              {employee.user?.name || employee.employee_code}
              <span className="text-xs text-slate-400">{employee.employee_code}</span>
            </label>
          ))}
        </div>
      </fieldset>

      <fieldset>
        <legend className="text-xs font-semibold text-slate-700">Tasks</legend>
        <p className="mt-1 text-xs text-slate-500">Optional. With tasks, nobody types the progress: it is the share of tasks marked done.</p>
        <ul className="mt-1.5 space-y-2">
          {form.tasks.map((task, index) => (
            <li key={task.id ?? `new-${index}`} className="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 bg-slate-50 p-2 sm:grid-cols-[1fr_11rem_auto]">
              <input aria-label={`Task ${index + 1} title`} required maxLength={255} value={task.title} onChange={(event) => setTask(index, { title: event.target.value })} placeholder="What has to be done" className={fieldClass} />
              <select aria-label={`Task ${index + 1} assigned to`} value={task.employee_id} onChange={(event) => setTask(index, { employee_id: event.target.value })} className={fieldClass}>
                <option value="">Goal owner</option>
                {involved.map((employee) => <option key={employee.id} value={employee.id}>{employee.user?.name || employee.employee_code}</option>)}
              </select>
              <button type="button" onClick={() => setForm({ ...form, tasks: form.tasks.filter((_, position) => position !== index) })} aria-label={`Remove task ${index + 1}`} title="Remove task" className="flex h-9 w-9 items-center justify-center justify-self-end rounded-lg text-red-600 hover:bg-red-50"><i className="fa-regular fa-trash-can" aria-hidden="true" /></button>
            </li>
          ))}
        </ul>
        <button type="button" onClick={() => setForm({ ...form, tasks: [...form.tasks, { title: '', employee_id: '' }] })} className="mt-2 inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
          <i className="fa-solid fa-plus" aria-hidden="true" />Add task
        </button>
      </fieldset>
    </>
  )
}
