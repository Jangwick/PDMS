import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { recognitionStatuses } from '../../lib/recognition'

// Everyone who has received one badge or one recognition category, newest first.
export default function AwardRecipients({ award }) {
  const filter = award.type === 'badge' ? 'badge_id' : 'recognition_category_id'
  const { data, isLoading, error } = useQuery({
    // Under "recognitions" so a new grant refreshes the list.
    queryKey: ['recognitions', 'recipients', award.type, award.item.id],
    // ponytail: the latest 100; page through them if an award is ever given more often than that.
    queryFn: async () => (await api.get(`/recognitions?${filter}=${award.item.id}&per_page=100`)).data,
    staleTime: 0,
  })

  if (isLoading) {
    return <div className="space-y-3" aria-busy="true">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-14 animate-pulse rounded-lg bg-slate-100" />)}</div>
  }

  if (error) {
    return <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error.response?.data?.message || 'Could not load who received this. Please try again.'}</p>
  }

  const recognitions = data?.data || []

  return (
    <div className="space-y-4">
      <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3">
        <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl ${award.type === 'badge' ? 'bg-amber-50 text-amber-600' : 'bg-blue-50 text-blue-600'}`}>
          <i className={`fa-solid ${award.type === 'badge' ? award.item.icon || 'fa-award' : 'fa-tag'}`} aria-hidden="true" />
        </span>
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold text-slate-900">{award.item.name}</p>
          <p className="text-xs text-slate-500">{data?.total ?? recognitions.length} {(data?.total ?? recognitions.length) === 1 ? 'time' : 'times'} given</p>
        </div>
      </div>

      {recognitions.length === 0 ? (
        <p className="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">Nobody has received this yet.</p>
      ) : (
        <ul className="max-h-96 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200">
          {recognitions.map((recognition) => {
            const status = recognitionStatuses[recognition.status]

            return (
              <li key={recognition.id} className="p-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="text-sm font-semibold text-slate-900">{recognition.to_employee?.user?.name || `Employee #${recognition.to_employee_id}`}</p>
                  {recognition.status !== 'approved' && status && <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${status.tone}`}>{status.label}</span>}
                </div>
                <p className="mt-0.5 text-xs text-slate-500">
                  {recognition.recognized_at ? new Date(recognition.recognized_at).toLocaleDateString() : 'No date'}
                  {recognition.from_employee?.user?.name && ` · from ${recognition.from_employee.user.name}`}
                  {recognition.points > 0 && ` · ${recognition.points} pts`}
                </p>
                {recognition.description && <p className="mt-1 text-xs text-slate-600">{recognition.description}</p>}
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
