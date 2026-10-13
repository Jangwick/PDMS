import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { enrollmentStatusLabel, enrollmentStatusTone, formatCourseDate } from '../../lib/learning'
import { downloadCsv } from '../../lib/csv'
import ConfirmDialog from '../ui/ConfirmDialog'

const formatDate = (value) => (value ? new Date(value).toLocaleDateString() : '-')

// Admin view of one course: who is enrolled, how far each has got, and the decision to certify.
export default function CourseCertificates({ courseId }) {
  const queryClient = useQueryClient()
  const { data, isLoading, error } = useQuery({
    queryKey: ['course-certificates', courseId],
    queryFn: async () => (await api.get(`/learning/courses/${courseId}/enrollments`)).data,
    staleTime: 0,
  })

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['course-certificates', courseId] })
    queryClient.invalidateQueries({ queryKey: ['learning-enrollments'] })
  }
  const grant = useMutation({ mutationFn: (enrollmentId) => api.post(`/learning/enrollments/${enrollmentId}/certificate`), onSuccess: refresh })
  const revoke = useMutation({ mutationFn: (enrollmentId) => api.delete(`/learning/enrollments/${enrollmentId}/certificate`), onSuccess: refresh })
  const busyId = grant.isPending ? grant.variables : revoke.isPending ? revoke.variables : null
  const failure = grant.error || revoke.error
  // The enrollment whose certificate is being asked about in the confirm dialog.
  const [revoking, setRevoking] = useState(null)

  if (isLoading) {
    return <div className="space-y-3" aria-busy="true">{Array.from({ length: 4 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-lg bg-slate-100" />)}</div>
  }

  if (error || !data) {
    return <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error?.response?.data?.message || 'Could not load the enrolled employees. Please try again.'}</p>
  }

  const enrollments = data.enrollments || []
  const completed = enrollments.filter((enrollment) => enrollment.status === 'completed').length
  const certified = enrollments.filter((enrollment) => enrollment.certificate_granted_at).length
  const course = data.course || {}
  // A course with an end date only opens for certificates once that date has passed.
  const stillRunning = !!course.end_date && !course.has_ended

  const exportSummary = () => downloadCsv(`${course.title || 'Course'} - progress summary.csv`, [
    ['Course', 'Employee', 'Status', 'Lessons completed', 'Total lessons', 'Progress %', 'Sessions attended', 'Sessions in course', 'Enrolled', 'Completed', 'Certificate granted'],
    ...enrollments.map((enrollment) => [
      course.title,
      enrollment.employee_name || `Employee #${enrollment.employee_id}`,
      enrollmentStatusLabel(enrollment.status),
      enrollment.completed_lessons,
      data.total_lessons,
      enrollment.progress_percent,
      enrollment.sessions_attended,
      data.sessions_total,
      formatDate(enrollment.enrolled_at),
      enrollment.completed_at ? formatDate(enrollment.completed_at) : '',
      enrollment.certificate_granted_at ? formatDate(enrollment.certificate_granted_at) : '',
    ]),
  ])

  return (
    <div className="space-y-4">
      <dl className="grid grid-cols-3 gap-3 text-center">
        {[['Enrolled', enrollments.length], ['Completed', completed], ['Certified', certified]].map(([label, value]) => (
          <div key={label} className="rounded-lg bg-slate-50 p-3">
            <dt className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{label}</dt>
            <dd className="mt-1 text-xl font-bold text-slate-900">{value}</dd>
          </div>
        ))}
      </dl>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-xs text-slate-500">
          <i className={`fa-regular ${stillRunning ? 'fa-clock' : 'fa-circle-check'} mr-1.5`} aria-hidden="true" />
          {!course.end_date
            ? 'This course has no end date, so certificates can be granted as soon as an employee completes it.'
            : stillRunning
              ? `This course runs until ${formatCourseDate(course.end_date)}. Certificates can be granted once its last session is over, to employees who finished every lesson and attended every session.`
              : `This course ended on ${formatCourseDate(course.end_date)}. Employees who finished every lesson and attended every session can be certified.`}
        </p>
        <button type="button" onClick={exportSummary} disabled={enrollments.length === 0} className="inline-flex shrink-0 items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60">
          <i className="fa-solid fa-file-csv" aria-hidden="true" />Download summary (CSV)
        </button>
      </div>

      {failure && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{failure.response?.data?.message || 'That did not work. Please try again.'}</p>}

      {enrollments.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-user-graduate text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No one is enrolled in this course yet</p>
        </div>
      ) : (
        <ul className="divide-y divide-slate-100 rounded-xl border border-slate-200">
          {enrollments.map((enrollment) => {
            const isCompleted = enrollment.status === 'completed'
            const busy = busyId === enrollment.id

            return (
              <li key={enrollment.id} className="p-4">
                <div className="flex flex-wrap items-center gap-2">
                  <p className="font-semibold text-slate-900">{enrollment.employee_name || `Employee #${enrollment.employee_id}`}</p>
                  <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${enrollmentStatusTone(enrollment.status)}`}>{enrollmentStatusLabel(enrollment.status)}</span>
                  {enrollment.certificate_granted_at && <span className="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-semibold text-white"><i className="fa-solid fa-award" aria-hidden="true" />Certified</span>}
                </div>

                <div className="mt-2">
                  <div className="mb-1 flex items-center justify-between text-xs">
                    <span className="text-slate-500">
                      {isCompleted
                        ? `Completed ${formatDate(enrollment.completed_at)}`
                        : `${enrollment.completed_lessons} of ${data.total_lessons} lessons · enrolled ${formatDate(enrollment.enrolled_at)}`}
                    </span>
                    <span className="font-semibold text-slate-700">{enrollment.progress_percent}%</span>
                  </div>
                  <div className="h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={enrollment.progress_percent} aria-valuemin={0} aria-valuemax={100} aria-label={`Progress of ${enrollment.employee_name}`}>
                    <div className={`h-full rounded-full ${isCompleted ? 'bg-emerald-500' : 'bg-brand-blue'}`} style={{ width: `${enrollment.progress_percent}%` }} />
                  </div>
                </div>

                {data.sessions_total > 0 && (
                  <p className="mt-1.5 text-xs text-slate-500">
                    <i className="fa-solid fa-user-check mr-1.5" aria-hidden="true" />
                    Attended {enrollment.sessions_attended} of {data.sessions_total} {data.sessions_total === 1 ? 'session' : 'sessions'}
                    {data.sessions_logged < data.sessions_total && ` · attendance logged for ${data.sessions_logged}`}
                  </p>
                )}

                <div className="mt-3 flex flex-wrap items-center gap-2">
                  {enrollment.certificate_granted_at ? (
                    <>
                      <Link to={`/certificates/${enrollment.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                        <i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" />View certificate
                      </Link>
                      <span className="text-xs text-slate-500">Granted {formatDate(enrollment.certificate_granted_at)}</span>
                      <button type="button" onClick={() => setRevoking(enrollment)} disabled={busyId !== null} className="ml-auto rounded-lg px-2 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">{busy ? 'Revoking...' : 'Revoke'}</button>
                    </>
                  ) : enrollment.certificate_blocker ? (
                    // The server decides: the course is over, every lesson is done and every session was attended.
                    <p className="text-xs text-slate-400">Not eligible yet: {enrollment.certificate_blocker}</p>
                  ) : (
                    <button type="button" onClick={() => grant.mutate(enrollment.id)} disabled={busyId !== null} className="inline-flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 disabled:opacity-60">
                      <i className={`fa-solid ${busy ? 'fa-circle-notch animate-spin' : 'fa-award'}`} aria-hidden="true" />{busy ? 'Granting...' : 'Grant certificate'}
                    </button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}

      <ConfirmDialog
        isOpen={!!revoking}
        onClose={() => setRevoking(null)}
        onConfirm={() => revoke.mutate(revoking.id)}
        title="Revoke certificate"
        message={`Revoke ${revoking?.employee_name || `Employee #${revoking?.employee_id}`}'s certificate? They'll need to earn it again.`}
        confirmLabel="Revoke"
        cancelLabel="Cancel"
        variant="danger"
      />
    </div>
  )
}
