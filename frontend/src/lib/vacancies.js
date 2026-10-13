// Phase 5 shared vocabulary: vacancy fields on job positions, the
// position_qualifications catalog, per-employee fit verdicts, and the
// successor readiness basis (docs/prompts/panel-revisions-devin.md §7).

import { readinessLevels } from './succession'

// Re-exported so Phase 5 surfaces can pull every label from one module.
export { readinessLevels }

export const qualificationTypes = {
  competency: { label: 'Competency', icon: 'fa-award' },
  skill: { label: 'Skill', icon: 'fa-screwdriver-wrench' },
  training: { label: 'Training', icon: 'fa-chalkboard-user' },
  certification: { label: 'Certification', icon: 'fa-certificate' },
  education: { label: 'Education', icon: 'fa-graduation-cap' },
  experience: { label: 'Experience', icon: 'fa-briefcase' },
  other: { label: 'Other', icon: 'fa-circle-question' },
}

// The verdicts PositionFitService returns per qualification item.
export const fitVerdicts = {
  met: { label: 'Met', tone: 'bg-emerald-50 text-emerald-600', icon: 'fa-circle-check' },
  unmet: { label: 'Unmet', tone: 'bg-red-50 text-red-600', icon: 'fa-circle-xmark' },
  manual_check: { label: 'Manual check', tone: 'bg-amber-50 text-amber-600', icon: 'fa-user-check' },
}

// The four parts of the readiness basis (ReadinessService). `weight` is the
// documented share of the 0–100 score; a part reported missing shows
// "no HR2 data" instead of a number.
export const basisComponents = {
  competency_fit: { label: 'Competency fit', icon: 'fa-puzzle-piece', weight: 40 },
  performance: { label: 'Performance', icon: 'fa-chart-line', weight: 25 },
  workforce: { label: 'Workforce reliability', icon: 'fa-calendar-check', weight: 20 },
  tenure: { label: 'Tenure & experience', icon: 'fa-briefcase', weight: 15 },
}

// Where workforce_records rows come from.
export const workforceSources = {
  hr2_api: { label: 'HR2 API', tone: 'bg-blue-50 text-blue-600' },
  csv_import: { label: 'CSV import', tone: 'bg-violet-50 text-violet-600' },
  manual: { label: 'Manual', tone: 'bg-slate-100 text-slate-600' },
  demo: { label: 'Demo', tone: 'bg-slate-100 text-slate-500' },
}

export function qualificationTypeLabel(type) {
  return qualificationTypes[type]?.label || String(type || '').replaceAll('_', ' ')
}

export function qualificationTypeIcon(type) {
  return qualificationTypes[type]?.icon || 'fa-circle-question'
}

export function verdictTone(verdict) {
  return fitVerdicts[verdict]?.tone || 'bg-slate-100 text-slate-600'
}

export function verdictLabel(verdict) {
  return fitVerdicts[verdict]?.label || String(verdict || '').replaceAll('_', ' ')
}

export function verdictIcon(verdict) {
  return fitVerdicts[verdict]?.icon || 'fa-circle-question'
}

// "Meets requirements (n/m) — fit X%"; degrades while a payload is partial.
export function fitLabel(fit) {
  if (!fit) return '—'
  const met = fit.required_met ?? 0
  const total = fit.required_total ?? 0
  const percent = fit.fit_percent ?? fit.fit ?? null
  const base = `Meets requirements (${met}/${total})`
  return percent === null || percent === undefined ? base : `${base} — fit ${percent}%`
}

// Whole days the position has been vacant for ("vacant N days" in the UI).
export function vacantDays(vacantSince) {
  if (!vacantSince) return null
  const start = new Date(vacantSince)
  if (Number.isNaN(start.getTime())) return null
  return Math.max(0, Math.floor((Date.now() - start.getTime()) / 86400000))
}

export function vacantDaysLabel(vacantSince) {
  const days = vacantDays(vacantSince)
  if (days === null) return null
  return `vacant ${days} ${days === 1 ? 'day' : 'days'}`
}

// Tone by how long the seat has been open: the older the vacancy, the hotter it reads.
export function vacancyUrgencyTone(vacantSince) {
  const days = vacantDays(vacantSince)
  if (days === null) return 'bg-slate-100 text-slate-600'
  if (days > 180) return 'bg-red-50 text-red-600'
  if (days > 90) return 'bg-orange-50 text-orange-600'
  if (days > 30) return 'bg-amber-50 text-amber-600'
  return 'bg-slate-100 text-slate-600'
}

