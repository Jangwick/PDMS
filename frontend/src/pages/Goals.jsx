import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import Pagination from '../components/ui/Pagination'
import { api } from '../lib/api'

const statusColors = {
  draft: 'bg-slate-100 text-slate-600',
  active: 'bg-blue-50 text-brand-blue',
  completed: 'bg-emerald-50 text-emerald-600',
  cancelled: 'bg-red-50 text-brand-red',
}

const emptyForm = { title: '', description: '', employee_id: '', status: 'active', due_date: '', weight: '' }

export default function Goals() {
  const queryClient = useQueryClient()
  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState(emptyForm)
  const [progressForm, setProgressForm] = useState({ goalId: null, progress: '', note: '' })
  const [page, setPage] = useState(1)

  const { data: goals, isLoading: goalsLoading } = useQuery({
    queryKey: ['goals', page],
    queryFn: async () => {
      const { data } = await api.get(`/goals?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const { data: employees } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => {
      const { data } = await api.get('/employees?per_page=100')
      return data.data
    },
  })

  const createGoal = useMutation({
    mutationFn: (payload) => api.post('/goals', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['goals'] })
      setShowForm(false)
      setForm(emptyForm)
    },
  })

  const addUpdate = useMutation({
    mutationFn: ({ goalId, payload }) => api.post(`/goals/${goalId}/updates`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['goals'] })
      setProgressForm({ goalId: null, progress: '', note: '' })
    },
  })

  const handleSubmit = (e) => {
    e.preventDefault()
    createGoal.mutate({
      ...form,
      weight: Number(form.weight) || 0,
      employee_id: Number(form.employee_id),
    })
  }

  const handleProgressSubmit = (e) => {
    e.preventDefault()
    addUpdate.mutate({
      goalId: progressForm.goalId,
      payload: {
        employee_id: goals?.data?.find((g) => g.id === progressForm.goalId).employee_id,
        progress_percent: Number(progressForm.progress),
        note: progressForm.note,
      },
    })
  }

  return (
    <MainLayout>
      <div className="flex justify-between items-center mb-6">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Goals</h1>
          <p className="text-sm text-slate-500 mt-1">Track SMART goals and progress.</p>
        </div>
        <button
          onClick={() => setShowForm(true)}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          Add Goal
        </button>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-slate-800 mb-4">Goal List</h2>
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Title</th>
                <th className="pb-3 pr-4">Employee</th>
                <th className="pb-3 pr-4">Status</th>
                <th className="pb-3 pr-4">Due Date</th>
                <th className="pb-3 pr-4">Progress</th>
                <th className="pb-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {goalsLoading ? (
                <tr>
                  <td colSpan="6" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : goals?.data?.length === 0 ? (
                <tr>
                  <td colSpan="6" className="py-6 text-center text-slate-500">No goals found.</td>
                </tr>
              ) : (
                goals?.data?.map((goal) => {
                  const latest = goal.updates?.length
                    ? goal.updates[goal.updates.length - 1]
                    : null
                  const progress = latest?.progress_percent || 0

                  return (
                    <tr key={goal.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">{goal.title}</td>
                      <td className="py-3 pr-4 text-slate-600">{goal.employee?.user?.name}</td>
                      <td className="py-3 pr-4">
                        <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusColors[goal.status]}`}>
                          {goal.status}
                        </span>
                      </td>
                      <td className="py-3 pr-4 text-slate-500">{goal.due_date ? new Date(goal.due_date).toLocaleDateString() : '-'}</td>
                      <td className="py-3 pr-4">
                        <div className="w-24 h-2 bg-slate-200 rounded-full overflow-hidden">
                          <div className="h-full bg-brand-blue" style={{ width: `${progress}%` }}></div>
                        </div>
                        <span className="text-xs text-slate-500">{progress}%</span>
                      </td>
                      <td className="py-3">
                        <button
                          onClick={() => setProgressForm({ goalId: goal.id, progress: '', note: '' })}
                          title="Update Progress"
                          aria-label="Update Progress"
                          className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                        >
                          <i className="bi bi-arrow-up-circle"></i>
                        </button>
                      </td>
                    </tr>
                  )
                })
              )}
            </tbody>
          </table>
        </div>
        <Pagination
          currentPage={goals?.current_page || 1}
          lastPage={goals?.last_page || 1}
          total={goals?.total || 0}
          from={goals?.from || 0}
          to={goals?.to || 0}
          onPageChange={setPage}
        />
      </div>

      {/* Add Goal Modal */}
      <Modal isOpen={showForm} onClose={() => setShowForm(false)} title="Create Goal">
        <form onSubmit={handleSubmit}>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <input
              required
              placeholder="Goal title"
              value={form.title}
              onChange={(e) => setForm({ ...form, title: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <select
              required
              value={form.employee_id}
              onChange={(e) => setForm({ ...form, employee_id: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            >
              <option value="">Assign to employee</option>
              {employees?.map((emp) => (
                <option key={emp.id} value={emp.id}>
                  {emp.user?.name} ({emp.employee_code})
                </option>
              ))}
            </select>
            <input
              type="date"
              value={form.due_date}
              onChange={(e) => setForm({ ...form, due_date: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              type="number"
              placeholder="Weight"
              value={form.weight}
              onChange={(e) => setForm({ ...form, weight: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <select
              value={form.status}
              onChange={(e) => setForm({ ...form, status: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            >
              <option value="draft">Draft</option>
              <option value="active">Active</option>
              <option value="completed">Completed</option>
              <option value="cancelled">Cancelled</option>
            </select>
            <textarea
              placeholder="Description"
              value={form.description}
              onChange={(e) => setForm({ ...form, description: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
              rows={3}
            />
          </div>
          <div className="flex justify-end gap-3 pt-2">
            <button
              type="button"
              onClick={() => setShowForm(false)}
              className="px-4 py-2 rounded-lg text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={createGoal.isPending}
              className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
            >
              {createGoal.isPending ? 'Saving...' : 'Save Goal'}
            </button>
          </div>
        </form>
      </Modal>

      {/* Update Progress Modal */}
      <Modal
        isOpen={!!progressForm.goalId}
        onClose={() => setProgressForm({ goalId: null, progress: '', note: '' })}
        title="Update Progress"
      >
        <form onSubmit={handleProgressSubmit}>
          <div className="flex gap-4 mb-4">
            <input
              required
              type="number"
              min="0"
              max="100"
              placeholder="Progress %"
              value={progressForm.progress}
              onChange={(e) => setProgressForm({ ...progressForm, progress: e.target.value })}
              className="w-32 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              placeholder="Note"
              value={progressForm.note}
              onChange={(e) => setProgressForm({ ...progressForm, note: e.target.value })}
              className="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
          </div>
          <div className="flex justify-end gap-3 pt-2">
            <button
              type="button"
              onClick={() => setProgressForm({ goalId: null, progress: '', note: '' })}
              className="px-4 py-2 rounded-lg text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={addUpdate.isPending}
              className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
            >
              {addUpdate.isPending ? 'Saving...' : 'Save Progress'}
            </button>
          </div>
        </form>
      </Modal>
    </MainLayout>
  )
}
