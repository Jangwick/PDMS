import { useState } from 'react'
import { Link } from 'react-router-dom'
import { formatDateTime, formatSessionEnd, sessionStatusLabel, sessionStatusTone, attendanceLabel, attendanceTone } from '../../lib/trainings'
import { downloadCsv } from '../../lib/csv'
import { examStatusTones } from '../../lib/exams'
import ExamCard from '../exam/ExamCard'
import ExamPanel from '../exam/ExamPanel'
import ConfirmDialog from '../ui/ConfirmDialog'

const attended = (attendance) => ['present', 'late'].includes(attendance.status)

const tabs = [
  { key: 'today', label: 'Today', empty: 'No session is running today.' },
  { key: 'upcoming', label: 'Upcoming', empty: 'No upcoming sessions.' },
  { key: 'past', label: 'Past', empty: 'No past sessions yet.' },
]

// Past once its end has passed; today while it is running or starts today (a session
// spanning weeks stays here for its whole run); upcoming otherwise.
function groupSessions(sessions) {
  const now = new Date()
  const endOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1)
  const groups = { today: [], upcoming: [], past: [] }

  for (const session of sessions) {
    if (session.has_ended || new Date(session.end_time) < now) groups.past.push(session)
    else if (new Date(session.start_time) < endOfToday) groups.today.push(session)
    else groups.upcoming.push(session)
  }

  const byStart = (a, b) => new Date(a.start_time) - new Date(b.start_time)
  groups.today.sort(byStart)
  groups.upcoming.sort(byStart)
  // The session that finished most recently comes first.
  groups.past.sort((a, b) => new Date(b.end_time) - new Date(a.end_time))

  return groups
}

// Attendance summary of one finished session, as a file the Admin can keep or print.
function exportSession(training, session) {
  const rows = (session.attendances || []).map((attendance) => [
    training.title,
    formatDateTime(session.start_time),
    formatDateTime(session.end_time),
    attendance.employee?.user?.name || `Employee #${attendance.employee_id}`,
    attendanceLabel(attendance.status),
    attendance.check_in ? formatDateTime(attendance.check_in) : '',
    attended(attendance) ? 'Yes' : 'No',
    attendance.certificate_granted_at ? formatDateTime(attendance.certificate_granted_at) : '',
  ])
  downloadCsv(`${training.title} - attendance ${new Date(session.end_time).toISOString().slice(0, 10)}.csv`, [
    ['Training', 'Session start', 'Session end', 'Employee', 'Attendance', 'Check-in', 'Eligible for certificate', 'Certificate granted'],
    ...rows,
  ])
}

