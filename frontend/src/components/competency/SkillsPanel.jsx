import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import ConfirmDialog from '../ui/ConfirmDialog'
import ArchiveTabs from '../ui/ArchiveTabs'
import Pagination from '../ui/Pagination'
import { api } from '../../lib/api'
import { levelCriteria, levelLabel, proficiencyTone } from '../../lib/competencies'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

function Field({ label, htmlFor, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

const initialSkillForm = { competency_id: '', name: '', description: '', is_active: true }
const emptyFilters = { competency_id: '', is_active: '' }

function SkillForm({ form, setForm, formError, editingId, competencies, isPending, onSubmit, onCancel }) {
  const update = (field) => (event) => setForm({ ...form, [field]: event.target.value })

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Competency" htmlFor="skill-competency">
        <select
          id="skill-competency"
          required
          value={form.competency_id}
          onChange={update('competency_id')}
          className={fieldClass}
        >
          <option value="">Select competency</option>
          {competencies?.map((comp) => (
            <option key={comp.id} value={comp.id}>{comp.name}</option>
          ))}
        </select>
      </Field>

      <Field label="Skill name" htmlFor="skill-name">
        <input
          id="skill-name"
          required
          maxLength={255}
          value={form.name}
          onChange={update('name')}
          placeholder="Skill name"
          className={fieldClass}
        />
      </Field>

      <Field label="Description" htmlFor="skill-description">
        <textarea
          id="skill-description"
          rows="3"
          value={form.description}
          onChange={update('description')}
          placeholder="What this skill covers"
          className={fieldClass}
        />
      </Field>

      <Field label="Status" htmlFor="skill-active">
        <select
          id="skill-active"
          value={form.is_active ? 'true' : 'false'}
          onChange={(event) => setForm({ ...form, is_active: event.target.value === 'true' })}
          className={fieldClass}
        >
          <option value="true">Active</option>
          <option value="false">Inactive</option>
        </select>
      </Field>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.competency_id || !form.name}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update skill' : 'Create skill'}
        </button>
      </div>
    </form>
  )
}

// Rates one employee's skill: a level select with the competency's criteria as
// a hint, plus the required evidence text.
function SkillRateForm({ form, setForm, formError, skill, competency, isEditing, isPending, onSubmit, onCancel }) {
  const pickedCriteria = form.level ? levelCriteria(competency, form.level) : ''

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <div>
        <p className="text-xs font-semibold text-slate-700">Skill</p>
        <p className="mt-1.5 text-sm font-semibold text-slate-900">{skill?.name}</p>
      </div>

      <Field label="Level" htmlFor="rate-level">
        <select
          id="rate-level"
          required
          value={form.level}
          onChange={(event) => setForm({ ...form, level: event.target.value })}
          className={fieldClass}
        >
          <option value="">Select level</option>
          {[1, 2, 3, 4, 5].map((level) => (
            <option key={level} value={level}>
              {level} – {levelLabel(competency, level)}
            </option>
          ))}
        </select>
        {pickedCriteria && (
          <p aria-live="polite" className="mt-2 rounded-lg border border-blue-100 bg-blue-50/70 p-3 text-xs leading-5 text-slate-600">
            <span className="font-semibold text-slate-700">Level {form.level} criteria — </span>
            {pickedCriteria}
          </p>
        )}
      </Field>

      <Field label="Evidence" htmlFor="rate-evidence" hint="Describe the observed evidence (min 10 characters).">
        <textarea
          id="rate-evidence"
          required
          minLength={10}
          rows="3"
          value={form.evidence}
          onChange={(event) => setForm({ ...form, evidence: event.target.value })}
          placeholder="Observed evidence for this rating"
          className={fieldClass}
        />
      </Field>

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.level}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : isEditing ? 'Update rating' : 'Rate skill'}
        </button>
      </div>
    </form>
  )
}

