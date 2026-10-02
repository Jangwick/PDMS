import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { downloadCsv } from '../../lib/csv'
import { courseSessionDays, formatCourseDate, formatCourseTimeSlot } from '../../lib/learning'
import { attendanceStatuses } from '../../lib/trainings'

const tabs = [
  { key: 'today', label: 'Today', empty: 'No session today.' },
  { key: 'upcoming', label: 'Upcoming', empty: 'No upcoming sessions.' },
  { key: 'past', label: 'Past', empty: 'No past sessions yet.' },
]

const attendedStatuses = ['present', 'late']
const longDate = (day) => day.toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' })
// The key the server stores a session under: its calendar day.
const dateKey = (day) => `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`

// A day at one of the course's clock times ("HH:MM" or "HH:MM:SS"), or at the very end of the day.
function at(day, time) {
  const [hours, minutes] = time ? time.split(':').map(Number) : [23, 59]
  return new Date(day.getFullYear(), day.getMonth(), day.getDate(), hours, minutes, time ? 0 : 59)
}

// The "Sessions" tab of a course's pop-up: its daily sessions, split into today's, the ones still to
// come and the ones done. An Admin logs who attended each session that has started.
export default function CourseSessions({ course, canManage }) {
  const queryClient = useQueryClient()
  const [pickedTab, setPickedTab] = useState(null)
  // The session whose attendance sheet is open, and the marks being edited on it.
  const [sheet, setSheet] = useState(null)
  const [marks, setMarks] = useState({})

  const days = courseSessionDays(course)
  const { data: attendance, isLoading: attendanceLoading } = useQuery({
    queryKey: ['course-attendance', course.id],
    queryFn: async () => (await api.get(`/learning/courses/${course.id}/attendance`)).data,
    enabled: canManage && days.length > 0,
    staleTime: 0,
  })

  const save = useMutation({
    mutationFn: (payload) => api.post(`/learning/courses/${course.id}/attendance`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['course-attendance', course.id] })
      // The enrolled-employees summary counts attended sessions.
      queryClient.invalidateQueries({ queryKey: ['course-certificates', course.id] })
      setSheet(null)
    },
  })

  const now = new Date()
  const groups = { today: [], upcoming: [], past: [] }
  for (const day of days) {
    const session = { day, key: dateKey(day), starts: at(day, course.session_start_time), ends: at(day, course.session_end_time) }
    // A session is done once its end time has passed, even if that is earlier today.
    if (session.ends < now) groups.past.push(session)
    else if (day.toDateString() === now.toDateString()) groups.today.push(session)
    else groups.upcoming.push(session)
  }
  // The session that finished most recently comes first.
  groups.past.reverse()

  // Until a tab is picked, open on what matters now: today's session, else the next ones, else the past.
  const activeTab = pickedTab || (groups.today.length ? 'today' : groups.upcoming.length ? 'upcoming' : 'past')
  const timeSlot = formatCourseTimeSlot(course)
  const employees = attendance?.employees || []

  // session day -> { employee id -> status }
  const logged = {}
  for (const record of attendance?.records || []) {
    logged[record.session_date] = { ...logged[record.session_date], [record.employee_id]: record.status }
  }

  if (days.length === 0) {
    return (
      <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
        <i className="fa-solid fa-calendar-days text-2xl text-slate-300" aria-hidden="true" />
        <p className="mt-2 text-sm font-semibold text-slate-700">No sessions scheduled</p>
        <p className="mt-1 text-xs text-slate-500">Edit the course and set a start date and an end date. A session is then scheduled for every day in between.</p>
      </div>
    )
  }

  // One session's attendance list: every enrolled employee, marked or not.
  const exportSession = (session) => downloadCsv(`${course.title || 'Course'} - attendance ${session.key}.csv`, [
    ['Course', 'Session date', 'Time', 'Employee', 'Attendance'],
    ...employees.map((employee) => [
      course.title,
      session.key,
      timeSlot || 'All day',
      employee.name,
      attendanceStatuses[logged[session.key]?.[employee.employee_id]]?.label || 'Not marked',
    ]),
  ])

  const openSheet = (session) => {
    save.reset()
    setMarks(logged[session.key] || {})
    setSheet(session)
  }

  if (sheet) {
    const chosen = Object.keys(marks).length

    return (
      <div className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <button type="button" onClick={() => setSheet(null)} className="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-slate-900">
            <i className="fa-solid fa-arrow-left" aria-hidden="true" />All sessions
          </button>
          <button
            type="button"
            onClick={() => setMarks(Object.fromEntries(employees.map((employee) => [employee.employee_id, 'present'])))}
            disabled={employees.length === 0}
            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60"
          >
            <i className="fa-solid fa-check-double" aria-hidden="true" />Mark all present
          </button>
        </div>

        <div>
          <h3 className="text-base font-semibold text-slate-900">Attendance for {longDate(sheet.day)}</h3>
          <p className="text-xs text-slate-500">{timeSlot || 'All day'} · {chosen} of {employees.length} marked</p>
        </div>

        {save.error && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{save.error.response?.data?.message || 'The attendance could not be saved. Please try again.'}</p>}

        {employees.length === 0 ? (
          <p className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">No one is enrolled in this course yet, so there is nobody to mark.</p>
        ) : (
          <ul className="divide-y divide-slate-100 rounded-xl border border-slate-200">
            {employees.map((employee) => (
              <li key={employee.employee_id} className="flex flex-col gap-2 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-sm font-medium text-slate-800">{employee.name}</p>
                <div role="group" aria-label={`Attendance of ${employee.name}`} className="flex flex-wrap gap-1">
                  {Object.entries(attendanceStatuses).map(([status, { label, tone }]) => (
                    <button
                      key={status}
                      type="button"
                      aria-pressed={marks[employee.employee_id] === status}
                      onClick={() => setMarks({ ...marks, [employee.employee_id]: status })}
                      className={`rounded-full px-2.5 py-1 text-xs font-semibold ${marks[employee.employee_id] === status ? `${tone} ring-1 ring-current` : 'bg-slate-50 text-slate-500 hover:bg-slate-100'}`}
                    >
                      {label}
                    </button>
                  ))}
                </div>
              </li>
            ))}
          </ul>
        )}

        <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
          <button type="button" onClick={() => setSheet(null)} className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
          <button
            type="button"
            disabled={chosen === 0 || save.isPending}
            onClick={() => save.mutate({ session_date: sheet.key, records: Object.entries(marks).map(([employeeId, status]) => ({ employee_id: Number(employeeId), status })) })}
            className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-4 py-2 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
          >
            <i className={`fa-solid ${save.isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
            {save.isPending ? 'Saving...' : 'Save attendance'}
          </button>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <p className="text-sm text-slate-500">
        <i className="fa-solid fa-calendar-days mr-1.5" aria-hidden="true" />
        {days.length} daily {days.length === 1 ? 'session' : 'sessions'}, {formatCourseDate(course.start_date)} to {formatCourseDate(course.end_date)}
        {timeSlot && (
          <>
            <span className="mx-2 text-slate-300">|</span>
            <i className="fa-regular fa-clock mr-1.5" aria-hidden="true" />{timeSlot} each day
          </>
        )}
      </p>

      <div role="tablist" aria-label="Sessions by date" className="flex gap-1 rounded-lg bg-slate-100 p-1">
        {tabs.map((tab) => (
          <button
            key={tab.key}
            type="button"
            role="tab"
            id={`course-sessions-tab-${tab.key}`}
            aria-selected={activeTab === tab.key}
            aria-controls="course-sessions-panel"
            onClick={() => setPickedTab(tab.key)}
            className={`flex-1 rounded-md px-3 py-1.5 text-xs font-semibold transition ${activeTab === tab.key ? 'bg-white text-brand-blue shadow-sm' : 'text-slate-600 hover:text-slate-900'}`}
          >
            {tab.label}
            <span className={`ml-1.5 rounded-full px-1.5 py-0.5 text-[10px] ${activeTab === tab.key ? 'bg-blue-50 text-brand-blue' : 'bg-slate-200 text-slate-600'}`}>{groups[tab.key].length}</span>
          </button>
        ))}
      </div>

      <div id="course-sessions-panel" role="tabpanel" aria-labelledby={`course-sessions-tab-${activeTab}`}>
        {groups[activeTab].length === 0 ? (
          <p className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">{tabs.find((tab) => tab.key === activeTab).empty}</p>
        ) : (
          <ol className="max-h-96 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200">
            {groups[activeTab].map((session) => {
              const running = activeTab === 'today' && session.starts <= now
              const [label, tone] = activeTab === 'past'
                ? ['Done', 'bg-slate-100 text-slate-600']
                : running
                  ? ['In progress', 'bg-amber-50 text-amber-600']
                  : activeTab === 'today'
                    ? ['Later today', 'bg-blue-50 text-brand-blue']
                    : ['Scheduled', 'bg-blue-50 text-brand-blue']
              const sessionMarks = logged[session.key]
              const attended = sessionMarks ? Object.values(sessionMarks).filter((status) => attendedStatuses.includes(status)).length : 0

              return (
                <li key={session.key} className="flex flex-col gap-2 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                  <div className="min-w-0">
                    <p className="text-sm font-semibold text-slate-900">{longDate(session.day)}</p>
                    <p className="text-xs text-slate-500">
                      {timeSlot}
                      {/* Attendance belongs to sessions that have started; an Admin is the one who sees and logs it. */}
                      {canManage && activeTab !== 'upcoming' && !attendanceLoading && (
                        <span className={timeSlot ? 'ml-1.5' : ''}>
                          {timeSlot && '· '}
                          {sessionMarks ? `${attended} of ${Object.keys(sessionMarks).length} marked attended` : 'Attendance not logged'}
                        </span>
                      )}
                    </p>
                  </div>
                  <div className="flex shrink-0 flex-wrap items-center gap-2">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${tone}`}>{label}</span>
                    {canManage && activeTab !== 'upcoming' && (
                      <button type="button" onClick={() => openSheet(session)} disabled={attendanceLoading} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60">
                        <i className="fa-solid fa-user-check" aria-hidden="true" />{sessionMarks ? 'Edit attendance' : 'Log attendance'}
                      </button>
                    )}
                    {/* There is a list to export once attendance has been logged. */}
                    {canManage && sessionMarks && (
                      <button type="button" onClick={() => exportSession(session)} aria-label={`Export attendance of ${longDate(session.day)} as CSV`} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                        <i className="fa-solid fa-file-arrow-down" aria-hidden="true" />Export CSV
                      </button>
                    )}
                  </div>
                </li>
              )
            })}
          </ol>
        )}
      </div>

      <p className="text-xs text-slate-500">
        {course.has_ended
          ? 'This course has ended. Certificates can now be granted to employees who completed every lesson.'
          : 'Sessions are created automatically from the course dates. Certificates open once the last session is over.'}
      </p>
    </div>
  )
}
