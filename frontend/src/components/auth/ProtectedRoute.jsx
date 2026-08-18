import { Navigate, useLocation } from 'react-router-dom'
import { useAuthStore } from '../../store/authStore'

export default function ProtectedRoute({
  children,
  allowedRoles = [],
}) {
  const { isAuthenticated, roles } = useAuthStore()
  const location = useLocation()

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />
  }

  if (
    allowedRoles.length > 0 &&
    !allowedRoles.some((role) => roles.includes(role))
  ) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-brand-gray p-6">
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-8 max-w-md w-full text-center">
          <div className="w-16 h-16 rounded-full bg-red-100 text-brand-red flex items-center justify-center mx-auto mb-4">
            <i className="fa-solid fa-lock text-2xl"></i>
          </div>
          <h2 className="text-xl font-bold text-slate-800 mb-2">
            Access Denied
          </h2>
          <p className="text-sm text-slate-500 mb-6">
            You do not have permission to view this page. Please contact your
            administrator if you think this is a mistake.
          </p>
          <a
            href="/dashboard"
            className="inline-flex items-center gap-2 bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors"
          >
            <i className="fa-solid fa-arrow-left"></i>
            Back to Dashboard
          </a>
        </div>
      </div>
    )
  }

  return children
}