// The successor's basis JSON: already an object, a JSON string, or nothing.
export function normalizeBasis(basis) {
  if (typeof basis === 'string') {
    try {
      basis = JSON.parse(basis)
    } catch {
      return null
    }
  }
  return basis && typeof basis === 'object' ? basis : null
}

// One basis component normalized: the API may give a bare number, an object
// ({score, weight, detail, ...}), or nothing — missing means "no data".
export function basisComponent(basis, key) {
  const raw = basis?.components?.[key]
  const fallbackWeight = basisComponents[key]?.weight ?? null
  if (raw === null || raw === undefined) {
    return { score: null, weight: fallbackWeight, detail: '', missing: true }
  }
  if (typeof raw === 'number' || typeof raw === 'string') {
    const score = Number(raw)
    return { score: Number.isNaN(score) ? null : score, weight: fallbackWeight, detail: '', missing: Number.isNaN(score) }
  }
  const score = raw.score ?? raw.value ?? raw.points ?? null
  let weight = raw.weight ?? raw.share ?? fallbackWeight
  // A weight stored as a fraction (0.4) displays as a percent (40).
  if (weight !== null && weight !== undefined && Number(weight) <= 1) weight = Number(weight) * 100
  return {
    score: score === null || score === undefined ? null : Number(score),
    weight: weight === null || weight === undefined ? null : Number(weight),
    detail: raw.detail ?? raw.note ?? raw.description ?? '',
    missing: Boolean(raw.missing ?? raw.no_data ?? raw.unavailable) || score === null || score === undefined,
  }
}

export function basisComponentLabel(key) {
  return basisComponents[key]?.label || String(key || '').replaceAll('_', ' ')
}

export function basisComponentIcon(key) {
  return basisComponents[key]?.icon || 'fa-chart-simple'
}

// The period the workforce part of the basis was computed over, whichever
// shape it arrives in ("2025-10 – 2026-10", {from,to}, {start,end}).
export function basisPeriodLabel(basis) {
  const period = basis?.period ?? basis?.workforce?.period ?? basis?.components?.workforce?.period
  if (!period) return ''
  if (typeof period === 'string') return period
  const from = period.from ?? period.start ?? period.period_start
  const to = period.to ?? period.end ?? period.period_end
  if (from && to) return `${from} – ${to}`
  return from || to || ''
}

export function workforceSourceLabel(source) {
  return workforceSources[source]?.label || String(source || '').replaceAll('_', ' ')
}

export function workforceSourceTone(source) {
  return workforceSources[source]?.tone || 'bg-slate-100 text-slate-600'
}

export function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

export function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

export const initialQualificationForm = {
  type: 'competency',
  competency_id: '',
  skill_id: '',
  training_id: '',
  min_level: '',
  description: '',
  is_required: true,
  weight: '3',
}

// The payload for POST /job-positions/{id}/qualifications; empty refs/levels
// go out as absent rather than blank strings.
export function qualificationPayload(form) {
  const payload = {
    type: form.type,
    is_required: !!form.is_required,
    weight: form.weight === '' ? undefined : Number(form.weight),
    min_level: form.min_level === '' ? undefined : Number(form.min_level),
    description: form.description.trim() || undefined,
  }
  if (form.competency_id) payload.competency_id = Number(form.competency_id)
  if (form.skill_id) payload.skill_id = Number(form.skill_id)
  if (form.training_id) payload.training_id = Number(form.training_id)
  return payload
}

export const initialPositionDetailsForm = {
  headcount: '1',
  vacancies: '0',
  vacant_since: '',
  education_requirement: '',
  experience_years_required: '',
}

export function positionDetailsFormFrom(position) {
  return {
    headcount: position?.headcount ?? '1',
    vacancies: position?.vacancies ?? '0',
    vacant_since: position?.vacant_since ? String(position.vacant_since).split('T')[0] : '',
    education_requirement: position?.education_requirement || '',
    experience_years_required: position?.experience_years_required ?? '',
  }
}

export function positionDetailsPayload(form) {
  return {
    headcount: form.headcount === '' ? 0 : Number(form.headcount),
    vacancies: form.vacancies === '' ? 0 : Number(form.vacancies),
    vacant_since: form.vacant_since || null,
    education_requirement: form.education_requirement.trim() || null,
    experience_years_required: form.experience_years_required === '' ? null : Number(form.experience_years_required),
  }
}
