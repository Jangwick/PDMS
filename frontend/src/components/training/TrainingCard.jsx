import { useState } from 'react'
import { formatDateTime, formatTimeOnly, sessionStatusLabel, sessionStatusTone, attendanceLabel, attendanceTone } from '../../lib/trainings'

export default function TrainingCard({
  training,
  canManage,
  onEdit,
  onDelete,
  onAddSession,
  onEditSession,
  onDeleteSession,
  onAddAttendance,
}) {
  const [expanded, setExpanded] = useState(false)
  const [expandedSession, setExpandedSession] = useState(null)
  const sessions = training.sessions || []

  return (
    <article className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-base font-semibold text-slate-900">{training.title}</h3>
              <span
                className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                  training.is_mandatory ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-600'
                }`}
              >
                {training.is_mandatory ? 'Mandatory' : 'Optional'}
              </span>
            </div>
            <p className="mt-1 line-clamp-2 text-sm text-slate-500">{training.description || 'No description provided.'}</p>
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-chalkboard-user" aria-hidden="true" />
                {training.trainer || 'TBD'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-location-dot" aria-hidden="true" />
                {training.location || 'TBD'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-calendar-days" aria-hidden="true" />
                {sessions.length} {sessions.length === 1 ? 'session' : 'sessions'}
              </span>
            </div>
          </div>

          <div className="flex items-center gap-1">
            <button
              type="button"
              onClick={() => setExpanded((prev) => !prev)}
              aria-label={expanded ? 'Hide sessions' : 'View sessions'}
              title={expanded ? 'Hide sessions' : 'View sessions'}
              className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100"
            >
              <i className={`fa-solid ${expanded ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
            </button>
            {canManage && (
              <>
                <button
                  type="button"
                  onClick={() => onAddSession(training)}
                  aria-label={`Add session for ${training.title}`}
                  title="Add session"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-solid fa-circle-plus" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onEdit(training)}
                  aria-label={`Edit ${training.title}`}
                  title="Edit training"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onDelete(training)}
                  aria-label={`Delete ${training.title}`}
                  title="Delete training"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                >
                  <i className="fa-regular fa-trash-can" aria-hidden="true" />
                </button>
              </>
            )}
          </div>
        </div>
      </div>

      {expanded && (
        <div className="border-t border-slate-100 bg-slate-50 p-4">
          {sessions.length === 0 ? (
            <p className="py-4 text-center text-sm text-slate-500">No sessions scheduled.</p>
          ) : (
            <div className="space-y-3">
              {sessions.map((session) => {
                const isOpen = expandedSession === session.id
                const attendanceCount = session.attendances?.length || 0

                return (
                  <div key={session.id} className="rounded-lg border border-slate-200 bg-white p-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                      <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="text-sm font-semibold text-slate-800">{formatDateTime(session.start_time)}</span>
                          <span className="text-xs text-slate-500">to {formatTimeOnly(session.end_time)}</span>
                          <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${sessionStatusTone(session.status)}`}>
                            {sessionStatusLabel(session.status)}
                          </span>
                        </div>
                        <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                          {session.capacity > 0 && <span>Capacity: {session.capacity}</span>}
                          <span>
                            <i className="fa-solid fa-users mr-1" aria-hidden="true" />
                            {attendanceCount} {attendanceCount === 1 ? 'attendee' : 'attendees'}
                          </span>
                        </div>
                      </div>

                      <div className="flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => setExpandedSession(isOpen ? null : session.id)}
                          aria-label={isOpen ? 'Hide attendees' : 'View attendees'}
                          title={isOpen ? 'Hide attendees' : 'View attendees'}
                          className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100"
                        >
                          <i className={`fa-solid ${isOpen ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
                        </button>
                        {canManage && (
                          <>
                            <button
                              type="button"
                              onClick={() => onAddAttendance(session)}
                              aria-label="Mark attendance"
                              title="Mark attendance"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                            >
                              <i className="fa-solid fa-user-check" aria-hidden="true" />
                            </button>
                            <button
                              type="button"
                              onClick={() => onEditSession(training, session)}
                              aria-label="Edit session"
                              title="Edit session"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                            >
                              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                            </button>
                            <button
                              type="button"
                              onClick={() => onDeleteSession(training, session)}
                              aria-label="Delete session"
                              title="Delete session"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                            >
                              <i className="fa-regular fa-trash-can" aria-hidden="true" />
                            </button>
                          </>
                        )}
                      </div>
                    </div>

                    {isOpen && (
                      <div className="mt-3 border-t border-slate-100 pt-3">
                        {!session.attendances?.length ? (
                          <p className="py-2 text-center text-xs text-slate-500">No attendance records yet.</p>
                        ) : (
                          <ul className="space-y-1">
                            {session.attendances.map((att) => (
                              <li key={att.id} className="flex items-center justify-between rounded-lg px-2 py-1.5 hover:bg-slate-50">
                                <span className="text-sm text-slate-700">{att.employee?.user?.name || `Employee #${att.employee_id}`}</span>
                                <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${attendanceTone(att.status)}`}>
                                  {attendanceLabel(att.status)}
                                </span>
                              </li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )}
                  </div>
                )
              })}
            </div>
          )}
        </div>
      )}
    </article>
  )
}