// The Admin-only Skills tab: the skill catalog grouped by competency on top,
// and per-employee skill assessments below.
export default function SkillsPanel({ showNotice, employees, competencies }) {
  const queryClient = useQueryClient()

  const [page, setPage] = useState(1)
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [filters, setFilters] = useState(emptyFilters)
  const [archived, setArchived] = useState('0')

  const [skillModal, setSkillModal] = useState(false)
  const [editingId, setEditingId] = useState(null)
  const [skillForm, setSkillForm] = useState(initialSkillForm)
  const [skillError, setSkillError] = useState('')

  const [rateEmployee, setRateEmployee] = useState('')
  const [rateCompetency, setRateCompetency] = useState('')
  const [rateTarget, setRateTarget] = useState(null)
  const [rateForm, setRateForm] = useState({ level: '', evidence: '' })
  const [rateError, setRateError] = useState('')

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)

  useEffect(() => {
    const timeout = setTimeout(() => { setSearch(searchInput.trim()); setPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  useEffect(() => { setPage(1) }, [filters])

  const skillParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(page), archived })
    if (search) params.set('search', search)
    if (filters.competency_id) params.set('competency_id', filters.competency_id)
    if (filters.is_active !== '') params.set('is_active', filters.is_active)
    return params.toString()
  }, [page, search, filters, archived])

  const { data: skills, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['skills', page, search, filters, archived],
    queryFn: async () => (await api.get(`/skills?${skillParams}`)).data,
    placeholderData: keepPreviousData,
  })

  // Every active skill under the picked competency, so unrated skills get a row too.
  const { data: ratingSkills } = useQuery({
    queryKey: ['skills-for-rating', rateCompetency],
    queryFn: async () => (await api.get(`/skills?competency_id=${rateCompetency}&archived=0&per_page=100`)).data,
    enabled: Boolean(rateCompetency),
  })

  const { data: employeeSkills, isLoading: assessmentsLoading, isFetching: assessmentsFetching } = useQuery({
    queryKey: ['employee-skills', rateEmployee, rateCompetency],
    queryFn: async () => (await api.get(`/employee-skills?employee_id=${rateEmployee}&competency_id=${rateCompetency}&archived=all&per_page=100`)).data,
    enabled: Boolean(rateEmployee && rateCompetency),
  })

  const skillList = asList(skills)

  const groups = []
  skillList.forEach((skill) => {
    const name = skill.competency?.name || 'Uncategorized'
    const group = groups.find((entry) => entry.name === name)
    if (group) group.items.push(skill)
    else groups.push({ name, items: [skill] })
  })

  const ratingCompetency = competencies?.find((comp) => String(comp.id) === String(rateCompetency))
  const ratingSkillList = asList(ratingSkills)
  const employeeSkillRows = asList(employeeSkills)

  // One row per active skill, plus rows for assessments whose skill fell out of the active list.
  const bySkillId = new Map(employeeSkillRows.map((row) => [Number(row.skill_id), row]))
  const assessmentRows = ratingSkillList.map((skill) => ({ skill, assessment: bySkillId.get(Number(skill.id)) || null }))
  employeeSkillRows.forEach((row) => {
    if (!ratingSkillList.some((skill) => Number(skill.id) === Number(row.skill_id))) {
      assessmentRows.push({ skill: row.skill || { id: row.skill_id, name: `Skill #${row.skill_id}` }, assessment: row })
    }
  })

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['skills'] })
    queryClient.invalidateQueries({ queryKey: ['skills-for-rating'] })
    queryClient.invalidateQueries({ queryKey: ['employee-skills'] })
  }

  const resetSkillForm = () => {
    setSkillForm(initialSkillForm)
    setSkillError('')
    setEditingId(null)
    setSkillModal(false)
  }

  const closeRate = () => {
    setRateTarget(null)
    setRateError('')
  }

  const saveSkill = useMutation({
    mutationFn: ({ id, payload }) => (id ? api.put(`/skills/${id}`, payload) : api.post('/skills', payload)),
    onSuccess: () => {
      refresh()
      const wasEdit = Boolean(editingId)
      resetSkillForm()
      showNotice(wasEdit ? 'Skill updated successfully.' : 'Skill created successfully.')
    },
    onError: (err) => setSkillError(apiError(err, 'Failed to save skill.')),
  })

  const archiveSkill = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/skills/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); showNotice('Skill archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive skill.'), 'error'),
  })

  const restoreSkill = useMutation({
    mutationFn: (id) => api.post(`/skills/${id}/restore`),
    onSuccess: () => { refresh(); showNotice('Skill restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore skill.'), 'error'),
  })

  const saveAssessment = useMutation({
    mutationFn: ({ id, payload }) => (id ? api.put(`/employee-skills/${id}`, payload) : api.post('/employee-skills', payload)),
    onSuccess: () => {
      refresh()
      const wasEdit = Boolean(rateTarget?.assessment)
      closeRate()
      showNotice(wasEdit ? 'Skill rating updated.' : 'Skill rated.')
    },
    onError: (err) => setRateError(apiError(err, 'Failed to save the skill rating.')),
  })

  const archiveAssessment = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/employee-skills/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refresh(); showNotice('Skill rating archived.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive the skill rating.'), 'error'),
  })

  const restoreAssessment = useMutation({
    mutationFn: (id) => api.post(`/employee-skills/${id}/restore`),
    onSuccess: () => { refresh(); showNotice('Skill rating restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore the skill rating.'), 'error'),
  })

  const startSkillEdit = (skill) => {
    setSkillForm({
      competency_id: skill.competency_id,
      name: skill.name,
      description: skill.description || '',
      is_active: skill.is_active,
    })
    setEditingId(skill.id)
    setSkillError('')
    setSkillModal(true)
  }

  const submitSkill = (event) => {
    event.preventDefault()
    setSkillError('')
    saveSkill.mutate({ id: editingId, payload: { ...skillForm, competency_id: Number(skillForm.competency_id) } })
  }

  const openRate = (skill, assessment) => {
    setRateForm({ level: assessment?.level ? String(assessment.level) : '', evidence: assessment?.evidence || '' })
    setRateError('')
    setRateTarget({ skill, assessment })
  }

  const submitRate = (event) => {
    event.preventDefault()
    setRateError('')
    const payload = {
      employee_id: Number(rateEmployee),
      skill_id: Number(rateTarget.skill.id),
      level: Number(rateForm.level),
      evidence: rateForm.evidence,
    }
    saveAssessment.mutate({ id: rateTarget.assessment?.id || null, payload })
  }

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'assessment') archiveAssessment.mutate({ id: deleteTarget.id, reason })
    else archiveSkill.mutate({ id: deleteTarget.id, reason })
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    if (restoreTarget.type === 'assessment') restoreAssessment.mutate(restoreTarget.id)
    else restoreSkill.mutate(restoreTarget.id)
    setRestoreTarget(null)
  }

  const clearFilters = () => {
    setSearchInput('')
    setSearch('')
    setFilters(emptyFilters)
    setPage(1)
  }

  return (
    <div className="space-y-6">
      <section aria-labelledby="skills-list-heading">
        <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
          <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
              <h2 id="skills-list-heading" className="text-base font-semibold text-slate-900">Skills portfolio</h2>
              <p className="mt-0.5 text-xs text-slate-500">{skills?.total ?? 0} matching skills</p>
            </div>
            <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[1.5fr_repeat(3,_1fr)_auto]">
              <label className="relative">
                <span className="sr-only">Search skills</span>
                <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                <input
                  type="search"
                  value={searchInput}
                  onChange={(event) => setSearchInput(event.target.value)}
                  placeholder="Search skills"
                  className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </label>
              <select
                aria-label="Filter by competency"
                value={filters.competency_id}
                onChange={(event) => setFilters((current) => ({ ...current, competency_id: event.target.value }))}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All competencies</option>
                {competencies?.map((comp) => (
                  <option key={comp.id} value={comp.id}>{comp.name}</option>
                ))}
              </select>
              <select
                aria-label="Filter by status"
                value={filters.is_active}
                onChange={(event) => setFilters((current) => ({ ...current, is_active: event.target.value }))}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
              >
                <option value="">All statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
              </select>
              <button
                type="button"
                onClick={() => { resetSkillForm(); setSkillModal(true) }}
                className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
              >
                <i className="fa-solid fa-plus" aria-hidden="true" />New skill
              </button>
              <button
                type="button"
                onClick={clearFilters}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear
              </button>
            </div>
          </div>
          <div className="mt-4 max-w-sm"><ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="Skills archive filter" /></div>
        </div>

        {isError ? (
          <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
            <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
            <h3 className="mt-3 font-semibold text-slate-900">Could not load skills</h3>
            <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
            <button type="button" onClick={refetch} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
          </div>
        ) : isLoading ? (
          <div className="space-y-4" aria-label="Loading skills">
            {Array.from({ length: 3 }, (_, index) => <div key={index} className="h-32 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
          </div>
        ) : skillList.length === 0 ? (
          <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
            <i className="fa-solid fa-puzzle-piece text-3xl text-slate-300" aria-hidden="true" />
            <h3 className="mt-3 font-semibold text-slate-800">No skills found</h3>
            <p className="mt-1 text-sm text-slate-500">Create one or adjust the current filters.</p>
          </div>
        ) : (
          <div className="space-y-4">
            {groups.map((group) => (
              <section key={group.name} className="rounded-xl border border-slate-200 bg-white shadow-sm" aria-label={`Skills in ${group.name}`}>
                <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                  <h3 className="text-sm font-semibold text-slate-900">{group.name}</h3>
                  <span className="text-xs font-medium text-slate-400">{group.items.length} {group.items.length === 1 ? 'skill' : 'skills'}</span>
                </div>
                <ul className="divide-y divide-slate-100">
                  {group.items.map((skill) => (
                    <li key={skill.id} className="flex items-start justify-between gap-3 px-4 py-3">
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                          <p className="text-sm font-semibold text-slate-900">{skill.name}</p>
                          <span className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ${skill.is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-600'}`}>
                            {skill.is_active ? 'Active' : 'Inactive'}
                          </span>
                          {skill.archived_at && (
                            <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                              <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                            </span>
                          )}
                        </div>
                        <p className="mt-0.5 line-clamp-2 text-xs text-slate-500">{skill.description || 'No description provided.'}</p>
                      </div>
                      <div className="flex shrink-0 items-center gap-1">
                        {skill.archived_at ? (
                          <button
                            type="button"
                            onClick={() => setRestoreTarget({ type: 'skill', id: skill.id, name: skill.name })}
                            aria-label={`Restore ${skill.name}`}
                            title="Restore skill"
                            className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                          >
                            <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                          </button>
                        ) : (
                          <>
                            <button
                              type="button"
                              onClick={() => startSkillEdit(skill)}
                              aria-label={`Edit ${skill.name}`}
                              title="Edit skill"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                            >
                              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                            </button>
                            <button
                              type="button"
                              onClick={() => setDeleteTarget({ type: 'skill', id: skill.id, name: skill.name })}
                              aria-label={`Archive ${skill.name}`}
                              title="Archive skill"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                            >
                              <i className="fa-solid fa-box-archive" aria-hidden="true" />
                            </button>
                          </>
                        )}
                      </div>
                    </li>
                  ))}
                </ul>
              </section>
            ))}
          </div>
        )}
        {isFetching && !isLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing skills...</p>}
        <div className="mt-4">
          <Pagination
            currentPage={skills?.current_page || 1}
            lastPage={skills?.last_page || 1}
            total={skills?.total || 0}
            from={skills?.from || 0}
            to={skills?.to || 0}
            onPageChange={setPage}
          />
        </div>
      </section>

      <section aria-labelledby="skill-assessments-heading" className="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div className="border-b border-slate-200 p-4 sm:p-5">
          <h2 id="skill-assessments-heading" className="text-base font-semibold text-slate-900">Skill assessments</h2>
          <p className="mt-0.5 text-xs text-slate-500">Rate an employee&apos;s skills within a competency.</p>
          <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <label className="block">
              <span className="text-xs font-semibold text-slate-700">Employee</span>
              <select
                value={rateEmployee}
                onChange={(event) => setRateEmployee(event.target.value)}
                className={fieldClass}
              >
                <option value="">Select employee</option>
                {employees?.map((emp) => (
                  <option key={emp.id} value={emp.id}>{emp.user?.name} ({emp.employee_code})</option>
                ))}
              </select>
            </label>
            <label className="block">
              <span className="text-xs font-semibold text-slate-700">Competency</span>
              <select
                value={rateCompetency}
                onChange={(event) => setRateCompetency(event.target.value)}
                className={fieldClass}
              >
                <option value="">Select competency</option>
                {competencies?.map((comp) => (
                  <option key={comp.id} value={comp.id}>{comp.name}</option>
                ))}
              </select>
            </label>
          </div>
        </div>

        {!rateEmployee || !rateCompetency ? (
          <p className="px-4 py-10 text-center text-sm text-slate-500">Pick an employee and a competency to rate its skills.</p>
        ) : assessmentsLoading ? (
          <div className="space-y-3 p-4" aria-label="Loading skill assessments">
            {Array.from({ length: 3 }, (_, index) => <div key={index} className="h-10 animate-pulse rounded-lg bg-slate-100" />)}
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[720px] text-left text-sm">
              <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                <tr>
                  <th className="py-3 pl-4 pr-4">Skill</th>
                  <th className="py-3 pr-4">Level</th>
                  <th className="py-3 pr-4">Evidence</th>
                  <th className="py-3 pr-4">Assessed</th>
                  <th className="py-3 pr-4 text-right">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {assessmentRows.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center">
                      <i className="fa-solid fa-puzzle-piece text-2xl text-slate-300" aria-hidden="true" />
                      <p className="mt-2 font-semibold text-slate-700">No skills under this competency</p>
                      <p className="mt-1 text-sm text-slate-500">Create skills above first, then rate them here.</p>
                    </td>
                  </tr>
                ) : (
                  assessmentRows.map(({ skill, assessment }) => (
                    <tr key={skill.id} className="transition-colors hover:bg-slate-50">
                      <td className="py-3 pl-4 pr-4">
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="font-semibold text-slate-900">{skill.name}</span>
                          {assessment?.archived_at && (
                            <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                              <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="py-3 pr-4">
                        {assessment ? (
                          <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ${proficiencyTone(assessment.level)}`}>
                            {assessment.level} – {levelLabel(ratingCompetency, assessment.level)}
                          </span>
                        ) : (
                          <span className="text-slate-400">—</span>
                        )}
                      </td>
                      <td className="max-w-[220px] py-3 pr-4">
                        <span className="line-clamp-2 text-xs text-slate-500">{assessment?.evidence || '—'}</span>
                      </td>
                      <td className="py-3 pr-4 text-xs text-slate-500">
                        {assessment ? (
                          <>
                            {assessment.assessor?.name || '—'}
                            {assessment.assessed_at && ` · ${new Date(assessment.assessed_at).toLocaleDateString()}`}
                          </>
                        ) : (
                          '—'
                        )}
                      </td>
                      <td className="py-3 pr-4">
                        <div className="flex items-center justify-end gap-1">
                          {assessment?.archived_at ? (
                            <button
                              type="button"
                              onClick={() => setRestoreTarget({ type: 'assessment', id: assessment.id, name: skill.name })}
                              aria-label={`Restore rating for ${skill.name}`}
                              title="Restore rating"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                            >
                              <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                            </button>
                          ) : (
                            <>
                              <button
                                type="button"
                                onClick={() => openRate(skill, assessment)}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                              >
                                <i className="fa-solid fa-star-half-stroke" aria-hidden="true" />
                                {assessment ? 'Update' : 'Rate'}
                              </button>
                              {assessment && (
                                <button
                                  type="button"
                                  onClick={() => setDeleteTarget({ type: 'assessment', id: assessment.id, name: skill.name })}
                                  aria-label={`Archive rating for ${skill.name}`}
                                  title="Archive rating"
                                  className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                >
                                  <i className="fa-solid fa-box-archive" aria-hidden="true" />
                                </button>
                              )}
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
        {assessmentsFetching && !assessmentsLoading && rateEmployee && rateCompetency && (
          <div className="border-t border-slate-100 px-5 py-2 text-xs font-medium text-slate-400">Refreshing ratings...</div>
        )}
      </section>

      <Modal isOpen={skillModal} onClose={resetSkillForm} title={editingId ? 'Edit skill' : 'Create skill'}>
        <SkillForm
          form={skillForm}
          setForm={setSkillForm}
          formError={skillError}
          editingId={editingId}
          competencies={competencies}
          isPending={saveSkill.isPending}
          onSubmit={submitSkill}
          onCancel={resetSkillForm}
        />
      </Modal>

      <Modal isOpen={!!rateTarget} onClose={closeRate} title={rateTarget?.assessment ? 'Update skill rating' : 'Rate skill'}>
        {rateTarget && (
          <SkillRateForm
            form={rateForm}
            setForm={setRateForm}
            formError={rateError}
            skill={rateTarget.skill}
            competency={ratingCompetency}
            isEditing={Boolean(rateTarget.assessment)}
            isPending={saveAssessment.isPending}
            onSubmit={submitRate}
            onCancel={closeRate}
          />
        )}
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        title={deleteTarget?.type === 'assessment' ? 'Archive skill rating' : 'Archive skill'}
        message={
          deleteTarget?.type === 'assessment'
            ? `Archive the rating for "${deleteTarget?.name || ''}"? You can restore it later.`
            : `Archive "${deleteTarget?.name || ''}"? You can restore it later from the Archived view.`
        }
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />
      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        title={restoreTarget?.type === 'assessment' ? 'Restore skill rating' : 'Restore skill'}
        message={
          restoreTarget?.type === 'assessment'
            ? `Restore the rating for "${restoreTarget?.name || ''}"? It returns to the active list.`
            : `Restore "${restoreTarget?.name || ''}"? It returns to the active list.`
        }
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </div>
  )
}
