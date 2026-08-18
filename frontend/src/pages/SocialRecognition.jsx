import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

export default function SocialRecognition() {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['recognitions'],
    queryFn: async () => {
      const { data } = await api.get('/recognitions?per_page=100')
      return data
    },
  })

  return (
    <MainLayout>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-slate-800">Social Recognition</h1>
        <p className="text-sm text-slate-500 mt-1">
          Recognize employee contributions and manage recognition programs.
        </p>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Title</th>
                <th className="pb-3 pr-4">From</th>
                <th className="pb-3 pr-4">To</th>
                <th className="pb-3 pr-4">Points</th>
                <th className="pb-3 pr-4">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : isError ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-red-500">
                    {error?.response?.data?.message || 'Error loading recognitions.'}
                  </td>
                </tr>
              ) : data?.data?.length === 0 ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">No recognitions found.</td>
                </tr>
              ) : (
                data?.data?.map((item) => (
                  <tr key={item.id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4 font-medium text-slate-800">{item.title}</td>
                    <td className="py-3 pr-4 text-slate-600">{item.from_employee?.user?.name || '-'}</td>
                    <td className="py-3 pr-4 text-slate-600">{item.to_employee?.user?.name || '-'}</td>
                    <td className="py-3 pr-4 text-slate-600">{item.points ?? '-'}</td>
                    <td className="py-3 pr-4">
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                        item.status === 'approved' ? 'bg-emerald-50 text-emerald-600' :
                        item.status === 'rejected' ? 'bg-red-50 text-brand-red' :
                        'bg-amber-50 text-amber-600'
                      }`}>
                        {item.status || '-'}
                      </span>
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
