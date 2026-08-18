export default function StatCard({ title, value, icon, iconBg, iconColor, isLoading }) {
  return (
    <div className="bg-white rounded-xl p-4 border border-slate-200 shadow-sm flex items-center gap-4">
      <div
        className={`w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 ${iconBg} ${iconColor}`}
      >
        <i className={`fa-solid ${icon} text-lg`}></i>
      </div>
      <div>
        <p className="text-xs font-medium text-slate-500 mb-1">{title}</p>
        <h3 className="text-2xl font-bold text-slate-800">{isLoading ? '-' : value}</h3>
      </div>
    </div>
  )
}
