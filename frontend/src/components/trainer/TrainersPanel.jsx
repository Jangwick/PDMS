import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import ConfirmDialog from '../ui/ConfirmDialog'
import ArchiveTabs from '../ui/ArchiveTabs'
import Pagination from '../ui/Pagination'
import TrainerForm from './TrainerForm'
import { api } from '../../lib/api'
import { apiError, asList } from '../../lib/exams'

const iconButtonClass = 'flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300'

const initialForm = {
  name: '',
  email: '',
  password: '',
  is_external: false,
  employee_id: '',
  specializations: [],
  certifications: [],
  bio: '',
  years_experience: '',
  availability_notes: '',
}

// The trainings and courses a trainer is assigned to only come with the detail
// payload, so they load the first time a card is expanded.
function TrainerAssignments({ trainerId }) {
  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['trainers', 'detail', trainerId],
    queryFn: async () => (await api.get(`/trainers/${trainerId}`)).data,
    staleTime: 60 * 1000,
  })

  if (isLoading) return <div className="mt-3 h-10 animate-pulse rounded-lg bg-slate-100" />
  if (isError) return <p role="alert" className="mt-3 text-xs text-red-600">{apiError(error, 'Could not load the assignments.')}</p>

  const profile = data?.trainer_profile ?? data ?? {}
  const trainings = profile.trainings ?? data?.trainings ?? []
  const courses = profile.courses ?? data?.courses ?? []
  const availability = profile.availability_notes ?? data?.availability_notes

  return (
    <div className="mt-3 space-y-2 border-t border-slate-100 pt-3 text-xs text-slate-600">
      {availability && (
        <p>
          <i className="fa-regular fa-clock mr-1.5 text-slate-400" aria-hidden="true" />
          <span className="font-semibold text-slate-700">Availability:</span> {availability}
        </p>
      )}
      <p>
        <i className="fa-solid fa-chalkboard-user mr-1.5 text-slate-400" aria-hidden="true" />
        <span className="font-semibold text-slate-700">Trainings:</span>{' '}
        {trainings.length ? trainings.map((item) => item.title).join(', ') : 'None assigned'}
      </p>
      <p>
        <i className="fa-solid fa-book-open mr-1.5 text-slate-400" aria-hidden="true" />
        <span className="font-semibold text-slate-700">Courses:</span>{' '}
        {courses.length ? courses.map((item) => item.title).join(', ') : 'None assigned'}
      </p>
    </div>
  )
}

