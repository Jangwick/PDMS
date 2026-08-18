const statusColors = {
  emerald: 'bg-emerald-50 text-emerald-600',
  amber: 'bg-amber-50 text-amber-600',
  blue: 'bg-blue-50 text-brand-blue',
  red: 'bg-red-50 text-brand-red',
  slate: 'bg-slate-100 text-slate-600',
}

const activityLabels = {
  goal: { icon: 'fa-bullseye', color: 'bg-blue-500', text: 'Goal' },
  performance_review: { icon: 'fa-chart-line', color: 'bg-purple-500', text: 'Review' },
  recognition: { icon: 'fa-award', color: 'bg-orange-500', text: 'Recognition' },
  course: { icon: 'fa-book-open', color: 'bg-teal-500', text: 'Course' },
  training: { icon: 'fa-chalkboard-user', color: 'bg-brand-light-orange', text: 'Training' },
}

export default function ActivityRow({ item }) {
  const meta = activityLabels[item.type] || {
    icon: 'fa-circle',
    color: 'bg-slate-500',
    text: item.type,
  }
  const statusClass = statusColors[item.status_color] || statusColors.slate

  return (
    <tr className="hover:bg-slate-50">
      <td className="py-3 pr-4">
        <span className="inline-flex items-center gap-2 text-sm">
          <span className={`w-6 h-6 rounded-full ${meta.color} flex items-center justify-center`}>
            <i className={`fa-solid ${meta.icon} text-white text-xs`}></i>
          </span>
          <span className="font-medium text-slate-700">{meta.text}</span>
        </span>
      </td>
      <td className="py-3 pr-4 text-slate-800">{item.employee}</td>
      <td className="py-3 pr-4 text-slate-600">
        {item.title}
        {item.description && item.description !== item.title && (
          <span className="block text-xs text-slate-500 truncate max-w-xs">
            {item.description}
          </span>
        )}
      </td>
      <td className="py-3 pr-4 text-slate-500 whitespace-nowrap">
        {item.created_at ? new Date(item.created_at).toLocaleString() : '-'}
      </td>
      <td className="py-3">
        <span
          className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${statusClass}`}
        >
          {item.status}
        </span>
      </td>
    </tr>
  )
}
