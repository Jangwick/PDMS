import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

export default function SuccessionPlanning() {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['succession-positions'],
    queryFn: async () => {
      const { data } = await api.get('/succession-positions?per_page=100')
      return data
    },
  })

  return (
    <MainLayout>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-slate-800">Succession Planning</h1>
        <p className="text-sm text-slate-500 mt-1">
          Track critical positions and identify future successors.
        </p>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Position</th>
                <th className="pb-3 pr-4">Urgency</th>
                <th className="pb-3 pr-4">Status</th>
                <th className="pb-3 pr-4">Target Date</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : isError ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-red-500">
                    {error?.response?.data?.message || 'Error loading succession positions.'}
                  </td>
                </tr>
              ) : data?.data?.length === 0 ? (
                <tr>
                  <td colSpan="4" className="py-6 text-center text-slate-500">No succession positions found.</td>
                </tr>
              ) : (
                data?.data?.map((item) => (
                  <tr key={item.id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4 font-medium text-slate-800">{item.job_position?.title || '-'}</td>
                    <td className="py-3 pr-4 text-slate-600 capitalize">{item.urgency || '-'}</td>
                    <td className="py-3 pr-4">
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                        item.status === 'active' ? 'bg-emerald-50 text-emerald-600' :
                        item.status === 'filled' ? 'bg-blue-50 text-brand-blue' :
                        item.status === 'closed' ? 'bg-slate-100 text-slate-600' :
                        'bg-amber-50 text-amber-600'
                      }`}>
                        {item.status || '-'}
                      </span>
                    </td>
                    <td className="py-3 pr-4 text-slate-600">
                      {item.target_date ? new Date(item.target_date).toLocaleDateString() : '-'}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </MainLayout>
  )
}
