import { useEffect, useRef, useState } from 'react'
import { useNotifications } from '../../hooks/useNotifications'

const typeIcons = {
  goal_assigned: 'fa-bullseye',
  performance_review_created: 'fa-clipboard-check',
  recognition_received: 'fa-award',
  course_enrolled: 'fa-graduation-cap',
  training_attendance_marked: 'fa-person-chalkboard',
  system: 'fa-gear',
}

const typeColors = {
  goal_assigned: 'text-blue-600 bg-blue-50',
  performance_review_created: 'text-purple-600 bg-purple-50',
  recognition_received: 'text-amber-600 bg-amber-50',
  course_enrolled: 'text-emerald-600 bg-emerald-50',
  training_attendance_marked: 'text-cyan-600 bg-cyan-50',
  system: 'text-slate-600 bg-slate-100',
}

function formatTimeAgo(dateString) {
  const date = new Date(dateString)
  const now = new Date()
  const seconds = Math.floor((now - date) / 1000)

  if (seconds < 60) return 'just now'
  const minutes = Math.floor(seconds / 60)
  if (minutes < 60) return `${minutes}m ago`
  const hours = Math.floor(minutes / 60)
  if (hours < 24) return `${hours}h ago`
  const days = Math.floor(hours / 24)
  if (days < 7) return `${days}d ago`
  return date.toLocaleDateString()
}

export default function NotificationBell() {
  const [open, setOpen] = useState(false)
  const dropdownRef = useRef(null)
  const {
    unreadCount,
    notifications,
    isListLoading,
    markAsRead,
    markAllAsRead,
    remove,
    refetch,
  } = useNotifications()

  useEffect(() => {
    if (!open) return
    refetch()
  }, [open, refetch])

  useEffect(() => {
    const handleClickOutside = (event) => {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
        setOpen(false)
      }
    }

    const handleEscape = (event) => {
      if (event.key === 'Escape') setOpen(false)
    }

    if (open) {
      document.addEventListener('mousedown', handleClickOutside)
      document.addEventListener('keydown', handleEscape)
    }

    return () => {
      document.removeEventListener('mousedown', handleClickOutside)
      document.removeEventListener('keydown', handleEscape)
    }
  }, [open])

  const handleToggle = () => setOpen((prev) => !prev)

  const handleMarkAsRead = (event, id) => {
    event.stopPropagation()
    markAsRead.mutate(id)
  }

  const handleMarkAllAsRead = () => {
    markAllAsRead.mutate()
  }

  const handleDelete = (event, id) => {
    event.stopPropagation()
    remove.mutate(id)
  }

  return (
    <div ref={dropdownRef} className="relative">
      <button
        type="button"
        onClick={handleToggle}
        className="relative text-slate-400 transition-colors hover:text-slate-600 focus:outline-none focus:ring-2 focus:ring-brand-blue/20 rounded-lg p-1"
        aria-label="Notifications"
        aria-haspopup="true"
        aria-expanded={open}
      >
        <i className="fa-regular fa-bell text-lg" aria-hidden="true" />
        {unreadCount > 0 && (
          <span className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full border-2 border-white bg-red-500 px-1 text-[10px] font-bold text-white">
            {unreadCount > 99 ? '99+' : unreadCount}
          </span>
        )}
      </button>

      {open && (
        <div className="absolute right-0 z-50 mt-2 w-80 sm:w-96 rounded-xl border border-slate-200 bg-white py-2 shadow-lg">
          <div className="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
            <h3 className="text-sm font-semibold text-slate-900">Notifications</h3>
            <div className="flex items-center gap-2">
              {unreadCount > 0 && (
                <button
                  type="button"
                  onClick={handleMarkAllAsRead}
                  disabled={markAllAsRead.isPending}
                  className="text-xs font-medium text-brand-blue hover:text-blue-900 disabled:opacity-50"
                >
                  Mark all as read
                </button>
              )}
              <button
                type="button"
                onClick={() => refetch()}
                className="text-slate-400 transition-colors hover:text-slate-600"
                aria-label="Refresh notifications"
                title="Refresh"
              >
                <i className={`fa-solid fa-rotate ${isListLoading ? 'animate-spin' : ''}`} aria-hidden="true" />
              </button>
            </div>
          </div>

          <div className="max-h-96 overflow-y-auto">
            {isListLoading ? (
              <p className="py-8 text-center text-sm text-slate-500">Loading notifications…</p>
            ) : notifications.length === 0 ? (
              <div className="flex flex-col items-center justify-center py-8 text-slate-500">
                <i className="fa-regular fa-bell-slash text-2xl text-slate-300" aria-hidden="true" />
                <p className="mt-2 text-sm">No notifications yet.</p>
              </div>
            ) : (
              <ul className="divide-y divide-slate-100" role="list">
                {notifications.map((notification) => {
                  const icon = typeIcons[notification.type] || 'fa-circle-info'
                  const colorClass = typeColors[notification.type] || 'text-slate-600 bg-slate-100'
                  const isUnread = !notification.is_read

                  return (
                    <li
                      key={notification.id}
                      className={`relative px-4 py-3 transition-colors ${isUnread ? 'bg-blue-50/40' : 'bg-white'} hover:bg-slate-50`}
                    >
                      <div className="flex items-start gap-3">
                        <div className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${colorClass}`}>
                          <i className={`fa-solid ${icon}`} aria-hidden="true" />
                        </div>
                        <div className="min-w-0 flex-1">
                          <p className={`text-sm font-medium ${isUnread ? 'text-slate-900' : 'text-slate-600'}`}>
                            {notification.title}
                          </p>
                          <p className="text-xs text-slate-500 line-clamp-2">{notification.message}</p>
                          <p className="mt-1 text-[10px] text-slate-400">{formatTimeAgo(notification.created_at)}</p>
                        </div>
                        <div className="flex shrink-0 flex-col items-end gap-1">
                          {isUnread && (
                            <button
                              type="button"
                              onClick={(e) => handleMarkAsRead(e, notification.id)}
                              disabled={markAsRead.isPending && markAsRead.variables === notification.id}
                              className="text-xs font-medium text-brand-blue hover:text-blue-900 disabled:opacity-50"
                              title="Mark as read"
                            >
                              Read
                            </button>
                          )}
                          <button
                            type="button"
                            onClick={(e) => handleDelete(e, notification.id)}
                            disabled={remove.isPending && remove.variables === notification.id}
                            className="text-xs text-slate-400 hover:text-red-600 disabled:opacity-50"
                            title="Delete"
                          >
                            <i className="fa-regular fa-trash-can" aria-hidden="true" />
                          </button>
                        </div>
                      </div>
                    </li>
                  )
                })}
              </ul>
            )}
          </div>
        </div>
      )}
    </div>
  )
}
