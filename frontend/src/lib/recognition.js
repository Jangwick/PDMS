export const recognitionStatuses = {
  pending: { label: 'Pending', tone: 'bg-amber-50 text-amber-600' },
  approved: { label: 'Approved', tone: 'bg-emerald-50 text-emerald-600' },
  rejected: { label: 'Rejected', tone: 'bg-red-50 text-red-600' },
}

export function recognitionStatusLabel(status) {
  return recognitionStatuses[status]?.label || status
}

export function recognitionStatusTone(status) {
  return recognitionStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}

export function formatDateTime(value) {
  if (!value) return ''
  const d = new Date(value)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function formatDate(value) {
  if (!value) return '-'
  return new Date(value).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
}

export function toDateTimeLocal(value) {
  if (!value) return ''
  const d = new Date(value)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}
