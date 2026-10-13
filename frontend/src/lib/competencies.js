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

// The five standard names offered by the criteria editor's label select.
export const standardLevelLabels = Object.values(proficiencyLevels).map((option) => option.label)

// The display label for one level of a competency: its criteria label when the
// competency defines level criteria, else the standard scale name.
export function levelLabel(competency, level) {
  const row = competency?.level_criteria?.find((item) => Number(item.level) === Number(level))
  return row?.label || proficiencyLevels[level]?.label || `Level ${level}`
}

// The criteria text for one level, when the competency defines it.
export function levelCriteria(competency, level) {
  return competency?.level_criteria?.find((item) => Number(item.level) === Number(level))?.criteria || ''
}

// Five editor rows for the competency form: the competency's own criteria when
// present, else its legacy labels, else the standard scale. `customLabel` flags
// rows whose label is not one of the standard names, so the form shows the
// custom-label input instead of a picked option.
export function levelCriteriaRows(competency) {
  const criteria = Array.isArray(competency?.level_criteria) ? competency.level_criteria : []
  const legacyLabels = Array.isArray(competency?.proficiency_levels) ? competency.proficiency_levels : []
  return [1, 2, 3, 4, 5].map((level) => {
    const row = criteria.find((item) => Number(item.level) === level)
    const label = row?.label || legacyLabels[level - 1] || proficiencyLevels[level].label
    return {
      level,
      label,
      customLabel: Boolean(label) && !standardLevelLabels.includes(label),
      criteria: row?.criteria ?? '',
      evidence_examples: row?.evidence_examples ?? '',
    }
  })
}
