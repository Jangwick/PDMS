export const courseCategories = ['Technical', 'Soft Skills', 'Leadership', 'Compliance', 'Onboarding']

export const courseStatuses = {
  published: { label: 'Published', tone: 'bg-emerald-50 text-emerald-600' },
  draft: { label: 'Draft', tone: 'bg-slate-100 text-slate-600' },
}

export const enrollmentStatuses = {
  enrolled: { label: 'Enrolled', tone: 'bg-blue-50 text-blue-600' },
  in_progress: { label: 'In Progress', tone: 'bg-amber-50 text-amber-600' },
  completed: { label: 'Completed', tone: 'bg-emerald-50 text-emerald-600' },
  dropped: { label: 'Dropped', tone: 'bg-red-50 text-red-600' },
}

export function formatDateTime(value) {
  if (!value) return 'TBD'
  const d = new Date(value)
  return d.toLocaleString(undefined, {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

export function courseStatusLabel(status) {
  return courseStatuses[status]?.label || status
}

export function courseStatusTone(status) {
  return courseStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}

export function enrollmentStatusLabel(status) {
  return enrollmentStatuses[status]?.label || status.replace('_', ' ')
}

export function enrollmentStatusTone(status) {
  return enrollmentStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}
