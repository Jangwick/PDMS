export const competencyStatuses = {
  active: { label: 'Active', tone: 'bg-emerald-50 text-emerald-600' },
  inactive: { label: 'Inactive', tone: 'bg-slate-100 text-slate-600' },
}

export const proficiencyLevels = {
  1: { label: 'Beginner', tone: 'bg-red-50 text-red-600' },
  2: { label: 'Basic', tone: 'bg-orange-50 text-orange-600' },
  3: { label: 'Intermediate', tone: 'bg-amber-50 text-amber-600' },
  4: { label: 'Advanced', tone: 'bg-blue-50 text-blue-600' },
  5: { label: 'Expert', tone: 'bg-emerald-50 text-emerald-600' },
}

// Lowest level an Admin may certify. Mirrors EmployeeCompetency::CERTIFIABLE_LEVEL on the server.
export const certifiableLevel = 4

export function proficiencyLabel(level) {
  return proficiencyLevels[level]?.label || `Level ${level}`
}

export function proficiencyTone(level) {
  return proficiencyLevels[level]?.tone || 'bg-slate-100 text-slate-600'
}

export function proficiencyLevelsList(competency) {
  if (!competency?.proficiency_levels || competency.proficiency_levels.length === 0) {
    return ['Beginner', 'Basic', 'Intermediate', 'Advanced', 'Expert']
  }
  return competency.proficiency_levels
}
