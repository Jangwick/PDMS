// Segmented Active | Archived | All switcher for list toolbars (DESIGN.md §5.12).
// The value feeds the `archived` list query parameter: '0' active only, '1' archived only, 'all' both.
const tabs = [
  { key: '0', label: 'Active' },
  { key: '1', label: 'Archived' },
  { key: 'all', label: 'All' },
]

export default function ArchiveTabs({ value, onChange, label = 'Active or archived records' }) {
  return (
    <div role="tablist" aria-label={label} className="flex gap-1 rounded-lg bg-slate-100 p-1">
      {tabs.map((tab) => (
        <button
          key={tab.key}
          type="button"
          role="tab"
          aria-selected={value === tab.key}
          onClick={() => onChange(tab.key)}
          className={`flex-1 rounded-md px-3 py-1.5 text-xs font-semibold transition ${value === tab.key ? 'bg-white text-brand-blue shadow-sm' : 'text-slate-600 hover:text-slate-900'}`}
        >
          {tab.label}
        </button>
      ))}
    </div>
  )
}
