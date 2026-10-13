const cycleStatusColors = {
  planning: 'bg-slate-100 text-slate-600',
  active: 'bg-emerald-50 text-emerald-600',
  closed: 'bg-blue-50 text-brand-blue',
}

export default function PerformanceCycleList({
  cycles,
  isLoading,
  onEdit,
  onDelete,
}) {
  return (
    <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
      <h2 className="text-base font-semibold text-slate-800 mb-4">Cycle List</h2>
      <div className="overflow-x-auto">
        <table className="w-full text-sm text-left">
          <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
            <tr>
              <th className="pb-3 pr-4">Name</th>
              <th className="pb-3 pr-4">Start Date</th>
              <th className="pb-3 pr-4">End Date</th>
              <th className="pb-3 pr-4">Status</th>
              <th className="pb-3">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {isLoading ? (
              <tr>
                <td colSpan="5" className="py-6 text-center text-slate-500">Loading...</td>
              </tr>
            ) : cycles?.data?.length === 0 ? (
              <tr>
                <td colSpan="5" className="py-6 text-center text-slate-500">No performance cycles found.</td>
              </tr>
            ) : (
              cycles?.data?.map((cycle) => (
                <tr key={cycle.id} className="hover:bg-slate-50">
                  <td className="py-3 pr-4 font-medium text-slate-800">{cycle.name}</td>
                  <td className="py-3 pr-4 text-slate-600">
                    {cycle.start_date ? new Date(cycle.start_date).toLocaleDateString() : '-'}
                  </td>
                  <td className="py-3 pr-4 text-slate-600">
                    {cycle.end_date ? new Date(cycle.end_date).toLocaleDateString() : '-'}
                  </td>
                  <td className="py-3 pr-4">
                    <span
                      className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                        cycleStatusColors[cycle.status] || 'bg-slate-100 text-slate-600'
                      }`}
                    >
                      {cycle.status}
                    </span>
                  </td>
                  <td className="py-3">
                    <div className="flex items-center gap-1">
                      <button
                        onClick={() => onEdit(cycle)}
                        title="Edit"
                        aria-label="Edit"
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                      >
                        <i className="bi bi-pencil-square"></i>
                      </button>
                      <button
                        onClick={() => onDelete(cycle)}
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
