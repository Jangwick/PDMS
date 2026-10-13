// Live password rules shown under a password field (DESIGN.md field-hint pattern).
// The last row is server-side only: the client cannot know the password history,
// so it renders as a hint instead of a check.
export default function PasswordChecklist({ password = '', userName = '', userEmail = '' }) {
  const lowered = password.toLowerCase()
  const personal = [userName?.trim().toLowerCase(), String(userEmail || '').split('@')[0].toLowerCase()]
    .filter((value) => value && value.length >= 3)

  const rules = [
    { label: 'At least 12 characters', met: password.length >= 12 },
    { label: 'Upper and lower case letters', met: /[a-z]/.test(password) && /[A-Z]/.test(password) },
    { label: 'A number', met: /\d/.test(password) },
    { label: 'A symbol', met: /[^A-Za-z0-9]/.test(password) },
    { label: 'Not your name or email address', met: !personal.some((value) => lowered.includes(value)) },
  ]

  return (
    <ul className="mt-2 space-y-1 text-xs">
      {rules.map((rule) => (
        <li key={rule.label} className={`flex items-center gap-2 ${rule.met ? 'text-emerald-600' : 'text-slate-500'}`}>
          <i className={`fa-solid ${rule.met ? 'fa-check' : 'fa-circle'} w-3.5 text-center`} aria-hidden="true" />
          {rule.label}
        </li>
      ))}
      <li className="flex items-center gap-2 text-slate-400" title="Checked when you save">
        <i className="fa-solid fa-circle-info w-3.5 text-center" aria-hidden="true" />
        Not one of your last 5 passwords
      </li>
    </ul>
  )
}
