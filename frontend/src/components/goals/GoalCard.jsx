import { goalProgress, goalUrgency, isGoalOverdue } from '../../lib/goals'

const statusStyles = {
  draft: 'bg-slate-100 text-slate-700',
  active: 'bg-blue-50 text-blue-700',
  completed: 'bg-emerald-50 text-emerald-700',
  cancelled: 'bg-red-50 text-red-700',
}

export default function GoalCard({ goal, canEdit, canDelete, onView, onEdit, onDelete, onRestore, onProgress }) {
  const progress = goalProgress(goal)
  const overdue = isGoalOverdue(goal)
  // A goal with tasks takes its progress from them: its button opens the tasks instead of a number field.
  const tasks = goal.tasks || []
  const hasTasks = tasks.length > 0
  const involved = goal.assignees?.length || 0
  const dueDate = goal.due_date ? new Date(String(goal.due_date).slice(0, 10) + 'T00:00:00').toLocaleDateString() : 'No due date'

  return (
    <article className="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0"><div className="flex flex-wrap items-center gap-2"><span className={`rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${statusStyles[goal.status] || statusStyles.draft}`}>{goal.status}</span>{overdue && <span className="rounded-full bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700"><i className="fa-solid fa-clock mr-1" aria-hidden="true" />Overdue</span>}{goal.archived_at && <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}</div><button type="button" onClick={() => onView(goal)} className="mt-3 block max-w-full text-left focus:outline-none focus:ring-2 focus:ring-blue-300"><h3 className="truncate text-base font-semibold text-slate-900 hover:text-brand-blue">{goal.title}</h3></button></div>
        <div className="flex flex-shrink-0 items-center gap-1"><button type="button" onClick={() => onView(goal)} aria-label={`View ${goal.title}`} title="View goal" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"><i className="fa-regular fa-eye" aria-hidden="true" /></button>{canEdit && !goal.archived_at && <button type="button" onClick={() => onEdit(goal)} aria-label={`Edit ${goal.title}`} title="Edit goal" className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"><i className="fa-regular fa-pen-to-square" aria-hidden="true" /></button>}{canDelete && !goal.archived_at && <button type="button" onClick={() => onDelete(goal)} aria-label={`Archive ${goal.title}`} title="Archive goal" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"><i className="fa-solid fa-box-archive" aria-hidden="true" /></button>}{canDelete && goal.archived_at && <button type="button" onClick={() => onRestore(goal)} aria-label={`Restore ${goal.title}`} title="Restore goal" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"><i className="fa-solid fa-rotate-left" aria-hidden="true" /></button>}</div>
      </div>

      <p className="mt-2 line-clamp-2 min-h-10 text-sm leading-5 text-slate-500">{goal.description || 'No description provided.'}</p>

      <div className="mt-4 grid grid-cols-2 gap-3 border-y border-slate-100 py-3 text-xs"><div><p className="font-medium text-slate-400">Owner</p><p className="mt-1 truncate font-semibold text-slate-700">{goal.employee?.user?.name || 'Unassigned'}</p></div><div><p className="font-medium text-slate-400">Due date</p><p className={`mt-1 font-semibold ${overdue ? 'text-red-700' : 'text-slate-700'}`}>{dueDate}</p></div></div>

      <div className="mt-4"><div className="flex items-center justify-between text-xs"><span className="font-semibold text-slate-700">Progress</span><span className="font-bold tabular-nums text-brand-blue">{progress}%</span></div><div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-label={`${goal.title} progress`} aria-valuemin="0" aria-valuemax="100" aria-valuenow={progress}><div className={`h-full rounded-full ${progress >= 100 ? 'bg-emerald-500' : 'bg-brand-blue'}`} style={{ width: `${Math.min(100, Math.max(0, progress))}%` }} /></div></div>

      {(hasTasks || involved > 0) && (
        <p className="mt-2 text-xs text-slate-500">
          {hasTasks && <><i className="fa-solid fa-list-check mr-1.5" aria-hidden="true" />{tasks.filter((task) => task.is_done).length} of {tasks.length} tasks done</>}
          {hasTasks && involved > 0 && <span className="mx-1.5 text-slate-300">|</span>}
          {involved > 0 && <><i className="fa-solid fa-users mr-1.5" aria-hidden="true" />{involved} involved</>}
        </p>
      )}

      <div className="mt-auto flex items-center justify-between gap-3 pt-5"><span className="text-xs text-slate-400">Urgency: <strong className={`rounded-full px-2 py-0.5 font-semibold ${goalUrgency(goal.weight).tone}`}>{goalUrgency(goal.weight).label}</strong></span><button type="button" onClick={() => (hasTasks ? onView(goal) : onProgress(goal))} disabled={goal.status === 'cancelled' || Boolean(goal.archived_at)} className="inline-flex items-center gap-2 rounded-lg bg-blue-50 px-3 py-2 text-xs font-semibold text-brand-blue hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:cursor-not-allowed disabled:opacity-50"><i className={`fa-solid ${hasTasks ? 'fa-list-check' : 'fa-arrow-trend-up'}`} aria-hidden="true" />{hasTasks ? 'Open tasks' : 'Update progress'}</button></div>
    </article>
  )
}
