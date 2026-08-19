export const reviewStatuses = {
  pending: { label: 'Pending', tone: 'bg-amber-50 text-amber-600' },
  self_review: { label: 'Self review', tone: 'bg-blue-50 text-blue-600' },
  manager_review: { label: 'Manager review', tone: 'bg-purple-50 text-purple-600' },
  completed: { label: 'Completed', tone: 'bg-emerald-50 text-emerald-600' },
}

export const cycleStatuses = {
  planning: { label: 'Planning', tone: 'bg-slate-100 text-slate-600' },
  active: { label: 'Active', tone: 'bg-emerald-50 text-emerald-600' },
  closed: { label: 'Closed', tone: 'bg-blue-50 text-blue-600' },
}

export const feedbackTypes = {
  positive: { label: 'Positive', tone: 'bg-emerald-50 text-emerald-600' },
  constructive: { label: 'Constructive', tone: 'bg-amber-50 text-amber-600' },
  general: { label: 'General', tone: 'bg-slate-100 text-slate-600' },
}

export const assessmentTypes = {
  self: { label: 'Self', tone: 'bg-blue-50 text-blue-600' },
  manager: { label: 'Manager', tone: 'bg-purple-50 text-purple-600' },
  peer: { label: 'Peer', tone: 'bg-emerald-50 text-emerald-600' },
}

export function reviewEmployeeName(review) {
  return review?.employee?.user?.name || `Employee #${review?.employee_id}`
}

export function cycleDateRange(cycle) {
  const start = cycle?.start_date ? new Date(cycle.start_date).toLocaleDateString() : '-'
  const end = cycle?.end_date ? new Date(cycle.end_date).toLocaleDateString() : '-'
  return `${start} – ${end}`
}
