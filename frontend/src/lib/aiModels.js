// Phase 6 shared vocabulary for the AI Models page (docs/prompts/panel-revisions-devin.md §8):
// the two committed models, predicted-class tones, and the defensive readers the
// admin accuracy page needs. Conventions mirror lib/vacancies.js.

// The committed models, in display order (M1 first, then M2).
export const aiModelKeys = ['m1', 'm2']

export const aiModels = {
  m1: { label: 'Readiness', tone: 'bg-blue-50 text-blue-600' },
  m2: { label: 'Perf. band', tone: 'bg-violet-50 text-violet-600' },
}

// Pill tone per predicted class: a prediction that needs intervention reads red,
// a middling one amber, a good-standing one emerald.
export const predictionTones = {
  not_ready: 'bg-red-50 text-red-600',
  needs_attention: 'bg-red-50 text-red-600',
  high_potential: 'bg-amber-50 text-amber-600',
  on_track: 'bg-amber-50 text-amber-600',
  ready: 'bg-emerald-50 text-emerald-600',
  strong: 'bg-emerald-50 text-emerald-600',
}

// M1 then M2; a model the vocabulary doesn't know keeps its place at the end.
export function sortModels(models) {
  const rank = (model) => {
    const index = aiModelKeys.indexOf(model?.key)
    return index === -1 ? aiModelKeys.length : index
  }
  return asList(models).slice().sort((a, b) => rank(a) - rank(b))
}

export function modelLabel(key) {
  return aiModels[key]?.label || String(key || '').toUpperCase() || 'Model'
}

export function modelTone(key) {
  return aiModels[key]?.tone || 'bg-slate-100 text-slate-600'
}

// 'needs_attention' → 'needs attention' — the API sends the raw class keys.
export function humanize(value) {
  return String(value || '').replaceAll('_', ' ')
}

export function predictionLabel(label) {
  return humanize(label) || '—'
}

export function predictionTone(label) {
  return predictionTones[label] || 'bg-slate-100 text-slate-600'
}

// A 0–1 fraction (the contract) as a display percent; >1 is read as already a
// percent so a sloppy payload still shows a sane number.
export function fmtPct(value, digits = 1) {
  if (value === null || value === undefined || value === '') return '—'
  const number = Number(value)
  if (Number.isNaN(number)) return '—'
  const percent = number <= 1 ? number * 100 : number
  return `${percent.toFixed(digits)}%`
}

// The object carrying Laravel paginator fields (current_page, last_page, total,
// from, to): the payload itself, or payload.data when rows sit one level deeper.
export function paginatorOf(payload) {
  if (!payload || typeof payload !== 'object' || Array.isArray(payload)) return null
  if (Array.isArray(payload.data?.data)) return payload.data
  return payload
}

// The log row's employee name arrives in one of three shapes depending on how
// the backend eager-loads it.
export function predictionEmployeeName(row) {
  return row?.employee?.name || row?.employee?.user?.name || row?.employee_name || '—'
}

// followed: true = suggestion taken, false = overridden, null = undecided.
export function followedState(followed) {
  if (followed === true || followed === 1) return 'yes'
  if (followed === false || followed === 0) return 'no'
  return 'pending'
}

// How many logged predictions already have an Admin decision behind them. The
// contract only guarantees `followed_rate`, so an explicit count wins when the
// payload carries one; otherwise count what is visible — but only when the
// current page is the whole set, or the count would under-report.
export function decidedPredictionCount(payload) {
  if (typeof payload?.decided === 'number') return payload.decided
  if (typeof payload?.decided_count === 'number') return payload.decided_count
  const rows = asList(payload)
  const total = Number(paginatorOf(payload)?.total)
  if (Number.isFinite(total) && rows.length < total) return null
  return rows.filter((row) => row?.followed !== null && row?.followed !== undefined).length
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
