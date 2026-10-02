export const sessionStatuses = {
  scheduled: { label: 'Scheduled', tone: 'bg-blue-50 text-brand-blue' },
  ongoing: { label: 'Ongoing', tone: 'bg-amber-50 text-amber-600' },
  completed: { label: 'Completed', tone: 'bg-emerald-50 text-emerald-600' },
  cancelled: { label: 'Cancelled', tone: 'bg-red-50 text-red-600' },
}

export const attendanceStatuses = {
  present: { label: 'Present', tone: 'bg-emerald-50 text-emerald-600' },
  absent: { label: 'Absent', tone: 'bg-red-50 text-red-600' },
  late: { label: 'Late', tone: 'bg-amber-50 text-amber-600' },
  excused: { label: 'Excused', tone: 'bg-slate-100 text-slate-600' },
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

export function formatTimeOnly(value) {
  if (!value) return ''
  const d = new Date(value)
  return d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
}

// The end of a session: just the time when it finishes the same day, the full date when it runs over several days.
export function formatSessionEnd(session) {
  const sameDay = new Date(session.start_time).toDateString() === new Date(session.end_time).toDateString()
  return sameDay ? formatTimeOnly(session.end_time) : formatDateTime(session.end_time)
}

export function toDateTimeLocal(value) {
  if (!value) return ''
  const d = new Date(value)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function sessionStatusLabel(status) {
  return sessionStatuses[status]?.label || status
}

export function sessionStatusTone(status) {
  return sessionStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}

export function attendanceLabel(status) {
  return attendanceStatuses[status]?.label || status
}

export function attendanceTone(status) {
  return attendanceStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}
