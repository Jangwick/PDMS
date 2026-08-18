import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import Pagination from '../components/ui/Pagination'
import { api } from '../lib/api'

const emptyForm = { name: '', description: '', target_value: '', unit: '', frequency: 'monthly' }
const emptyMeasForm = { kpiId: null, employee_id: '', measured_value: '', measured_at: '', notes: '' }

export default function KPI() {
  const queryClient = useQueryClient()
  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState(emptyForm)
  const [measurementForm, setMeasurementForm] = useState(emptyMeasForm)
  const [page, setPage] = useState(1)

  const { data: kpis, isLoading: kpisLoading } = useQuery({
    queryKey: ['kpis', page],
    queryFn: async () => {
      const { data } = await api.get(`/kpis?page=${page}`)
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

  const createKpi = useMutation({
    mutationFn: (payload) => api.post('/kpis', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['kpis'] })
      setShowForm(false)
      setForm(emptyForm)
    },
  })

  const addMeasurement = useMutation({
    mutationFn: ({ kpiId, payload }) => api.post(`/kpis/${kpiId}/measurements`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['kpis'] })
      setMeasurementForm(emptyMeasForm)
    },
  })

  const handleSubmit = (e) => {
    e.preventDefault()
    createKpi.mutate({
      ...form,
      target_value: Number(form.target_value),
    })
  }

  const handleMeasurementSubmit = (e) => {
    e.preventDefault()
    addMeasurement.mutate({
      kpiId: measurementForm.kpiId,
      payload: {
        employee_id: Number(measurementForm.employee_id),
        measured_value: Number(measurementForm.measured_value),
        measured_at: measurementForm.measured_at,
        notes: measurementForm.notes,
      },
    })
  }

  return (
    <MainLayout>
      <div className="flex justify-between items-center mb-6">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">KPIs</h1>
          <p className="text-sm text-slate-500 mt-1">Track key performance indicators.</p>
        </div>
        <button
          onClick={() => setShowForm(true)}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          Add KPI
        </button>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-slate-800 mb-4">KPI List</h2>
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Name</th>
                <th className="pb-3 pr-4">Target</th>
                <th className="pb-3 pr-4">Frequency</th>
                <th className="pb-3 pr-4">Latest</th>
                <th className="pb-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {kpisLoading ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : kpis?.data?.length === 0 ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">No KPIs found.</td>
                </tr>
              ) : (
                (kpis?.data || []).map((kpi) => {
                  const latest = kpi.measurements?.length
                    ? kpi.measurements[kpi.measurements.length - 1]
                    : null

                  return (
                    <tr key={kpi.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">{kpi.name}</td>
                      <td className="py-3 pr-4 text-slate-600">{kpi.target_value} {kpi.unit}</td>
                      <td className="py-3 pr-4 text-slate-500 capitalize">{kpi.frequency}</td>
                      <td className="py-3 pr-4 text-slate-600">{latest ? `${latest.measured_value} ${kpi.unit}` : '-'}</td>
                      <td className="py-3">
                        <button
                          onClick={() => setMeasurementForm({ ...measurementForm, kpiId: kpi.id })}
                          title="Add Measurement"
                          aria-label="Add Measurement"
                          className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                        >
                          <i className="bi bi-plus-circle"></i>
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
          currentPage={kpis?.current_page || 1}
          lastPage={kpis?.last_page || 1}
          total={kpis?.total || 0}
          from={kpis?.from || 0}
          to={kpis?.to || 0}
          onPageChange={setPage}
        />
      </div>

      {/* Add KPI Modal */}
      <Modal isOpen={showForm} onClose={() => setShowForm(false)} title="Create KPI">
        <form onSubmit={handleSubmit}>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <input
              required
              placeholder="KPI name"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              type="number"
              required
              placeholder="Target value"
              value={form.target_value}
              onChange={(e) => setForm({ ...form, target_value: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              placeholder="Unit (e.g. %, hours)"
              value={form.unit}
              onChange={(e) => setForm({ ...form, unit: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <select
              value={form.frequency}
              onChange={(e) => setForm({ ...form, frequency: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            >
              <option value="daily">Daily</option>
              <option value="weekly">Weekly</option>
              <option value="monthly">Monthly</option>
              <option value="quarterly">Quarterly</option>
              <option value="yearly">Yearly</option>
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
              disabled={createKpi.isPending}
              className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
            >
              {createKpi.isPending ? 'Saving...' : 'Save KPI'}
            </button>
          </div>
        </form>
      </Modal>

      {/* Add Measurement Modal */}
      <Modal
        isOpen={!!measurementForm.kpiId}
        onClose={() => setMeasurementForm(emptyMeasForm)}
        title="Add Measurement"
      >
        <form onSubmit={handleMeasurementSubmit}>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <select
              required
              value={measurementForm.employee_id}
              onChange={(e) => setMeasurementForm({ ...measurementForm, employee_id: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            >
              <option value="">Select employee</option>
              {employees?.map((emp) => (
                <option key={emp.id} value={emp.id}>
                  {emp.user?.name} ({emp.employee_code})
                </option>
              ))}
            </select>
            <input
              required
              type="number"
              step="0.01"
              placeholder="Measured value"
              value={measurementForm.measured_value}
              onChange={(e) => setMeasurementForm({ ...measurementForm, measured_value: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              type="date"
              value={measurementForm.measured_at}
              onChange={(e) => setMeasurementForm({ ...measurementForm, measured_at: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              placeholder="Notes"
              value={measurementForm.notes}
              onChange={(e) => setMeasurementForm({ ...measurementForm, notes: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-3"
            />
          </div>
          <div className="flex justify-end gap-3 pt-2">
            <button
              type="button"
              onClick={() => setMeasurementForm(emptyMeasForm)}
              className="px-4 py-2 rounded-lg text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={addMeasurement.isPending}
              className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
            >
              {addMeasurement.isPending ? 'Saving...' : 'Save Measurement'}
            </button>
          </div>
        </form>
      </Modal>
    </MainLayout>
  )
}
