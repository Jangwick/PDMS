const reviewStatusColors = {
  pending: 'bg-amber-50 text-amber-600',
  self_review: 'bg-blue-50 text-brand-blue',
  manager_review: 'bg-purple-50 text-purple-600',
  completed: 'bg-emerald-50 text-emerald-600',
}

export default function PerformanceReviewList({
  reviews,
  isLoading,
  onEdit,
  onDelete,
}) {
  const getEmployeeName = (review) => review.employee?.user?.name || `Employee #${review.employee_id}`

  return (
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
      <h2 className="text-base font-semibold text-slate-800 mb-4">Review List</h2>
      <div className="overflow-x-auto">
        <table className="w-full text-sm text-left">
          <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
            <tr>
              <th className="pb-3 pr-4">Employee</th>
              <th className="pb-3 pr-4">Manager</th>
              <th className="pb-3 pr-4">Cycle</th>
              <th className="pb-3 pr-4">Status</th>
              <th className="pb-3 pr-4">Score</th>
              <th className="pb-3">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {isLoading ? (
              <tr>
                <td colSpan="6" className="py-6 text-center text-slate-500">Loading...</td>
              </tr>
            ) : reviews?.data?.length === 0 ? (
              <tr>
                <td colSpan="6" className="py-6 text-center text-slate-500">No performance reviews found.</td>
              </tr>
            ) : (
              reviews?.data?.map((review) => (
                <tr key={review.id} className="hover:bg-slate-50">
                  <td className="py-3 pr-4 text-slate-800">{getEmployeeName(review)}</td>
                  <td className="py-3 pr-4 text-slate-600">{review.manager?.name || '-'}</td>
                  <td className="py-3 pr-4 text-slate-600">{review.cycle?.name || '-'}</td>
                  <td className="py-3 pr-4">
                    <span
                      className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                        reviewStatusColors[review.status] || 'bg-slate-100 text-slate-600'
                      }`}
                    >
                      {review.status?.replace('_', ' ') || 'pending'}
                    </span>
                  </td>
                  <td className="py-3 pr-4 text-slate-800">{review.overall_score ?? '-'}</td>
                  <td className="py-3">
                    <div className="flex items-center gap-1">
                      <button
                        onClick={() => onEdit(review)}
                        title="Edit"
                        aria-label="Edit"
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                      >
                        <i className="bi bi-pencil-square"></i>
                      </button>
                      <button
                        onClick={() => onDelete(review)}
                        title="Archive"
                        aria-label="Archive"
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-500 hover:bg-slate-100 hover:text-slate-900 transition-colors"
                      >
                        <i className="bi bi-archive"></i>
                      </button>
                    </div>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </div>
  )
}
