import { useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { useAuthStore } from '../../store/authStore'
import { prefetchRoute } from '../../lib/prefetch'

const baseNavItems = [
  { name: 'Dashboard', path: '/dashboard', icon: 'fa-border-all' },
  { name: 'Employees', path: '/employees', icon: 'fa-users' },
  { name: 'Goals', path: '/goals', icon: 'fa-bullseye' },
  { name: 'Performance Management', path: '/performance', icon: 'fa-chart-line' },
  { name: 'Competency Management', path: '/competencies', icon: 'fa-layer-group' },
  { name: 'Learning Management', path: '/learning', icon: 'fa-book-open' },
  { name: 'Training Management', path: '/training', icon: 'fa-chalkboard-user' },
  { name: 'Succession Planning', path: '/succession', icon: 'fa-sitemap' },
  { name: 'Social Recognition', path: '/recognitions', icon: 'fa-award' },
  { name: 'Reports', path: '/reports', icon: 'fa-chart-pie' },
]

export default function Sidebar() {
  const [isOpen, setIsOpen] = useState(false)
  const location = useLocation()
  const { user, roles } = useAuthStore()
  const queryClient = useQueryClient()

  const allRoles = Array.isArray(roles) ? [...roles] : []
  if (Array.isArray(user?.roles)) {
    user.roles.forEach((role) => {
      const roleName = typeof role === 'string' ? role : role?.name
      if (roleName && ! allRoles.includes(roleName)) allRoles.push(roleName)
    })
  }

  const navItems = allRoles.includes('System Admin')
    ? [...baseNavItems, { name: 'Audit Logs', path: '/audit-logs', icon: 'fa-shield-halved' }]
    : baseNavItems

  const handleHover = (path) => {
    // Prefetch data on hover so the page loads instantly on click
    prefetchRoute(queryClient, path)
  }

  return (
    <>
      <aside
        className={`fixed z-30 md:static inset-y-0 left-0 w-64 bg-sidebar-bg text-white flex flex-col h-full transform transition-transform duration-200 ease-in-out ${
          isOpen ? 'translate-x-0' : '-translate-x-full'
        } md:translate-x-0`}
      >
        <div className="h-16 flex items-center px-6 border-b border-slate-700">
          <div className="flex items-center gap-2">
            <i className="fa-solid fa-users-gear text-2xl text-blue-400"></i>
            <span className="text-sm font-bold tracking-tight leading-tight block">
              Performance &amp; Development
            </span>
          </div>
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
                    onClick={() => setIsOpen(false)}
                    onMouseEnter={() => handleHover(item.path)}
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
        <div
          onClick={() => setIsOpen(false)}
          className="fixed inset-0 bg-black/50 z-20 md:hidden"
        ></div>
      )}

      <button
        onClick={() => setIsOpen(!isOpen)}
        className="fixed top-4 left-4 z-40 md:hidden text-slate-400 hover:text-slate-600 bg-white p-2 rounded-lg shadow"
      >
        <i className="fa-solid fa-bars text-xl"></i>
      </button>
    </>
  )
}
