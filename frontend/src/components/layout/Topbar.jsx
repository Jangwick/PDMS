import { useState } from 'react'
import { useAuthStore } from '../../store/authStore'

export default function Topbar() {
  const [search, setSearch] = useState('')
  const { user } = useAuthStore()

  return (
    <header className="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-6 flex-shrink-0 z-10">
      <div className="flex items-center gap-4 flex-1">
        <div className="relative w-full max-w-md">
          <i className="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search employees, documents, etc..."
            className="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-blue/20 focus:border-brand-blue/50 transition-all"
          />
        </div>
      </div>

      <div className="flex items-center gap-5">
        <button className="relative text-slate-400 hover:text-slate-600 transition-colors">
          <i className="fa-regular fa-bell text-lg"></i>
          <span className="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full text-[10px] text-white flex items-center justify-center font-bold border-2 border-white">
            2
          </span>
        </button>

        <button className="relative text-slate-400 hover:text-slate-600 transition-colors">
          <i className="fa-regular fa-envelope text-lg"></i>
          <span className="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full text-[10px] text-white flex items-center justify-center font-bold border-2 border-white">
            5
          </span>
        </button>

        <div className="flex items-center gap-2 pl-4 border-l border-slate-200 cursor-pointer">
          <img
            alt={user?.name || 'User'}
            className="w-8 h-8 rounded-full"
            src={
              user?.avatar ||
              'https://ui-avatars.com/api/?name=' +
                encodeURIComponent(user?.name || 'User') +
                '&background=1e3a8a&color=fff'
            }
          />
          <div className="hidden md:block">
            <p className="text-sm font-semibold text-slate-700 leading-tight">
              {user?.name || 'User'}
            </p>
            <p className="text-xs text-slate-500 leading-tight">
              {user?.role || 'Employee'}
            </p>
          </div>
        </div>
      </div>
    </header>
  )
}
