import { useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { useAuthStore } from '../../store/authStore'

const routeTitles = [
  ['/employees', 'Employees'],
  ['/goals', 'Goals'],
  ['/performance', 'Performance Management'],
  ['/competencies', 'Competency Management'],
  ['/learning', 'Learning Management'],
  ['/training', 'Training Management'],
  ['/succession', 'Succession Planning'],
  ['/recognitions', 'Social Recognition'],
  ['/reports', 'Reports'],
  ['/audit-logs', 'Audit Logs'],
  ['/settings', 'Settings'],
]

export default function Topbar({ sidebarOpen, onMenuClick }) {
  const [search, setSearch] = useState('')
  const [isOpen, setIsOpen] = useState(false)
  const dropdownRef = useRef(null)
  const { user, roles, logout } = useAuthStore()
  const location = useLocation()
  const navigate = useNavigate()
  const pageTitle = routeTitles.find(([path]) => location.pathname.startsWith(path))?.[1] || 'Dashboard'

  const primaryRole = Array.isArray(roles) && roles.length > 0
    ? (typeof roles[0] === 'string' ? roles[0] : roles[0]?.name)
    : (user?.role || 'Employee')

  useEffect(() => {
    const handleClickOutside = (event) => {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
        setIsOpen(false)
      }
    }
    document.addEventListener('mousedown', handleClickOutside)
    return () => document.removeEventListener('mousedown', handleClickOutside)
  }, [])

  const handleLogout = () => {
    setIsOpen(false)
    logout()
    navigate('/login', { replace: true })
  }

  const handleProfile = () => {
    setIsOpen(false)
    navigate('/settings')
  }

  return (
    <header className="relative z-20 flex h-16 shrink-0 items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 sm:px-6">
      <div className="flex min-w-0 flex-1 items-center gap-2 sm:gap-4">
        <button
          type="button"
          onClick={onMenuClick}
          className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 shadow-sm hover:bg-slate-50 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-blue/20 md:hidden"
          aria-label="Open navigation menu"
          aria-controls="app-sidebar"
          aria-expanded={sidebarOpen}
        >
          <i className="fa-solid fa-bars text-lg" aria-hidden="true" />
        </button>
        <p className="min-w-0 flex-1 truncate text-sm font-semibold text-slate-700 sm:hidden" title={pageTitle}>
          {pageTitle}
        </p>
        <div className="relative hidden w-full max-w-md sm:block">
          <i className="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-400" aria-hidden="true" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search employees, documents, etc..."
            className="w-full rounded-lg border border-slate-200 bg-slate-50 py-2 pl-9 pr-4 text-sm transition-all focus:border-brand-blue/50 focus:outline-none focus:ring-2 focus:ring-brand-blue/20"
          />
        </div>
      </div>

      <div className="flex shrink-0 items-center gap-3 sm:gap-5">
        <button type="button" className="relative text-slate-400 transition-colors hover:text-slate-600" aria-label="Notifications">
          <i className="fa-regular fa-bell text-lg" aria-hidden="true" />
          <span className="absolute -right-1 -top-1 flex h-4 w-4 items-center justify-center rounded-full border-2 border-white bg-red-500 text-[10px] font-bold text-white">
            2
          </span>
        </button>

        <div ref={dropdownRef} className="relative">
          <button
            type="button"
            onClick={() => setIsOpen((prev) => !prev)}
            className="flex items-center gap-2 rounded-full border border-slate-200 bg-white py-1.5 pl-1.5 pr-3 text-left shadow-sm transition-all hover:border-slate-300 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-brand-blue/20"
            aria-haspopup="true"
            aria-expanded={isOpen}
            aria-label="Open profile menu"
          >
            <img
              alt={user?.name || 'User'}
              className="h-8 w-8 rounded-full"
              src={
                user?.avatar ||
                'https://ui-avatars.com/api/?name=' +
                  encodeURIComponent(user?.name || 'User') +
                  '&background=1e3a8a&color=fff'
              }
            />
            <div className="hidden md:block">
              <p className="text-sm font-semibold leading-tight text-slate-700">
                {user?.name || 'User'}
              </p>
              {primaryRole && primaryRole !== (user?.name || '') && (
                <p className="text-xs leading-tight text-slate-500">{primaryRole}</p>
              )}
            </div>
            <i className={`fa-solid fa-chevron-down text-xs text-slate-400 transition-transform ${isOpen ? 'rotate-180' : ''}`} aria-hidden="true" />
          </button>

          {isOpen && (
            <div className="absolute right-0 z-50 mt-2 w-48 rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
              <div className="border-b border-slate-100 px-4 py-3">
                <p className="text-sm font-semibold text-slate-900">{user?.name || 'User'}</p>
                <p className="text-xs text-slate-500">{user?.email || ''}</p>
              </div>
              <button
                type="button"
                onClick={handleProfile}
                className="flex w-full items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50"
              >
                <i className="fa-regular fa-user w-4" aria-hidden="true" />
                Profile
              </button>
              <button
                type="button"
                onClick={handleLogout}
                className="flex w-full items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50"
              >
                <i className="fa-solid fa-arrow-right-from-bracket w-4" aria-hidden="true" />
                Logout
              </button>
            </div>
          )}
        </div>
      </div>
    </header>
  )
}
