import { Link } from 'react-router-dom'
import { enrollmentStatusLabel, enrollmentStatusTone, formatCourseDate, formatCourseTimeSlot } from '../../lib/learning'
import { examStatusTones } from '../../lib/exams'

export default function EnrollmentCard({ enrollment, canManage, onOpen, onCertificates, onRemove, onRestore }) {
  const isCompleted = enrollment.status === 'completed'

  return (
    <article className="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="text-sm font-semibold text-slate-900">{enrollment.employee?.user?.name || `Employee #${enrollment.employee_id}`}</h3>
          <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${enrollmentStatusTone(enrollment.status)}`}>
            {enrollmentStatusLabel(enrollment.status)}
          </span>
          {enrollment.certificate_granted_at && (
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-semibold text-white"><i className="fa-solid fa-award" aria-hidden="true" />Certified</span>
          )}
          {enrollment.exam_status && (
            <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ${examStatusTones[enrollment.exam_status]?.tone || 'bg-slate-100 text-slate-600'}`}>
              <i className="fa-solid fa-file-circle-question" aria-hidden="true" />{examStatusTones[enrollment.exam_status]?.label || enrollment.exam_status}
            </span>
          )}
          {enrollment.archived_at && (
            <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>
          )}
        </div>
        <p className="mt-1 text-sm text-slate-600">{enrollment.course?.title || '-'}</p>
        <p className="mt-0.5 text-xs text-slate-500">
          Enrolled {enrollment.enrolled_at ? new Date(enrollment.enrolled_at).toLocaleDateString() : '-'}
          {enrollment.completed_at && ` · Completed ${new Date(enrollment.completed_at).toLocaleDateString()}`}
        </p>
        {enrollment.course?.start_date && (
          <p className="mt-0.5 text-xs text-slate-500">
            <i className="fa-solid fa-calendar-days mr-1.5" aria-hidden="true" />
            Runs {formatCourseDate(enrollment.course.start_date)} to {formatCourseDate(enrollment.course.end_date)}
            {formatCourseTimeSlot(enrollment.course) && `, daily ${formatCourseTimeSlot(enrollment.course)}`}
          </p>
        )}
      </div>
      <div className="flex flex-wrap items-center gap-2 self-start sm:self-center">
        {/* An Admin decides on certificates from the course's list of enrolled employees;
            an employee only ever opens their own, once it has been granted. */}
        {canManage ? (
          <button type="button" onClick={() => onCertificates(enrollment.course || { id: enrollment.course_id })} className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
            <i className="fa-solid fa-award" aria-hidden="true" />Certificate
          </button>
        ) : enrollment.certificate_granted_at ? (
          <Link to={`/certificates/${enrollment.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
            <i className="fa-solid fa-award" aria-hidden="true" />Certificate
          </Link>
        ) : isCompleted ? (
          <span className="text-xs font-medium text-slate-500">Certificate pending approval</span>
        ) : null}
        {enrollment.status !== 'dropped' && (
          <button type="button" onClick={() => onOpen(enrollment)} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
            <i className="fa-solid fa-book-open" aria-hidden="true" />{isCompleted ? 'Review course' : 'Open course'}
          </button>
        )}
        {canManage && !enrollment.archived_at && (
          <button
            type="button"
            onClick={() => onRemove(enrollment)}
            aria-label="Archive enrollment"
            title="Archive enrollment"
            className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
          >
            <i className="fa-solid fa-box-archive" aria-hidden="true" />
          </button>
        )}
        {canManage && enrollment.archived_at && (
          <button
            type="button"
            onClick={() => onRestore(enrollment)}
            aria-label="Restore enrollment"
            title="Restore enrollment"
            className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
          >
            <i className="fa-solid fa-rotate-left" aria-hidden="true" />
          </button>
        )}
      </div>
    </article>
  )
}