// Modal body for one training: every session with the employees recorded on it.
// `canManage` is the Admin's full control; `canAttend` also covers the training's
// own trainer, who may mark attendance but not change sessions or certificates.
export default function TrainingSessions({ training, canManage, canAttend, canManageExams, showNotice, notice, onAddSession, onEditSession, onDeleteSession, onRestoreSession, onAddAttendance, onGrantCertificate, onRevokeCertificate, certificateBusyId }) {
  const sessions = training.sessions || []
  const groups = groupSessions(sessions)
  // Until a tab is picked, open on what matters now: today's sessions, else the next ones, else the past.
  const [pickedTab, setPickedTab] = useState(null)
  const activeTab = pickedTab || (groups.today.length ? 'today' : groups.upcoming.length ? 'upcoming' : 'past')
  const visibleSessions = groups[activeTab]
  // The attendance row whose certificate is being asked about in the confirm dialog.
  const [revoking, setRevoking] = useState(null)

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-500">
          <i className="fa-solid fa-chalkboard-user mr-1.5" aria-hidden="true" />{training.trainer_account?.name || training.trainer || 'Trainer to be decided'}
          <span className="mx-2 text-slate-300">|</span>
          <i className="fa-solid fa-location-dot mr-1.5" aria-hidden="true" />{training.location || 'Location to be decided'}
          {training.course?.title && (
            <>
              <span className="mx-2 text-slate-300">|</span>
              <i className="fa-solid fa-book-open mr-1.5" aria-hidden="true" />Course: {training.course.title}
            </>
          )}
        </p>
        {canManage && (
          <button type="button" onClick={() => onAddSession(training)} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">
            <i className="fa-solid fa-plus" aria-hidden="true" />Add session
          </button>
        )}
      </div>

      {/* Certificate results (e.g. "Exam not passed yet") land on the page notice;
          repeat it here so it is visible while this modal covers the page. */}
      {notice && (
        <div role="status" className={`flex items-center gap-2 rounded-lg px-3 py-2 text-sm ${notice.type === 'error' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700'}`}>
          <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
          {notice.message}
        </div>
      )}

      {sessions.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-calendar-days text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No sessions scheduled</p>
        </div>
      ) : (
        <div role="tablist" aria-label="Sessions by date" className="flex gap-1 rounded-lg bg-slate-100 p-1">
          {tabs.map((tab) => (
            <button
              key={tab.key}
              type="button"
              role="tab"
              id={`sessions-tab-${tab.key}`}
              aria-selected={activeTab === tab.key}
              aria-controls="sessions-panel"
              onClick={() => setPickedTab(tab.key)}
              className={`flex-1 rounded-md px-3 py-1.5 text-xs font-semibold transition ${activeTab === tab.key ? 'bg-white text-brand-blue shadow-sm' : 'text-slate-600 hover:text-slate-900'}`}
            >
              {tab.label}
              <span className={`ml-1.5 rounded-full px-1.5 py-0.5 text-[10px] ${activeTab === tab.key ? 'bg-blue-50 text-brand-blue' : 'bg-slate-200 text-slate-600'}`}>{groups[tab.key].length}</span>
            </button>
          ))}
        </div>
      )}

      {sessions.length > 0 && (
        <div id="sessions-panel" role="tabpanel" aria-labelledby={`sessions-tab-${activeTab}`} className="space-y-4">
          {visibleSessions.length === 0 && (
            <p className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">{tabs.find((tab) => tab.key === activeTab).empty}</p>
          )}
          {visibleSessions.map((session) => {
          const attendances = session.attendances || []
          // The server decides when a session is over (has_ended), so the page and the grant rule cannot disagree.
          const ended = session.has_ended
          const eligible = attendances.filter(attended)
          const certified = attendances.filter((attendance) => attendance.certificate_granted_at)

          return (
            <section key={session.id} className="overflow-hidden rounded-xl border border-slate-200" aria-label={`Session on ${formatDateTime(session.start_time)}`}>
              <div className="flex flex-col gap-3 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-semibold text-slate-900">{formatDateTime(session.start_time)}</span>
                    <span className="text-xs text-slate-500">to {formatSessionEnd(session)}</span>
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${sessionStatusTone(session.status)}`}>{sessionStatusLabel(session.status)}</span>
                    {session.archived_at && <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
                  </div>
                  <p className="mt-1 text-xs text-slate-500">
                    {attendances.length} {attendances.length === 1 ? 'employee' : 'employees'} recorded
                    {session.capacity > 0 && ` · capacity ${session.capacity}`}
                  </p>
                </div>
                {(canManage || canAttend) && !session.archived_at && (
                  <div className="flex shrink-0 items-center gap-1">
                    <button type="button" onClick={() => onAddAttendance(session)} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                      <i className="fa-solid fa-user-check" aria-hidden="true" />Mark attendance
                    </button>
                    {canManage && (
                    <>
                    <button type="button" onClick={() => onEditSession(training, session)} aria-label="Edit session" title="Edit session" className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50">
                      <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                    </button>
                    <button type="button" onClick={() => onDeleteSession(training, session)} aria-label="Archive session" title="Archive session" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                      <i className="fa-solid fa-box-archive" aria-hidden="true" />
                    </button>
                    </>
                    )}
                  </div>
                )}
                {canManage && session.archived_at && (
                  <button type="button" onClick={() => onRestoreSession(training, session)} aria-label="Restore session" title="Restore session" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                    <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                  </button>
                )}
              </div>

              {canManage && (
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3">
                  {ended ? (
                    <>
                      <dl className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                        {[['Attended', eligible.length], ['Did not attend', attendances.length - eligible.length], ['Certified', certified.length]].map(([label, value]) => (
                          <div key={label} className="flex items-center gap-1.5">
                            <dt>{label}</dt>
                            <dd className="font-bold text-slate-900">{value}</dd>
                          </div>
                        ))}
                      </dl>
                      <button type="button" onClick={() => exportSession(training, session)} disabled={attendances.length === 0} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60">
                        <i className="fa-solid fa-file-csv" aria-hidden="true" />Download summary (CSV)
                      </button>
                    </>
                  ) : (
                    <p className="text-xs text-slate-500">
                      <i className="fa-regular fa-clock mr-1.5" aria-hidden="true" />
                      {session.status === 'cancelled' ? 'Cancelled sessions do not lead to certificates.' : `Certificates and the attendance summary open after ${formatDateTime(session.end_time)}.`}
                    </p>
                  )}
                </div>
              )}

              {attendances.length === 0 ? (
                <p className="border-t border-slate-100 p-4 text-center text-xs text-slate-500">No attendance recorded for this session yet.</p>
              ) : (
                <table className="w-full text-left text-sm">
                  <thead className="border-t border-slate-200 text-[11px] uppercase tracking-wide text-slate-400">
                    <tr>
                      <th scope="col" className="px-4 py-2 font-semibold">Employee</th>
                      <th scope="col" className="px-4 py-2 font-semibold">Attendance</th>
                      {attendances.some((attendance) => attendance.exam_status) && <th scope="col" className="px-4 py-2 font-semibold">Exam</th>}
                      <th scope="col" className="px-4 py-2 text-right font-semibold">Certificate</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 border-t border-slate-100">
                    {attendances.map((attendance) => {
                      const name = attendance.employee?.user?.name || `Employee #${attendance.employee_id}`
                      const busy = certificateBusyId === attendance.id

                      return (
                        <tr key={attendance.id}>
                          <td className="px-4 py-2.5 font-medium text-slate-800">{name}</td>
                          <td className="px-4 py-2.5">
                            <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${attendanceTone(attendance.status)}`}>{attendanceLabel(attendance.status)}</span>
                          </td>
                          {attendances.some((item) => item.exam_status) && (
                            <td className="px-4 py-2.5">
                              {attendance.exam_status && (
                                <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-semibold ${examStatusTones[attendance.exam_status]?.tone || 'bg-slate-100 text-slate-600'}`}>
                                  {examStatusTones[attendance.exam_status]?.label || attendance.exam_status}
                                </span>
                              )}
                            </td>
                          )}
                          <td className="px-4 py-2.5 text-right">
                            {attendance.certificate_granted_at ? (
                              <span className="inline-flex items-center gap-3">
                                <Link to={`/certificates/training/${attendance.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:underline">
                                  <i className="fa-solid fa-award" aria-hidden="true" />View
                                </Link>
                                {canManage && !session.archived_at && (
                                  <button type="button" onClick={() => setRevoking(attendance)} disabled={certificateBusyId !== null} aria-label={`Revoke the certificate of ${name}`} className="text-xs font-semibold text-red-600 hover:underline disabled:opacity-60">
                                    {busy ? 'Revoking...' : 'Revoke'}
                                  </button>
                                )}
                              </span>
                            ) : !attended(attendance) ? (
                              <span className="text-xs text-slate-400">Not eligible</span>
                            ) : !ended ? (
                              <span className="text-xs text-slate-400">After the session ends</span>
                            ) : attendance.exam_status && attendance.exam_status !== 'passed' ? (
                              <span className="text-xs text-slate-400">{attendance.exam_status === 'failed' ? 'Exam failed — retake first' : 'Pass the exam first'}</span>
                            ) : canManage && !session.archived_at ? (
                              <button type="button" onClick={() => onGrantCertificate(attendance)} disabled={certificateBusyId !== null} aria-label={`Grant a certificate to ${name}`} className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 disabled:opacity-60">
                                <i className={`fa-solid ${busy ? 'fa-circle-notch animate-spin' : 'fa-award'}`} aria-hidden="true" />{busy ? 'Granting...' : 'Grant'}
                              </button>
                            ) : (
                              <span className="text-xs text-slate-500">Pending approval</span>
                            )}
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              )}
            </section>
          )
          })}
        </div>
      )}

      {/* Exams sit in the same view as the sessions they certify: the Admin and
          owner-trainer get the manage panel, everyone else the taker card. */}
      {canManageExams && !training.archived_at ? (
        <section className="rounded-xl border border-slate-200 bg-white p-4" aria-label="Exams">
          <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
            <i className="fa-solid fa-file-circle-question text-violet-600" aria-hidden="true" />Exams
          </h3>
          <div className="mt-3">
            <ExamPanel examinableType="training" examinable={training} showNotice={showNotice} />
          </div>
        </section>
      ) : (
        !canManage && !canAttend && <ExamCard examinableType="training" examinableId={training.id} />
      )}

      <ConfirmDialog
        isOpen={!!revoking}
        onClose={() => setRevoking(null)}
        onConfirm={() => onRevokeCertificate(revoking)}
        title="Revoke certificate"
        message={`Revoke ${revoking?.employee?.user?.name || `Employee #${revoking?.employee_id}`}'s certificate? They'll need to earn it again.`}
        confirmLabel="Revoke"
        cancelLabel="Cancel"
        variant="danger"
      />
    </div>
  )
}
