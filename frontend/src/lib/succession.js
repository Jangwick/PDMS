export const positionStatuses = {
  active: { label: 'Active', tone: 'bg-emerald-50 text-emerald-600' },
  filled: { label: 'Filled', tone: 'bg-blue-50 text-blue-600' },
  closed: { label: 'Closed', tone: 'bg-slate-100 text-slate-600' },
}

export const urgencyLevels = {
  low: { label: 'Low', tone: 'bg-slate-100 text-slate-600' },
  medium: { label: 'Medium', tone: 'bg-amber-50 text-amber-600' },
  high: { label: 'High', tone: 'bg-orange-50 text-orange-600' },
  critical: { label: 'Critical', tone: 'bg-red-50 text-red-600' },
}

export const readinessLevels = {
  not_ready: { label: 'Not Ready', tone: 'bg-amber-50 text-amber-600' },
  high_potential: { label: 'High Potential', tone: 'bg-blue-50 text-blue-600' },
  ready: { label: 'Ready', tone: 'bg-emerald-50 text-emerald-600' },
}

export const successorStatuses = {
  active: { label: 'Active', tone: 'bg-emerald-50 text-emerald-600' },
  on_hold: { label: 'On Hold', tone: 'bg-amber-50 text-amber-600' },
  withdrawn: { label: 'Withdrawn', tone: 'bg-slate-100 text-slate-600' },
}

export function positionStatusLabel(status) {
  return positionStatuses[status]?.label || status
}

export function positionStatusTone(status) {
  return positionStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}

export function urgencyLabel(level) {
  return urgencyLevels[level]?.label || level
}

export function urgencyTone(level) {
  return urgencyLevels[level]?.tone || 'bg-slate-100 text-slate-600'
}

export function readinessLabel(level) {
  return readinessLevels[level]?.label || level
}

export function readinessTone(level) {
  return readinessLevels[level]?.tone || 'bg-slate-100 text-slate-600'
}

export function successorStatusLabel(status) {
  return successorStatuses[status]?.label || status
}

export function successorStatusTone(status) {
  return successorStatuses[status]?.tone || 'bg-slate-100 text-slate-600'
}
