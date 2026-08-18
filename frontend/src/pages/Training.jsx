import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'

const sessionStatusColors = {
  scheduled: 'bg-blue-50 text-brand-blue',
  ongoing: 'bg-amber-50 text-amber-600',
  completed: 'bg-emerald-50 text-emerald-600',
  cancelled: 'bg-red-50 text-brand-red',
}

export default function Training() {
  const queryClient = useQueryClient()
  const [showForm, setShowForm] = useState(false)
  const [expanded, setExpanded] = useState({})
  const [form, setForm] = useState({
    title: '',
    description: '',
    trainer: '',
    location: '',
    is_mandatory: false,
  })

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['trainings'],
    queryFn: async () => {
      const { data } = await api.get('/trainings')
      return data
    },
  })

  const createTraining = useMutation({
    mutationFn: (payload) => api.post('/trainings', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['trainings'] })
      setShowForm(false)
      setForm({
        title: '',
        description: '',
        trainer: '',
        location: '',
        is_mandatory: false,
      })
    },
  })

  const handleSubmit = (e) => {
    e.preventDefault()
    createTraining.mutate(form)
  }

  const toggleSessions = (id) => {
    setExpanded((prev) => ({ ...prev, [id]: !prev[id] }))
  }

  return (
    <MainLayout>
      <div className="flex justify-between items-center mb-6">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Training Management</h1>
          <p className="text-sm text-slate-500 mt-1">
            Manage training programs and scheduled sessions.
          </p>
        </div>
        <button
          onClick={() => setShowForm(!showForm)}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          {showForm ? 'Cancel' : 'Add Training'}
        </button>
      </div>

      {showForm && (
        <form
          onSubmit={handleSubmit}
          className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6"
        >
          <h2 className="text-base font-semibold text-slate-800 mb-4">
            Create Training
          </h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <input
              required
              placeholder="Training title"
              value={form.title}
              onChange={(e) => setForm({ ...form, title: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              placeholder="Trainer name"
              value={form.trainer}
              onChange={(e) => setForm({ ...form, trainer: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <input
              placeholder="Location"
              value={form.location}
              onChange={(e) => setForm({ ...form, location: e.target.value })}
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
            />
            <label className="flex items-center gap-2 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm text-slate-700 cursor-pointer">
              <input
                type="checkbox"
                checked={form.is_mandatory}
                onChange={(e) =>
                  setForm({ ...form, is_mandatory: e.target.checked })
                }
                className="rounded border-slate-300 text-brand-blue focus:ring-brand-blue"
              />
              Mandatory training
            </label>
            <textarea
              placeholder="Description"
              value={form.description}
              onChange={(e) =>
                setForm({ ...form, description: e.target.value })
              }
              className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue md:col-span-2"
              rows={3}
            />
          </div>

          {createTraining.isError && (
            <div className="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-600 text-sm flex items-center gap-2">
              <i className="fa-solid fa-circle-exclamation"></i>
              {createTraining.error?.response?.data?.message ||
                'Failed to create training.'}
            </div>
          )}

          <button
            type="submit"
            disabled={createTraining.isPending || !form.title}
            className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
          >
            {createTraining.isPending ? 'Saving...' : 'Save Training'}
          </button>
        </form>
      )}

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-slate-800 mb-4">
          Training List
        </h2>
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Title</th>
                <th className="pb-3 pr-4">Trainer</th>
                <th className="pb-3 pr-4">Location</th>
                <th className="pb-3 pr-4">Mandatory</th>
                <th className="pb-3">Actions</th>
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
                    {error?.response?.data?.message || 'Error loading trainings.'}
                  </td>
                </tr>
              ) : data?.data?.length === 0 ? (
                <tr>
                  <td colSpan="5" className="py-6 text-center text-slate-500">
                    No trainings found.
                  </td>
                </tr>
              ) : (
                data?.data?.map((training) => (
                  <>
                    <tr key={training.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">
                        {training.title}
                      </td>
                      <td className="py-3 pr-4 text-slate-600">
                        {training.trainer || '-'}
                      </td>
                      <td className="py-3 pr-4 text-slate-600">
                        {training.location || '-'}
                      </td>
                      <td className="py-3 pr-4">
                        <span
                          className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                            training.is_mandatory
                              ? 'bg-red-50 text-brand-red'
                              : 'bg-slate-100 text-slate-600'
                          }`}
                        >
                          {training.is_mandatory ? 'Mandatory' : 'Optional'}
                        </span>
                      </td>
                      <td className="py-3">
                        <button
                          onClick={() => toggleSessions(training.id)}
                          title={expanded[training.id] ? 'Hide sessions' : 'View sessions'}
                          aria-label={expanded[training.id] ? 'Hide sessions' : 'View sessions'}
                          className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                        >
                          <i className={`bi ${expanded[training.id] ? 'bi-chevron-up' : 'bi-chevron-down'}`}></i>
                        </button>
                      </td>
                    </tr>

                    {expanded[training.id] && (
                      <tr>
                        <td
                          colSpan="5"
                          className="py-0 px-0 bg-slate-50 border-b border-slate-100"
                        >
                          <div className="p-4">
                            <h3 className="text-xs font-semibold text-slate-700 uppercase mb-2">
                              Sessions
                            </h3>
                            {!(training.sessions || []).length ? (
                              <p className="text-sm text-slate-500">
                                No sessions scheduled.
                              </p>
                            ) : (
                              <div className="space-y-2">
                                {(training.sessions || []).map((session) => (
                                  <div
                                    key={session.id}
                                    className="bg-white rounded-lg border border-slate-200 p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                                  >
                                    <div className="text-sm text-slate-700">
                                      <span className="font-medium">
                                        {session.start_time
                                          ? new Date(
                                              session.start_time
                                            ).toLocaleString()
                                          : 'TBD'}
                                      </span>
                                      {' - '}
                                      <span className="text-slate-500">
                                        {session.end_time
                                          ? new Date(
                                              session.end_time
                                            ).toLocaleTimeString()
                                          : 'TBD'}
                                      </span>
                                      {session.capacity > 0 && (
                                        <span className="ml-2 text-slate-500">
                                          Capacity: {session.capacity}
                                        </span>
                                      )}
                                    </div>
                                    <span
                                      className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${
                                        sessionStatusColors[
                                          session.status
                                        ] || 'bg-slate-100 text-slate-600'
                                      }`}
                                    >
                                      {session.status || 'scheduled'}
                                    </span>
                                  </div>
                                ))}
                              </div>
                            )}
                          </div>
                        </td>
                      </tr>
                    )}
                  </>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </MainLayout>
  )
}
