export default function StatCard({ title, value, icon, iconBg, iconColor, accent, helper, isLoading }) {
  return (
    <article className="relative overflow-hidden rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
      <span className={`absolute inset-x-0 top-0 h-1 ${accent}`} aria-hidden="true" />
      <div className="flex items-start justify-between gap-4">
        <div className="min-w-0">
          <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{title}</p>
          {isLoading ? (
            <div className="mt-3 h-8 w-16 animate-pulse rounded bg-slate-100" aria-label={`Loading ${title}`} />
          ) : (
            <p className="mt-2 text-3xl font-bold tracking-tight text-slate-900">{value}</p>
          )}
          <p className="mt-2 truncate text-xs text-slate-500">{helper}</p>
        </div>
        <div className={`flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-lg ${iconBg} ${iconColor}`}>
          <i className={`fa-solid ${icon} text-base`} aria-hidden="true" />
        </div>
      </div>
    </article>
  )
}
