export function goalProgress(goal) {
  const updates = Array.isArray(goal?.updates) ? goal.updates : []
  return Math.round(Number(updates.at(-1)?.progress_percent || 0))
}

export function isGoalOverdue(goal) {
  if (!goal?.due_date || ['completed', 'cancelled'].includes(goal.status)) return false
  return new Date(String(goal.due_date).slice(0, 10) + 'T23:59:59') < new Date()
}

// Urgency is stored as a number from 0 to 100, which is also how much the goal counts in the
// "Goal progress" KPI. People pick a level instead of typing the number. The bands are the server's
// own (the urgency filter in GoalController): under 34 low, 34 to 66 medium, above 66 high.
export const goalUrgencies = [
  { key: 'low', label: 'Low', value: 25, tone: 'bg-slate-100 text-slate-700' },
  { key: 'medium', label: 'Medium', value: 50, tone: 'bg-amber-50 text-amber-700' },
  { key: 'high', label: 'High', value: 75, tone: 'bg-red-50 text-red-700' },
]

export function goalUrgency(weight) {
  const number = Number(weight || 0)
  return goalUrgencies[number > 66 ? 2 : number >= 34 ? 1 : 0]
}
