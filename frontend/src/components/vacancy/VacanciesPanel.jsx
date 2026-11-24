import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import ConfirmDialog from '../ui/ConfirmDialog'
import PositionQualifications from './PositionQualifications'
import QualifiedEmployees from './QualifiedEmployees'
import Hr1Openings from './Hr1Openings'
import PositionDetailsForm from './PositionDetailsForm'
import WorkforceImport from '../workforce/WorkforceImport'
import { api } from '../../lib/api'
import {
  apiError,
  asList,
  initialPositionDetailsForm,
  positionDetailsFormFrom,
  positionDetailsPayload,
  vacantDaysLabel,
  vacancyUrgencyTone,
} from '../../lib/vacancies'

// The Vacancies tab (Phase 5): positions with open seats, their qualification
// lists, and who in the workforce already fits them. Admin writes only.
export default function VacanciesPanel({ canManage, onNotice }) {
  const queryClient = useQueryClient()
  const [expanded, setExpanded] = useState(new Set())
  const [importOpen, setImportOpen] = useState(false)

  const [detailsTarget, setDetailsTarget] = useState(null)
  const [detailsForm, setDetailsForm] = useState(initialPositionDetailsForm)
  const [detailsError, setDetailsError] = useState('')
  const [postTarget, setPostTarget] = useState(null)

  const { data, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['vacancies', 'positions'],
    queryFn: async () => (await api.get('/job-positions/vacant')).data,
  })

  // Reference lists for the "add qualification" pickers (admin-only form).
  const { data: competenciesData } = useQuery({
    queryKey: ['vacancies', 'ref-competencies'],
    queryFn: async () => (await api.get('/competencies?archived=0&per_page=100')).data,
    enabled: canManage,
  })
  const { data: skillsData } = useQuery({
    queryKey: ['vacancies', 'ref-skills'],
    queryFn: async () => (await api.get('/skills?archived=0&per_page=100')).data,
    enabled: canManage,
  })
  const { data: trainingsData } = useQuery({
    queryKey: ['vacancies', 'ref-trainings'],
    queryFn: async () => (await api.get('/trainings?archived=0&per_page=100')).data,
    enabled: canManage,
  })

  const references = { competencies: competenciesData, skills: skillsData, trainings: trainingsData }
  const positions = asList(data)

  const saveDetails = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/job-positions/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['vacancies'] })
      queryClient.invalidateQueries({ queryKey: ['job-positions'] })
      setDetailsTarget(null)
      onNotice?.('Position details saved.')
    },
    onError: (err) => setDetailsError(apiError(err, 'Failed to save the position details.')),
  })

  // Flow 3: an Admin publishes a vacancy as a job opening on HR1's careers page (central gateway).
  const postToHr1 = useMutation({
    mutationFn: (id) => api.post(`/job-positions/${id}/post-to-hr1`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['vacancies'] })
      onNotice?.('Posted to the HR1 careers page.')
    },
    onError: (err) => onNotice?.(apiError(err, 'Could not post to HR1.'), 'error'),
  })

  const toggle = (id) => {
    setExpanded((current) => {
      const next = new Set(current)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  const openDetails = (position) => {
    setDetailsForm(positionDetailsFormFrom(position))
    setDetailsError('')
    setDetailsTarget(position)
  }

  const closeDetails = () => {
    setDetailsTarget(null)
    setDetailsError('')
  }

  const submitDetails = (event) => {
    event.preventDefault()
    setDetailsError('')
    saveDetails.mutate({ id: detailsTarget.id, payload: positionDetailsPayload(detailsForm) })
  }

  const requirementsLine = (position) => {
    const parts = []
    if (position.education_requirement) parts.push(position.education_requirement)
    if (position.experience_years_required) parts.push(`${position.experience_years_required}+ yrs experience`)
    return parts.join(' · ')
  }

  return (
    <section aria-labelledby="vacancies-heading">
      <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 id="vacancies-heading" className="text-base font-semibold text-slate-900">Vacant positions</h2>
            <p className="mt-0.5 text-xs text-slate-500">{positions.length} open {positions.length === 1 ? 'position' : 'positions'}</p>
          </div>
          {canManage && (
            <button
              type="button"
              onClick={() => setImportOpen(true)}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-file-arrow-up" aria-hidden="true" />
              Import workforce data
            </button>
          )}
        </div>
        {isFetching && !isLoading && <p className="mt-2 text-xs font-medium text-slate-400">Refreshing vacancies...</p>}
      </div>

      {isError ? (
        <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
          <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-900">Could not load vacancies</h3>
          <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
          <button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
        </div>
      ) : isLoading ? (
        <div className="grid grid-cols-1 gap-4" aria-label="Loading vacancies">
          {Array.from({ length: 4 }, (_, index) => <div key={index} className="h-28 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
        </div>
      ) : positions.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
          <i className="fa-solid fa-chair text-3xl text-slate-300" aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-800">No vacant positions</h3>
          <p className="mt-1 text-sm text-slate-500">Every position is fully staffed. Open vacancies appear here once set on the position.</p>
        </div>
      ) : (
        <ul className="space-y-4">
          {positions.map((position) => {
            const isOpen = expanded.has(position.id)
            const vacantLabel = vacantDaysLabel(position.vacant_since)
            const requirements = requirementsLine(position)

            return (
              <li key={position.id} className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div className="p-5">
                  <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <h3 className="truncate text-base font-semibold text-slate-900">{position.title || 'Untitled position'}</h3>
                        <span className="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-600">
                          <i className="fa-solid fa-user-clock" aria-hidden="true" />
                          {position.vacancies ?? 0} open
                        </span>
                        {vacantLabel && (
                          <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ${vacancyUrgencyTone(position.vacant_since)}`}>
                            <i className="fa-regular fa-clock" aria-hidden="true" />
                            {vacantLabel}
                          </span>
                        )}
                      </div>
                      <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                        <span className="inline-flex items-center gap-1">
                          <i className="fa-solid fa-building" aria-hidden="true" />
                          {position.department?.name || 'No department'}
                        </span>
                        <span className="inline-flex items-center gap-1">
                          <i className="fa-solid fa-users" aria-hidden="true" />
                          Headcount: {position.headcount ?? 0}
                        </span>
                        {requirements && (
                          <span className="inline-flex items-center gap-1">
                            <i className="fa-solid fa-graduation-cap" aria-hidden="true" />
                            {requirements}
                          </span>
                        )}
                      </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-1">
                      {position.gateway_job_posted_at ? (
                        <span
                          className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"
                          title="Posted as a job opening on HR1's careers page"
                        >
                          <i className="fa-solid fa-circle-check" aria-hidden="true" />
                          On HR1 since {new Date(position.gateway_job_posted_at).toLocaleDateString()}
                        </span>
                      ) : canManage && (
                        <button
                          type="button"
                          onClick={() => setPostTarget(position)}
                          disabled={postToHr1.isPending}
                          className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                        >
                          <i className="fa-solid fa-bullhorn" aria-hidden="true" />
                          Post to HR1
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => toggle(position.id)}
                        aria-expanded={isOpen}
                        className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                      >
                        <i className={`fa-solid ${isOpen ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
                        {isOpen ? 'Hide details' : 'Details'}
                      </button>
                      {canManage && (
                        <button
                          type="button"
                          onClick={() => openDetails(position)}
                          aria-label={`Edit staffing details for ${position.title || 'position'}`}
                          title="Edit staffing details"
                          className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                        >
                          <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                        </button>
                      )}
                    </div>
                  </div>
                </div>

                {isOpen && (
                  <div className="space-y-6 border-t border-slate-100 bg-slate-50/60 p-5">
                    <PositionQualifications position={position} canManage={canManage} references={references} onNotice={onNotice} />
                    <QualifiedEmployees position={position} canManage={canManage} onNotice={onNotice} />
                  </div>
                )}
              </li>
            )
          })}
        </ul>
      )}

      <Modal isOpen={!!detailsTarget} onClose={closeDetails} title={`Staffing details — ${detailsTarget?.title || 'position'}`}>
        <PositionDetailsForm
          position={detailsTarget}
          form={detailsForm}
          setForm={setDetailsForm}
          formError={detailsError}
          isPending={saveDetails.isPending}
          onSubmit={submitDetails}
          onCancel={closeDetails}
        />
      </Modal>

      {canManage && <Hr1Openings onNotice={onNotice} />}

      <ConfirmDialog
        isOpen={!!postTarget}
        onClose={() => setPostTarget(null)}
        onConfirm={() => postToHr1.mutate(postTarget.id)}
        title="Post to HR1 careers"
        message={`Publish "${postTarget?.title || ''}" as an open job on HR1's public careers page? Its title, department and requirements are sent to the central gateway.`}
        confirmLabel="Post job"
        variant="primary"
      />

      <WorkforceImport isOpen={importOpen} onClose={() => setImportOpen(false)} onNotice={onNotice} />
    </section>
  )
}
