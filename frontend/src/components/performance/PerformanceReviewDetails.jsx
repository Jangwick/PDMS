import { assessmentTypes, feedbackTypes, reviewEmployeeName, reviewStatuses } from '../../lib/performance'
import PerformanceAssessorForm from './PerformanceAssessorForm'
import PerformanceFeedbackForm from './PerformanceFeedbackForm'

function Detail({ label, value, icon }) {
  return (
    <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
      <p className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-500">
        <i className={`fa-solid ${icon}`} aria-hidden="true" />
        {label}
      </p>
      <p className="mt-2 text-sm font-medium text-slate-900">{value || '—'}</p>
    </div>
  )
}

export default function PerformanceReviewDetails({
  review,
  isLoading,
  employees,
  canManage,
  onEdit,
  onDelete,
  onRestore,
  onAddFeedback,
  onAddAssessor,
  feedbackPending,
  assessorPending,
}) {
  if (isLoading || !review) {
    return (
      <div className="space-y-3" aria-label="Loading review details">
        {Array.from({ length: 5 }, (_, index) => (
          <div key={index} className="h-16 animate-pulse rounded-lg bg-slate-100" />
        ))}
      </div>
    )
  }

  const status = reviewStatuses[review.status] || reviewStatuses.pending
  const feedbackList = Array.isArray(review.feedbacks) ? review.feedbacks : []
  const assessorList = Array.isArray(review.assessors) ? review.assessors : []
  const learning = review.learning_summary
  const training = review.training_summary
  const recommendations = Array.isArray(review.recommendations) ? review.recommendations : []

  return (
    <div className="space-y-6">
      <section className="rounded-xl bg-brand-dark p-5 text-white">
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <span className={`rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${status.tone}`}>
                {status.label}
              </span>
              {review.overall_score !== null && review.overall_score !== undefined && (
                <span className="rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold text-white">
                  Score: {Number(review.overall_score).toFixed(2)}
                </span>
              )}
              {review.archived_at && (
                <span className="rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold text-slate-200">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            <h3 className="mt-3 text-xl font-bold">{reviewEmployeeName(review)}</h3>
            <p className="mt-2 max-w-xl text-sm leading-6 text-slate-300">
              {review.summary || 'No summary provided.'}
            </p>
          </div>
          {canManage && (
            <div className="flex gap-2">
              {!review.archived_at && (
                <button
                  type="button"
                  onClick={() => onEdit(review)}
                  className="rounded-lg border border-white/20 bg-white/10 px-3 py-2 text-xs font-semibold hover:bg-white/15"
                >
                  <i className="fa-regular fa-pen-to-square mr-2" aria-hidden="true" />
                  Edit
                </button>
              )}
              {review.archived_at ? (
                <button
                  type="button"
                  onClick={() => onRestore(review)}
                  className="rounded-lg border border-white/20 bg-white/10 px-3 py-2 text-xs font-semibold hover:bg-white/15"
                >
                  <i className="fa-solid fa-rotate-left mr-2" aria-hidden="true" />
                  Restore
                </button>
              ) : (
                <button
                  type="button"
                  onClick={() => onDelete(review)}
                  className="rounded-lg border border-amber-300/30 bg-amber-500/15 px-3 py-2 text-xs font-semibold text-amber-100 hover:bg-amber-500/25"
                >
                  <i className="fa-solid fa-box-archive mr-2" aria-hidden="true" />
                  Archive
                </button>
              )}
            </div>
          )}
        </div>
      </section>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <Detail label="Employee" value={review.employee?.user?.name} icon="fa-user" />
        <Detail label="Manager" value={review.manager?.name} icon="fa-user-tie" />
        <Detail label="Cycle" value={review.cycle?.name} icon="fa-calendar-day" />
        <Detail label="Overall score" value={review.overall_score !== null ? Number(review.overall_score).toFixed(2) : '—'} icon="fa-star" />
      </div>

      {(learning || training) && (
        <section aria-labelledby="evidence-heading" className="rounded-xl border border-slate-200 bg-white p-4">
          <h3 id="evidence-heading" className="text-sm font-semibold text-slate-900">
            <i className="fa-solid fa-graduation-cap mr-2 text-brand-blue" aria-hidden="true" />
            Learning &amp; training evidence
          </h3>
          <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <Detail label="Courses done" value={learning ? `${learning.courses_completed} (${learning.courses_in_progress} in progress)` : '—'} icon="fa-book-open" />
            <Detail label="Lessons done" value={learning ? String(learning.lessons_completed) : '—'} icon="fa-list-check" />
            <Detail label="Exam pass rate" value={learning?.exam_pass_rate === null || learning?.exam_pass_rate === undefined ? '—' : `${learning.exam_pass_rate}%`} icon="fa-file-circle-question" />
            <Detail label="Sessions attended" value={training ? `${training.sessions_attended} of ${training.sessions_scheduled}` : '—'} icon="fa-chalkboard-user" />
            <Detail label="Certificates" value={String((learning?.certificates ?? 0) + (training?.certificates ?? 0))} icon="fa-certificate" />
          </div>
        </section>
      )}

      {recommendations.length > 0 && (
        <section aria-labelledby="recommendations-heading">
          <div className="flex items-center justify-between">
            <h3 id="recommendations-heading" className="text-sm font-semibold text-slate-900">
              Development recommendations
            </h3>
            <span className="text-xs text-slate-400">{recommendations.length}</span>
          </div>
          <ul className="mt-3 space-y-2">
            {recommendations.map((rec) => (
              <li key={rec.id} className="flex items-start justify-between gap-3 rounded-lg border border-slate-200 bg-white p-3">
                <div className="min-w-0">
                  <p className="text-sm font-semibold text-slate-900">
                    {rec.title}
                    <span className="ml-2 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-brand-blue">
                      {rec.course_id ? 'Course' : rec.training_id ? 'Training' : rec.type}
                    </span>
                  </p>
                  <p className="mt-1 text-xs text-slate-500">{rec.reason}</p>
                </div>
                <span className="shrink-0 text-xs font-medium text-slate-400">
                  {rec.is_accepted ? 'Accepted' : rec.dismissed_at ? 'Dismissed' : 'Open'}
                </span>
              </li>
            ))}
          </ul>
        </section>
      )}

      <section aria-labelledby="assessors-heading">
        <div className="flex items-center justify-between">
          <h3 id="assessors-heading" className="text-sm font-semibold text-slate-900">
            Assessors
          </h3>
          <span className="text-xs text-slate-400">{assessorList.length}</span>
        </div>
        {assessorList.length === 0 ? (
          <div className="mt-3 rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
            No assessors assigned yet.
          </div>
        ) : (
          <ul className="mt-3 space-y-3">
            {assessorList.map((assessor) => {
              const type = assessmentTypes[assessor.assessment_type] || assessmentTypes.peer
              return (
                <li key={assessor.id} className="rounded-lg border border-slate-200 bg-white p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm font-semibold text-slate-900">{assessor.assessor?.name || 'Unknown'}</p>
                    <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${type.tone}`}>{type.label}</span>
                  </div>
                  {assessor.score !== null && assessor.score !== undefined && (
                    <p className="mt-1 text-sm text-slate-600">
                      Score: <strong>{Number(assessor.score).toFixed(2)}</strong>
                    </p>
                  )}
                  {assessor.comments && <p className="mt-2 text-sm text-slate-600">{assessor.comments}</p>}
                  {assessor.completed_at && (
                    <p className="mt-2 text-xs text-slate-400">
                      Completed {new Date(assessor.completed_at).toLocaleDateString()}
                    </p>
                  )}
                </li>
              )
            })}
          </ul>
        )}
        {canManage && !review.archived_at && (
          <PerformanceAssessorForm employees={employees} onSubmit={onAddAssessor} isPending={assessorPending} />
        )}
      </section>

      <section aria-labelledby="feedback-heading">
        <div className="flex items-center justify-between">
          <h3 id="feedback-heading" className="text-sm font-semibold text-slate-900">
            360° feedback
          </h3>
          <span className="text-xs text-slate-400">{feedbackList.length}</span>
        </div>
        {feedbackList.length === 0 ? (
          <div className="mt-3 rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
            No feedback submitted yet.
          </div>
        ) : (
          <ul className="mt-3 space-y-3">
            {feedbackList.map((feedback) => {
              const type = feedbackTypes[feedback.feedback_type] || feedbackTypes.general
              return (
                <li key={feedback.id} className="rounded-lg border border-slate-200 bg-white p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm font-semibold text-slate-900">
                      {feedback.is_anonymous ? 'Anonymous' : feedback.fromUser?.name || 'Unknown'} → {feedback.toUser?.name || 'Unknown'}
                    </p>
                    <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${type.tone}`}>{type.label}</span>
                  </div>
                  <p className="mt-2 text-sm text-slate-600">{feedback.content}</p>
                  <p className="mt-2 text-xs text-slate-400">{new Date(feedback.created_at).toLocaleString()}</p>
                </li>
              )
            })}
          </ul>
        )}
        {!review.archived_at && <PerformanceFeedbackForm review={review} onSubmit={onAddFeedback} isPending={feedbackPending} />}
      </section>
    </div>
  )
}
