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

// Course dates arrive as plain "YYYY-MM-DD". Noon keeps a time zone from showing the day before.
const courseDay = (value) => new Date(`${value}T12:00:00`)

export function formatCourseDate(value) {
  return value ? courseDay(value).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : ''
}

// "3 hr", "45 min" or "1 hr 30 min".
export function formatDuration(minutes) {
  if (!minutes) return null
  const hours = Math.floor(minutes / 60)
  const rest = minutes % 60
  return [hours ? `${hours} hr` : null, rest ? `${rest} min` : null].filter(Boolean).join(' ')
}

// Minutes between two "HH:MM" clock times, or 0 when either is missing or the end is not later.
export function minutesBetween(start, end) {
  if (!start || !end) return 0
  const [startHour, startMinute] = start.split(':').map(Number)
  const [endHour, endMinute] = end.split(':').map(Number)
  return Math.max(endHour * 60 + endMinute - (startHour * 60 + startMinute), 0)
}

// "09:00 AM to 11:00 AM" from the course's daily time slot ("HH:MM" or "HH:MM:SS").
export function formatCourseTimeSlot(course) {
  if (!course?.session_start_time || !course?.session_end_time) return ''
  const time = (value) => new Date(`1970-01-01T${value}`).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
  return `${time(course.session_start_time)} to ${time(course.session_end_time)}`
}

// A course has a session every day from its start date to its end date. They are worked out here, not stored.
export function courseSessionDays(course) {
  if (!course?.start_date || !course?.end_date) return []
  const days = []
  const day = courseDay(course.start_date)
  const last = courseDay(course.end_date)
  // ponytail: capped at a year of sessions; a longer course needs a calendar view, not a list.
  while (day <= last && days.length < 366) {
    days.push(new Date(day))
    day.setDate(day.getDate() + 1)
  }
  return days
}
