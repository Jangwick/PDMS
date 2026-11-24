import { useEffect, useRef } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { useAuthStore } from '../../store/authStore'
import { prefetchRoute } from '../../lib/prefetch'

const baseNavItems = [
  { name: 'Dashboard', path: '/dashboard', icon: 'fa-border-all' },
  { name: 'Competency Management', path: '/competencies', icon: 'fa-layer-group' },
  { name: 'Learning Management', path: '/learning', icon: 'fa-book-open' },
  { name: 'Training Management', path: '/training', icon: 'fa-chalkboard-user' },
  { name: 'Goals', path: '/goals', icon: 'fa-bullseye' },
  { name: 'Performance Management', path: '/performance', icon: 'fa-chart-line' },
  { name: 'Succession Planning', path: '/succession', icon: 'fa-sitemap' },
  { name: 'Social Recognition', path: '/recognitions', icon: 'fa-award' },
  { name: 'Reports', path: '/reports', icon: 'fa-chart-pie' },
  // Admin-only: the model accuracy page sits next to Reports, filtered out
  // below for everyone else.
  { name: 'AI Models', path: '/ai-models', icon: 'fa-brain', adminOnly: true },
  { name: 'Integrations', path: '/integrations', icon: 'fa-plug', adminOnly: true },
  // Not part of the module flow above, so it sits after it with Audit Logs.
  { name: 'Employees', path: '/employees', icon: 'fa-users' },
]

export default function Sidebar({ isOpen, onClose }) {
  const location = useLocation()
  const { user, roles } = useAuthStore()
  const queryClient = useQueryClient()
  const hoverTimer = useRef(null)

  useEffect(() => {
    if (!isOpen) return undefined

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') onClose()
    }
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    document.addEventListener('keydown', handleKeyDown)

    return () => {
      document.body.style.overflow = previousOverflow
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [isOpen, onClose])

  // Clear any pending hover prefetch timer on unmount
  useEffect(() => () => {
    if (hoverTimer.current) clearTimeout(hoverTimer.current)
  }, [])

  const allRoles = Array.isArray(roles) ? [...roles] : []
  if (Array.isArray(user?.roles)) {
    user.roles.forEach((role) => {
      const roleName = typeof role === 'string' ? role : role?.name
      if (roleName && ! allRoles.includes(roleName)) allRoles.push(roleName)
    })
  }

  // Menu by role. A trainer only runs their own teaching; an employee only
  // gets self-service views — Employees, Reports, Succession, Competency are
  // management surfaces the API refuses anyway. Admin keeps the full menu.
  const isTrainerOnly = allRoles.includes('Trainer') && !allRoles.includes('Admin')
  const isEmployeeOnly = allRoles.includes('Employee') && !allRoles.includes('Admin') && !allRoles.includes('Trainer')
  const navItems = isTrainerOnly
    ? [
        baseNavItems[0], // Dashboard
        baseNavItems[2], // Learning Management
        baseNavItems[3], // Training Management
        { name: 'Settings', path: '/settings', icon: 'fa-gear' },
      ]
    : allRoles.includes('Admin')
      ? [
          ...baseNavItems,
          { name: 'Audit Logs', path: '/audit-logs', icon: 'fa-shield-halved' },
          { name: 'Settings', path: '/settings', icon: 'fa-gear' },
        ]
      : isEmployeeOnly
        ? [
            baseNavItems[0], // Dashboard
            { ...baseNavItems[2], name: 'Learning Materials' }, // browse, not manage
            { ...baseNavItems[3], name: 'Trainings' },
            baseNavItems[4], // Goals
            { ...baseNavItems[5], name: 'My performance' }, // self-service view
            baseNavItems[7], // Social Recognition
            { name: 'Settings', path: '/settings', icon: 'fa-gear' },
          ]
        : baseNavItems.filter((item) => !item.adminOnly)

  const handleHover = (path) => {
    // Debounce prefetch so quick mouse movement across the sidebar
    // doesn't fire an API request for every link. 150ms is short
    // enough to feel instant on a deliberate hover but filters out
    // pass-through events.
    if (hoverTimer.current) clearTimeout(hoverTimer.current)
    hoverTimer.current = setTimeout(() => {
      prefetchRoute(queryClient, path)
      hoverTimer.current = null
    }, 150)
  }

  // Also prefetch on focus (keyboard navigation) for accessibility
  const handleFocus = (path) => {
    prefetchRoute(queryClient, path)
  }

  return (
    <>
      <aside
        id="app-sidebar"
        aria-label="Primary navigation"
        className={`fixed inset-y-0 left-0 z-40 flex h-full w-72 max-w-[85vw] flex-col bg-sidebar-bg text-white shadow-2xl transform transition-transform duration-200 ease-in-out md:static md:z-auto md:w-64 md:max-w-none md:translate-x-0 md:shadow-none ${
          isOpen ? 'translate-x-0' : '-translate-x-full'
        }`}
      >
        <div className="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-slate-700 px-4 md:px-6">
          <div className="flex min-w-0 items-center gap-2">
            {/* The dark-background version of the logo: its navy and black lettering is white here. */}
            <img src="/logo-dark.png" alt="Archon Nell Incorporated" className="h-14 w-auto shrink-0" />
          </div>
          <button
            type="button"
            onClick={onClose}
            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-300 hover:bg-sidebar-hover hover:text-white focus:outline-none focus:ring-2 focus:ring-blue-400 md:hidden"
            aria-label="Close navigation menu"
          >
            <i className="fa-solid fa-xmark text-lg" aria-hidden="true" />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto custom-scrollbar py-4 px-3">
          <ul className="space-y-1 text-sm font-medium">
            {navItems.map((item) => {
              const isActive =
                location.pathname === item.path ||
                (item.path === '/dashboard' &&
                  location.pathname === '/') ||
                (item.path !== '/dashboard' &&
                  location.pathname.startsWith(item.path))
              return (
                <li key={item.name}>
                  <Link
                    to={item.path}
                    onClick={onClose}
                    onMouseEnter={() => handleHover(item.path)}
                    onFocus={() => handleFocus(item.path)}
                    onTouchStart={() => handleHover(item.path)}
                    className={`flex items-center gap-3 px-3 py-2 rounded-lg transition-colors ${
                      isActive
                        ? 'bg-blue-900/50 text-blue-400'
                        : 'text-slate-300 hover:bg-sidebar-hover hover:text-white'
                    }`}
                  >
                    <i
                      className={`fa-solid ${item.icon} w-5 text-center`}
                    ></i>
                    {item.name}
                  </Link>
                </li>
              )
            })}
          </ul>
        </div>

        <div className="p-4 border-t border-slate-700" />
      </aside>

      {isOpen && (
        <button
          type="button"
          onClick={onClose}
          className="fixed inset-0 z-30 bg-slate-950/55 backdrop-blur-[1px] md:hidden"
          aria-label="Close navigation menu"
          tabIndex={-1}
        />
      )}
    </>
  )
}
