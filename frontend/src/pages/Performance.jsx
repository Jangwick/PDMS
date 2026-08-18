import { useMemo, useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const statusColors = {
  draft: 'bg-slate-100 text-slate-600',
  pending: 'bg-amber-50 text-amber-600',
  self_review: 'bg-blue-50 text-brand-blue',
  manager_review: 'bg-purple-50 text-purple-600',
  completed: 'bg-emerald-50 text-emerald-600',
}

export default function Performance() {
  const queryClient = useQueryClient()
  const { user } = useAuthStore()

  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState({
    performance_cycle_id: '',
    employee_id: '',
    status: 'pending',
    overall_score: '',
  })

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['performance-reviews'],
    queryFn: async () => {
      const { data } = await api.get('/performance-reviews')
      return data
    },
  })

  const { data: employees, isLoading: employeesLoading } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => {
      const { data } = await api.get('/employees?per_page=100')
      return data.data
    },
  })

  const employeeMap = useMemo(() => {
    const map = {}
    employees?.forEach((emp) => {
      map[emp.id] = emp
    })
    return map
  }, [employees])

  const cycles = useMemo(() => {
    const map = new Map()
    data?.data?.forEach((review) => {
      if (review.cycle) {
        map.set(review.cycle.id, review.cycle)
      }
    })
    return Array.from(map.values())
  }, [data])

  const createReview = useMutation({
    mutationFn: (payload) => api.post('/performance-reviews', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['performance-reviews'] })
      setShowForm(false)
      setForm({
        performance_cycle_id: '',
        employee_id: '',
        status: 'pending',
        overall_score: '',
      })
    },
  })

  const handleSubmit = (e) => {
    e.preventDefault()
    createReview.mutate({
      performance_cycle_id: Number(form.performance_cycle_id),
      employee_id: Number(form.employee_id),
      manager_id: user?.id,
      status: form.status,
      overall_score: form.overall_score === '' ? null : Number(form.overall_score),
    })
  }

  const getEmployeeName = (review) => {
    if (review.employee?.user?.name) {
      return review.employee.user.name
    }
    const emp = employeeMap[review.employee_id]
    return emp?.user?.name || `Employee #${review.employee_id}`
  }

  return (
    <MainLayout>
      <div className="flex justify-between items-center mb-6">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Performance Management</h1>
          <p className="text-sm text-slate-500 mt-1">
            Manage employee performance reviews and evaluation cycles.
          </p>
        </div>
        <button
          onClick={() => setShowForm(!showForm)}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          {showForm ? 'Cancel' : 'Add Review'}
        </button>
      </div>

      {showForm && (
        <form
          onSubmit={handleSubmit}
          className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6"
        >
          <h2 className="text-base font-semibold text-slate-800 mb-4">
            Create Performance Review
          </h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            {cycles.length > 0 ? (
              <select
                required
                value={form.performance_cycle_id}
                onChange={(e) =>
                  setForm({ ...form, performance_cycle_id: e.target.value })
                }
                className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
              >
                <option value="">Select cycle</option>
                {cycles.map((cycle) => (
                  <option key={cycle.id} value={cycle.id}>
                    {cycle.name}
                  </option>
                ))}
              </select>
            ) : (
              <input
                type="number"
                required
                placeholder="Performance cycle ID"
                value={form.performance_cycle_id}
                onChange={(e) =>
                  setForm({ ...form, performance_cycle_id: e.target.value })
                }
                className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
              />
            )}

            <select
              required
              value={form.employee_id}
              onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
              disabled={employeesLoading}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue disabled:opacity-70"
            >
              <option value="">Select employee</option>
              {employees?.map((emp) => (
                <option key={emp.id} value={emp.id}>
                  {emp.user?.name} ({emp.employee_code})
                </option>
              ))}
            </select>

            <select
              value={form.status}
              onChange={(e) => setForm({ ...form, status: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            >
              <option value="draft">Draft</option>
              <option value="pending">Pending</option>
              <option value="completed">Completed</option>
            </select>

            <input
              type="number"
              min="0"
              max="100"
              step="0.01"
              placeholder="Overall score"
              value={form.overall_score}
              onChange={(e) => setForm({ ...form, overall_score: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />

            <input
              type="text"
              readOnly
              value={`Manager: ${user?.name || 'Current user'}`}
              className="w-full px-3 py-2 bg-slate-100 border border-slate-200 rounded-lg text-sm text-slate-600 md:col-span-2 cursor-not-allowed"
            />
          </div>

          {createReview.isError && (
            <div className="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-600 text-sm flex items-center gap-2">
              <i className="fa-solid fa-circle-exclamation"></i>
              {createReview.error?.response?.data?.message ||
                'Failed to create performance review.'}
            </div>
          )}

          <button
            type="submit"
            disabled={
              createReview.isPending ||
              !form.performance_cycle_id ||
              !form.employee_id
            }
            className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
          >
            {createReview.isPending ? 'Saving...' : 'Save Review'}
          </button>
        </form>
      )}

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
                <th className="pb-3">Overall Score</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {isLoading ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">
                    Loading...
                  </td>
                </tr>
              ) : isError ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-red-500">
                    {error?.response?.data?.message || 'Error loading reviews.'}
                  </td>
                </tr>
              ) : data?.data?.length === 0 ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">
                    No performance reviews found.
                  </td>
                </tr>
              ) : (
                data?.data?.map((review) => (
                  <tr key={review.id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4 text-slate-800">
                      {getEmployeeName(review)}
                    </td>
                    <td className="py-3 pr-4 text-slate-600">
                      {review.manager?.name || '-'}
                    </td>
                    <td className="py-3 pr-4 text-slate-600">
                      {review.cycle?.name || '-'}
                    </td>
                    <td className="py-3 pr-4">
                      <span
                        className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                          statusColors[review.status] || 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {review.status || 'pending'}
                      </span>
                    </td>
                    <td className="py-3 text-slate-800">
                      {review.overall_score ?? '-'}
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
