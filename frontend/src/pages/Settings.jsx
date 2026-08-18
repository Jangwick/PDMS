import { useNavigate } from 'react-router-dom'
import MainLayout from '../components/layout/MainLayout'
import { useAuthStore } from '../store/authStore'

export default function Settings() {
  const navigate = useNavigate()
  const { user, logout } = useAuthStore()

  const handleLogout = () => {
    logout()
    navigate('/login', { replace: true })
  }

  const roles = user?.roles || []
  const permissions = user?.permissions || []

  return (
    <MainLayout>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-slate-800">Settings</h1>
        <p className="text-sm text-slate-500 mt-1">
          View your profile and manage your session.
        </p>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4 flex items-center gap-2">
            <i className="fa-solid fa-user text-brand-blue"></i>
            Profile
          </h2>
          <div className="space-y-4">
            <div>
              <p className="text-xs font-medium text-slate-500 uppercase">Name</p>
              <p className="text-sm text-slate-800 font-medium">
                {user?.name || '—'}
              </p>
            </div>
            <div>
              <p className="text-xs font-medium text-slate-500 uppercase">Email</p>
              <p className="text-sm text-slate-800 font-medium">
                {user?.email || '—'}
              </p>
            </div>
            <div>
              <p className="text-xs font-medium text-slate-500 uppercase">User ID</p>
              <p className="text-sm text-slate-800 font-medium">
                {user?.id || '—'}
              </p>
            </div>
          </div>
        </div>

        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4 flex items-center gap-2">
            <i className="fa-solid fa-shield-halved text-brand-blue"></i>
            Roles & Permissions
          </h2>
          <div className="space-y-4">
            <div>
              <p className="text-xs font-medium text-slate-500 uppercase mb-1">
                Roles
              </p>
              {roles.length === 0 ? (
                <p className="text-sm text-slate-500">No roles assigned.</p>
              ) : (
                <div className="flex flex-wrap gap-2">
                  {roles.map((role) => (
                    <span
                      key={role}
                      className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-brand-blue text-white"
                    >
                      {role}
                    </span>
                  ))}
                </div>
              )}
            </div>
            <div>
              <p className="text-xs font-medium text-slate-500 uppercase mb-1">
                Permissions
              </p>
              {permissions.length === 0 ? (
                <p className="text-sm text-slate-500">No permissions assigned.</p>
              ) : (
                <ul className="list-disc list-inside text-sm text-slate-700 max-h-48 overflow-y-auto custom-scrollbar">
                  {permissions.map((permission) => (
                    <li key={permission} className="mb-1">
                      {permission}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </div>
      </div>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-slate-800 mb-4">
          Session
        </h2>
        <button
          onClick={handleLogout}
          className="bg-brand-red hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-arrow-right-from-bracket"></i>
          Logout
        </button>
      </div>
    </MainLayout>
  )
}
