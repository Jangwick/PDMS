export function goalProgress(goal) {
  const updates = Array.isArray(goal?.updates) ? goal.updates : []
  return Number(updates.at(-1)?.progress_percent || 0)
}

export function isGoalOverdue(goal) {
  if (!goal?.due_date || ['completed', 'cancelled'].includes(goal.status)) return false
  return new Date(String(goal.due_date).slice(0, 10) + 'T23:59:59') < new Date()
}
