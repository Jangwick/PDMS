import GoalTasks from './GoalTasks'
import { goalProgress, goalUrgency, isGoalOverdue } from '../../lib/goals'

const statusStyles = { draft: 'bg-slate-100 text-slate-700', active: 'bg-blue-50 text-blue-700', completed: 'bg-emerald-50 text-emerald-700', cancelled: 'bg-red-50 text-red-700' }

function Detail({ label, value, icon }) {
  return <div className="rounded-lg border border-slate-200 bg-slate-50 p-3"><p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-500"><i className={`fa-solid ${icon}`} aria-hidden="true" />{label}</p><p className="mt-2 text-sm font-medium text-slate-900">{value || '—'}</p></div>
}

export default function GoalDetails({ goal, isLoading, canEdit, canDelete, onEdit, onDelete, onRestore, onProgress, canTickTask, onToggleTask, togglingTaskId, taskError }) {
  if (isLoading || !goal) return <div className="space-y-3" aria-label="Loading goal details">{Array.from({ length: 5 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-lg bg-slate-100" />)}</div>

  const progress = goalProgress(goal)
  const overdue = isGoalOverdue(goal)
  const updates = Array.isArray(goal.updates) ? [...goal.updates].reverse() : []
  // A goal with tasks takes its progress from them, so there is nothing to type.
  const hasTasks = goal.tasks?.length > 0

  return (
    <div className="space-y-5">
      <section className="rounded-xl bg-brand-dark p-5 text-white"><div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"><div><div className="flex flex-wrap gap-2"><span className={`rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${statusStyles[goal.status] || statusStyles.draft}`}>{goal.status}</span>{overdue && <span className="rounded-full bg-red-500/20 px-2.5 py-1 text-xs font-semibold text-red-100">Overdue</span>}{goal.archived_at && <span className="rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold text-slate-200"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}</div><h3 className="mt-3 text-xl font-bold">{goal.title}</h3><p className="mt-2 max-w-xl text-sm leading-6 text-slate-300">{goal.description || 'No description provided.'}</p></div><div className="flex gap-2">{canEdit && !goal.archived_at && <button type="button" onClick={() => onEdit(goal)} className="rounded-lg border border-white/20 bg-white/10 px-3 py-2 text-xs font-semibold hover:bg-white/15"><i className="fa-regular fa-pen-to-square mr-2" aria-hidden="true" />Edit</button>}{canDelete && !goal.archived_at && <button type="button" onClick={() => onDelete(goal)} className="rounded-lg border border-amber-300/30 bg-amber-500/15 px-3 py-2 text-xs font-semibold text-amber-100 hover:bg-amber-500/25"><i className="fa-solid fa-box-archive mr-2" aria-hidden="true" />Archive</button>}{canDelete && goal.archived_at && <button type="button" onClick={() => onRestore(goal)} className="rounded-lg border border-white/20 bg-white/10 px-3 py-2 text-xs font-semibold hover:bg-white/15"><i className="fa-solid fa-rotate-left mr-2" aria-hidden="true" />Restore</button>}</div></div>
        <div className="mt-5"><div className="flex justify-between text-xs"><span className="font-semibold text-slate-300">Current progress</span><span className="font-bold">{progress}%</span></div><div className="mt-2 h-2 overflow-hidden rounded-full bg-white/10"><div className="h-full rounded-full bg-blue-400" style={{ width: `${progress}%` }} /></div>{hasTasks ? <p className="mt-3 text-xs text-slate-300"><i className="fa-solid fa-list-check mr-1.5" aria-hidden="true" />Progress follows the tasks below.</p> : <button type="button" onClick={() => onProgress(goal)} disabled={goal.status === 'cancelled' || Boolean(goal.archived_at)} className="mt-4 inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-xs font-semibold text-brand-dark disabled:opacity-50"><i className="fa-solid fa-arrow-trend-up" aria-hidden="true" />Add progress update</button>}</div>
      </section>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2"><Detail label="Owner" value={goal.employee?.user?.name} icon="fa-user" /><Detail label="Manager" value={goal.manager?.name} icon="fa-user-tie" /><Detail label="Due date" value={goal.due_date ? new Date(String(goal.due_date).slice(0, 10) + 'T00:00:00').toLocaleDateString() : 'No due date'} icon="fa-calendar-day" /><Detail label="Urgency" value={goalUrgency(goal.weight).label} icon="fa-scale-balanced" /></div>

      <GoalTasks goal={goal} canTick={canTickTask} onToggle={onToggleTask} togglingId={togglingTaskId} error={taskError} />

      <section aria-labelledby="goal-history-heading"><div className="flex items-center justify-between"><h3 id="goal-history-heading" className="text-sm font-semibold text-slate-900">Progress history</h3><span className="text-xs text-slate-400">{updates.length} updates</span></div>{updates.length === 0 ? <div className="mt-3 rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">No progress updates yet.</div> : <ol className="mt-4 space-y-4">{updates.map((update) => <li key={update.id} className="relative border-l-2 border-blue-100 pl-4"><span className="absolute -left-[5px] top-1.5 h-2 w-2 rounded-full bg-brand-blue" /><div className="flex flex-wrap items-center justify-between gap-2"><p className="text-sm font-semibold text-slate-900">{Number(update.progress_percent)}% complete</p><time className="text-xs text-slate-400">{new Date(update.created_at).toLocaleString()}</time></div><p className="mt-1 text-xs text-slate-500">{update.employee?.user?.name || 'Employee'}</p>{update.note && <p className="mt-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">{update.note}</p>}</li>)}</ol>}</section>
    </div>
  )
}
