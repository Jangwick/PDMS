import { enrollmentStatusLabel, enrollmentStatusTone } from '../../lib/learning'

export default function EnrollmentCard({ enrollment, onRemove }) {
  return (
    <article className="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="text-sm font-semibold text-slate-900">{enrollment.employee?.user?.name || `Employee #${enrollment.employee_id}`}</h3>
          <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${enrollmentStatusTone(enrollment.status)}`}>
            {enrollmentStatusLabel(enrollment.status)}
          </span>
        </div>
        <p className="mt-1 text-sm text-slate-600">{enrollment.course?.title || '-'}</p>
        <p className="mt-0.5 text-xs text-slate-500">
          Enrolled {enrollment.enrolled_at ? new Date(enrollment.enrolled_at).toLocaleDateString() : '-'}
          {enrollment.completed_at && ` · Completed ${new Date(enrollment.completed_at).toLocaleDateString()}`}
        </p>
      </div>
      <button
        type="button"
        onClick={() => onRemove(enrollment)}
        aria-label="Remove enrollment"
        title="Remove enrollment"
        className="flex h-8 w-8 items-center justify-center self-start rounded-lg text-red-600 hover:bg-red-50 sm:self-center"
      >
        <i className="fa-regular fa-trash-can" aria-hidden="true" />
      </button>
    </article>
  )
}
