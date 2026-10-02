// The people on a goal and its tasks, in the goal's details. Ticking a task moves the goal's progress.
// canTick(task) says whether the signed-in person may tick that task: Admins and the owner any task,
// an involved employee only their own.
export default function GoalTasks({ goal, canTick, onToggle, togglingId, error }) {
  const assignees = goal.assignees || []
  const tasks = goal.tasks || []
  const done = tasks.filter((task) => task.is_done).length
  const ownerName = goal.employee?.user?.name || 'the owner'

  if (assignees.length === 0 && tasks.length === 0) return null

  return (
    <>
      {assignees.length > 0 && (
        <section aria-labelledby="goal-people-heading">
          <h3 id="goal-people-heading" className="text-sm font-semibold text-slate-900">Employees involved</h3>
          <ul className="mt-2 flex flex-wrap gap-2">
            {assignees.map((assignee) => (
              <li key={assignee.id} className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700">
                <i className="fa-solid fa-user text-slate-400" aria-hidden="true" />{assignee.employee?.user?.name || `Employee #${assignee.employee_id}`}
              </li>
            ))}
          </ul>
        </section>
      )}

      {tasks.length > 0 && (
        <section aria-labelledby="goal-tasks-heading">
          <div className="flex items-center justify-between">
            <h3 id="goal-tasks-heading" className="text-sm font-semibold text-slate-900">Tasks</h3>
            <span className="text-xs text-slate-400">{done} of {tasks.length} done</span>
          </div>
          {error && <p role="alert" className="mt-2 rounded-lg border border-red-200 bg-red-50 p-2 text-xs text-red-700">{error}</p>}
          <ul className="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200">
            {tasks.map((task) => {
              const allowed = canTick(task) && goal.status !== 'cancelled'
              const busy = togglingId === task.id

              return (
                <li key={task.id} className="flex items-center gap-3 p-3">
                  <button
                    type="button"
                    role="checkbox"
                    aria-checked={task.is_done}
                    aria-label={`${task.title}: ${task.is_done ? 'done' : 'not done'}`}
                    disabled={!allowed || togglingId !== null}
                    title={allowed ? (task.is_done ? 'Mark as not done' : 'Mark as done') : 'This task is assigned to someone else'}
                    onClick={() => onToggle(task)}
                    className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-md border text-xs transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-60 ${task.is_done ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-slate-300 bg-white text-transparent hover:border-brand-blue'}`}
                  >
                    <i className={`fa-solid ${busy ? 'fa-circle-notch animate-spin text-slate-400' : 'fa-check'}`} aria-hidden="true" />
                  </button>
                  <div className="min-w-0">
                    <p className={`text-sm font-medium ${task.is_done ? 'text-slate-400 line-through' : 'text-slate-900'}`}>{task.title}</p>
                    <p className="text-xs text-slate-500">
                      {task.employee?.user?.name || `${ownerName} (owner)`}
                      {task.is_done && task.done_at && ` · done ${new Date(task.done_at).toLocaleDateString()}`}
                    </p>
                  </div>
                </li>
              )
            })}
          </ul>
        </section>
      )}
    </>
  )
}
