import { useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

const statusColors = {
  active: 'bg-emerald-50 text-emerald-600',
  inactive: 'bg-slate-100 text-slate-600',
  terminated: 'bg-red-50 text-brand-red',
}

export default function Employees() {
  const { data, isLoading } = useQuery({
    queryKey: ['employees'],
    queryFn: async () => {
      const { data } = await api.get('/employees?per_page=100')
      return data
    },
  })

  return (
    <MainLayout>
      <div className="flex justify-between items-center mb-6">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Employees</h1>
          <p className="text-sm text-slate-500 mt-1">Manage employee records and assignments.</p>
        </div>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Employee</th>
                <th className="pb-3 pr-4">Code</th>
                <th className="pb-3 pr-4">Department</th>
                <th className="pb-3 pr-4">Position</th>
                <th className="pb-3 pr-4">Hire Date</th>
                <th className="pb-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="6" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : data?.data?.length === 0 ? (
                <tr>
                  <td colSpan="6" className="py-6 text-center text-slate-500">No employees found.</td>
                </tr>
              ) : (
                data?.data?.map((emp) => (
                  <tr key={emp.id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4">
                      <div className="flex items-center gap-3">
                        <div className="w-8 h-8 rounded-full bg-brand-blue text-white flex items-center justify-center text-xs font-semibold">
                          {emp.user?.name?.charAt(0)}
                        </div>
                        <div>
                          <p className="font-medium text-slate-800">{emp.user?.name}</p>
                          <p className="text-xs text-slate-500">{emp.user?.email}</p>
                        </div>
                      </div>
                    </td>
                    <td className="py-3 pr-4 text-slate-600">{emp.employee_code}</td>
                    <td className="py-3 pr-4 text-slate-600">{emp.department?.name}</td>
                    <td className="py-3 pr-4 text-slate-600">{emp.job_position?.title}</td>
                    <td className="py-3 pr-4 text-slate-500">
                      {emp.hire_date ? new Date(emp.hire_date).toLocaleDateString() : '-'}
                    </td>
                    <td className="py-3">
                      <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusColors[emp.status] || 'bg-slate-100 text-slate-600'}`}>
                        {emp.status}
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