function TrainerCard({ trainer, onEdit, onArchive, onRestore }) {
  const [expanded, setExpanded] = useState(false)
  const name = trainer.user?.name || 'Trainer'
  const initials = name.split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase()
  const specializations = trainer.specializations || []
  const certifications = trainer.certifications || []

  return (
    <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex min-w-0 items-start gap-3">
          <span className="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-lg bg-brand-dark text-sm font-bold text-white">{initials}</span>
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-base font-semibold text-slate-900">{name}</h3>
              <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${trainer.is_external ? 'bg-violet-50 text-violet-700' : 'bg-blue-50 text-brand-blue'}`}>
                {trainer.is_external ? 'External' : 'Internal'}
              </span>
              {trainer.archived_at && (
                <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            <p className="mt-0.5 truncate text-xs text-slate-500">{trainer.user?.email}</p>
            <div className="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              {trainer.employee?.user?.name && (
                <span className="inline-flex items-center gap-1">
                  <i className="fa-solid fa-id-badge" aria-hidden="true" />
                  Employee{trainer.employee?.employee_code ? ` ${trainer.employee.employee_code}` : ''}
                </span>
              )}
              {(trainer.years_experience ?? null) !== null && (
                <span className="inline-flex items-center gap-1">
                  <i className="fa-solid fa-briefcase" aria-hidden="true" />
                  {trainer.years_experience} {trainer.years_experience === 1 ? 'year' : 'years'} of experience
                </span>
              )}
            </div>
            {specializations.length > 0 && (
              <div className="mt-2 flex flex-wrap gap-1.5">
                {specializations.map((item) => (
                  <span key={item} className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-brand-blue">{item}</span>
                ))}
              </div>
            )}
            {certifications.length > 0 && (
              <div className="mt-1.5 flex flex-wrap gap-1.5">
                {certifications.map((item) => (
                  <span key={item} className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                    <i className="fa-solid fa-certificate" aria-hidden="true" />{item}
                  </span>
                ))}
              </div>
            )}
            {trainer.bio && <p className="mt-2 line-clamp-2 text-sm text-slate-500">{trainer.bio}</p>}
          </div>
        </div>

        <div className="flex shrink-0 items-center gap-1">
          <button
            type="button"
            onClick={() => setExpanded((open) => !open)}
            aria-expanded={expanded}
            aria-label={`${expanded ? 'Hide' : 'Show'} assignments for ${name}`}
            title="Assigned trainings and courses"
            className={iconButtonClass}
          >
            <i className={`fa-solid ${expanded ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
          </button>
          {!trainer.archived_at && (
            <button type="button" onClick={() => onEdit(trainer)} aria-label={`Edit ${name}`} title="Edit trainer" className={`${iconButtonClass} text-brand-blue hover:bg-blue-50`}>
              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
            </button>
          )}
          {trainer.archived_at ? (
            <button type="button" onClick={() => onRestore(trainer)} aria-label={`Restore ${name}`} title="Restore trainer" className={iconButtonClass}>
              <i className="fa-solid fa-rotate-left" aria-hidden="true" />
            </button>
          ) : (
            <button type="button" onClick={() => onArchive(trainer)} aria-label={`Archive ${name}`} title="Archive trainer" className={iconButtonClass}>
              <i className="fa-solid fa-box-archive" aria-hidden="true" />
            </button>
          )}
        </div>
      </div>
      {expanded && <TrainerAssignments trainerId={trainer.id} />}
    </article>
  )
}

// The "Trainers" tab of Training Management: the Admin keeps trainer accounts here —
// a user account plus its profile in one form, assignments shown on each card.
export default function TrainersPanel({ showNotice, employees = [] }) {
  const queryClient = useQueryClient()

  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [archived, setArchived] = useState('0')
  const [page, setPage] = useState(1)

  // `editing` is 'create' for the new-trainer form or the profile object for edit.
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState(initialForm)
  const [formError, setFormError] = useState('')
  const [formFieldErrors, setFormFieldErrors] = useState({})

  // A generated password is shown exactly once: { name, password }.
  const [tempResult, setTempResult] = useState(null)
  const [copied, setCopied] = useState(false)

  const [archiveTarget, setArchiveTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)

  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  const queryParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(page), archived })
    if (search) params.set('search', search)
    return params.toString()
  }, [page, search, archived])

  const { data: trainersPage, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['trainers', page, search, archived],
    queryFn: async () => (await api.get(`/trainers?${queryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const trainerList = asList(trainersPage)
  const refresh = () => queryClient.invalidateQueries({ queryKey: ['trainers'] })

  const closeForm = () => {
    setEditing(null)
    setForm(initialForm)
    setFormError('')
    setFormFieldErrors({})
  }

  const saveTrainer = useMutation({
    mutationFn: ({ id, payload }) => (id ? api.put(`/trainers/${id}`, payload) : api.post('/trainers', payload)),
    onSuccess: (response, { id }) => {
      refresh()
      const data = response?.data?.data || response?.data || {}
      const temporary = data.temporary_password || response?.data?.temporary_password
      closeForm()
      if (temporary) {
        setTempResult({ name: data.user?.name || data.name || form.name, password: temporary })
        setCopied(false)
      }
      showNotice(id ? 'Trainer updated.' : 'Trainer account created.')
    },
    onError: (err) => {
      const fieldErrs = err?.response?.data?.errors
      if (fieldErrs) {
        setFormFieldErrors(fieldErrs)
        setFormError('')
      } else {
        setFormError(apiError(err, 'Could not save the trainer.'))
        setFormFieldErrors({})
      }
    },
  })

  const archiveTrainer = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/trainers/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); showNotice('Trainer archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Could not archive the trainer.'), 'error'),
  })

  const restoreTrainer = useMutation({
    mutationFn: (id) => api.post(`/trainers/${id}/restore`),
    onSuccess: () => { refresh(); showNotice('Trainer restored.') },
    onError: (err) => showNotice(apiError(err, 'Could not restore the trainer.'), 'error'),
  })

  const openCreate = () => {
    setForm(initialForm)
    setFormError('')
    setFormFieldErrors({})
    setEditing('create')
  }

  const openEdit = (trainer) => {
    setForm({
      name: trainer.user?.name || '',
      email: trainer.user?.email || '',
      password: '',
      is_external: !!trainer.is_external,
      employee_id: trainer.employee_id || '',
      specializations: trainer.specializations || [],
      certifications: trainer.certifications || [],
      bio: trainer.bio || '',
      years_experience: trainer.years_experience ?? '',
      availability_notes: trainer.availability_notes || '',
    })
    setFormError('')
    setFormFieldErrors({})
    setEditing(trainer)
  }

  const handleSubmit = (event) => {
    event.preventDefault()
    setFormError('')
    setFormFieldErrors({})
    const base = {
      name: form.name.trim(),
      is_external: form.is_external,
      employee_id: !form.is_external && form.employee_id ? Number(form.employee_id) : null,
      specializations: form.specializations,
      certifications: form.certifications,
      bio: form.bio || null,
      availability_notes: form.availability_notes || null,
      years_experience: form.years_experience === '' ? null : Number(form.years_experience),
    }
    if (editing === 'create') {
      const payload = { ...base, email: form.email.trim() }
      // Blank means the server generates a temporary password (shown once).
      if (form.password) payload.password = form.password
      saveTrainer.mutate({ id: null, payload })
    } else {
      saveTrainer.mutate({ id: editing.id, payload: base })
    }
  }

  const copyTempPassword = async () => {
    try {
      await navigator.clipboard.writeText(tempResult?.password || '')
      setCopied(true)
      setTimeout(() => setCopied(false), 2000)
    } catch {
      // Clipboard unavailable (insecure context): the field is read-only and selectable.
    }
  }

  return (
    <section aria-labelledby="trainer-list-heading">
      <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
          <div>
            <h2 id="trainer-list-heading" className="text-base font-semibold text-slate-900">Trainer accounts</h2>
            <p className="mt-0.5 text-xs text-slate-500">{trainersPage?.total ?? 0} matching trainers</p>
          </div>
          <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <label className="relative sm:w-72">
              <span className="sr-only">Search trainers</span>
              <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
              <input
                type="search"
                value={searchInput}
                onChange={(event) => setSearchInput(event.target.value)}
                placeholder="Search name or email"
                className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
              />
            </label>
            <button
              type="button"
              onClick={openCreate}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              New trainer
            </button>
          </div>
        </div>
        <div className="mt-4 max-w-sm"><ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="Trainer archive filter" /></div>
      </div>

      {isError ? (
        <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
          <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-900">Could not load trainers</h3>
          <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
          <button type="button" onClick={refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
        </div>
      ) : isLoading ? (
        <div className="grid grid-cols-1 gap-4" aria-label="Loading trainers">
          {Array.from({ length: 4 }, (_, index) => <div key={index} className="h-32 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
        </div>
      ) : trainerList.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
          <i className="fa-solid fa-chalkboard-user text-3xl text-slate-300" aria-hidden="true" />
          <h3 className="mt-3 font-semibold text-slate-800">No trainers found</h3>
          <p className="mt-1 text-sm text-slate-500">Create a trainer account or adjust the current filters.</p>
        </div>
      ) : (
        <div className="space-y-4">
          {trainerList.map((trainer) => (
            <TrainerCard
              key={trainer.id}
              trainer={trainer}
              onEdit={openEdit}
              onArchive={setArchiveTarget}
              onRestore={setRestoreTarget}
            />
          ))}
        </div>
      )}
      {isFetching && !isLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing trainers...</p>}
      <div className="mt-4">
        <Pagination
          currentPage={trainersPage?.current_page || 1}
          lastPage={trainersPage?.last_page || 1}
          total={trainersPage?.total || 0}
          from={trainersPage?.from || 0}
          to={trainersPage?.to || 0}
          onPageChange={setPage}
        />
      </div>

      <Modal isOpen={editing !== null} onClose={closeForm} title={editing === 'create' ? 'Create trainer' : 'Edit trainer'}>
        <TrainerForm
          form={form}
          setForm={setForm}
          formError={formError}
          fieldErrors={formFieldErrors}
          editing={editing === 'create' ? null : editing}
          employees={employees}
          isPending={saveTrainer.isPending}
          onSubmit={handleSubmit}
          onCancel={closeForm}
        />
      </Modal>

      {/* Shown once — the only place the generated password ever appears. */}
      <Modal isOpen={tempResult !== null} onClose={() => setTempResult(null)} title="Temporary password">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-amber-50">
            <i className="bi bi-exclamation-triangle-fill text-lg text-amber-500" />
          </div>
          <p className="pt-2 text-sm text-slate-600">
            Share this temporary password with <strong>{tempResult?.name}</strong>. It is shown once — copy it now. The trainer must set a new password at the next sign-in.
          </p>
        </div>
        <div className="mt-4 flex gap-2">
          <input
            readOnly
            value={tempResult?.password || ''}
            onFocus={(event) => event.target.select()}
            aria-label="Temporary password"
            className="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-900 outline-none"
          />
          <button
            type="button"
            onClick={copyTempPassword}
            className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
          >
            <i className={`fa-solid ${copied ? 'fa-check' : 'fa-copy'}`} aria-hidden="true" />
            {copied ? 'Copied' : 'Copy'}
          </button>
        </div>
        <div className="flex justify-end pt-4">
          <button type="button" onClick={() => setTempResult(null)} className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            Done
          </button>
        </div>
      </Modal>

      <ConfirmDialog
        isOpen={archiveTarget !== null}
        onClose={() => setArchiveTarget(null)}
        onConfirm={(reason) => archiveTrainer.mutate({ id: archiveTarget.id, reason })}
        title="Archive trainer"
        message={`Archive "${archiveTarget?.user?.name || 'this trainer'}"? Their sign-in is deactivated.`}
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />

      <ConfirmDialog
        isOpen={restoreTarget !== null}
        onClose={() => setRestoreTarget(null)}
        onConfirm={() => restoreTrainer.mutate(restoreTarget.id)}
        title="Restore trainer"
        message={`Restore "${restoreTarget?.user?.name || 'this trainer'}"? Their sign-in works again.`}
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </section>
  )
}
