import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import { api } from '../lib/api'
import { useAuthStore } from '../store/authStore'

export default function Settings() {
  const navigate = useNavigate()
  const { user, roles, permissions, logout, setUser } = useAuthStore()

  // Profile edit state
  const [editingProfile, setEditingProfile] = useState(false)
  const [profileForm, setProfileForm] = useState({
    name: user?.name || '',
    email: user?.email || '',
  })
  const [profileError, setProfileError] = useState('')
  const [profileSuccess, setProfileSuccess] = useState('')

  // Password change state
  const [passwordForm, setPasswordForm] = useState({
    current_password: '',
    password: '',
    password_confirmation: '',
  })
  const [passwordError, setPasswordError] = useState('')
  const [passwordSuccess, setPasswordSuccess] = useState('')

  const updateProfile = useMutation({
    mutationFn: (payload) => api.put('/profile', payload),
    onSuccess: (response) => {
      const updatedUser = response.data.data || response.data
      setUser(updatedUser)
      setProfileSuccess('Profile updated successfully.')
      setProfileError('')
      setEditingProfile(false)
      setTimeout(() => setProfileSuccess(''), 3000)
    },
    onError: (err) => {
      setProfileError(err?.response?.data?.message || 'Failed to update profile.')
      setProfileSuccess('')
    },
  })

  const changePassword = useMutation({
    mutationFn: (payload) => api.post('/change-password', payload),
    onSuccess: () => {
      setPasswordSuccess('Password changed successfully.')
      setPasswordError('')
      setPasswordForm({
        current_password: '',
        password: '',
        password_confirmation: '',
      })
      setTimeout(() => setPasswordSuccess(''), 3000)
    },
    onError: (err) => {
      const msg = err?.response?.data?.message
      const errors = err?.response?.data?.errors
      if (errors && errors.current_password) {
        setPasswordError(errors.current_password[0])
      } else if (errors && errors.password) {
        setPasswordError(errors.password[0])
      } else {
        setPasswordError(msg || 'Failed to change password.')
      }
      setPasswordSuccess('')
    },
  })

  const handleProfileSubmit = (e) => {
    e.preventDefault()
    setProfileError('')
    setProfileSuccess('')
    updateProfile.mutate(profileForm)
  }

  const handlePasswordSubmit = (e) => {
    e.preventDefault()
    setPasswordError('')
    setPasswordSuccess('')
    changePassword.mutate(passwordForm)
  }

  const handleLogout = () => {
    logout()
    navigate('/login', { replace: true })
  }

  const startEdit = () => {
    setProfileForm({
      name: user?.name || '',
      email: user?.email || '',
    })
    setEditingProfile(true)
    setProfileError('')
    setProfileSuccess('')
  }

  return (
    <MainLayout>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-slate-800">Settings</h1>
        <p className="text-sm text-slate-500 mt-1">
          Manage your profile, security, and session.
        </p>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        {/* Profile Section */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-base font-semibold text-slate-800 flex items-center gap-2">
              <i className="bi bi-person-circle text-brand-blue"></i>
              Profile
            </h2>
            {!editingProfile && (
              <button
                onClick={startEdit}
                className="text-sm text-brand-blue hover:text-blue-800 font-medium flex items-center gap-1"
              >
                <i className="bi bi-pencil-square"></i>
                Edit
              </button>
            )}
          </div>

          {profileSuccess && (
            <div className="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-600 text-sm flex items-center gap-2">
              <i className="bi bi-check-circle-fill"></i>
              {profileSuccess}
            </div>
          )}

          {profileError && (
            <div className="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-600 text-sm flex items-center gap-2">
              <i className="bi bi-exclamation-circle-fill"></i>
              {profileError}
            </div>
          )}

          {editingProfile ? (
            <form onSubmit={handleProfileSubmit}>
              <div className="space-y-4">
                <div>
                  <label className="block text-xs font-medium text-slate-500 uppercase mb-1">Name</label>
                  <input
                    required
                    value={profileForm.name}
                    onChange={(e) => setProfileForm({ ...profileForm, name: e.target.value })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-slate-500 uppercase mb-1">Email</label>
                  <input
                    required
                    type="email"
                    value={profileForm.email}
                    onChange={(e) => setProfileForm({ ...profileForm, email: e.target.value })}
                    className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
                  />
                </div>
                <div className="flex items-center gap-3 pt-2">
                  <button
                    type="submit"
                    disabled={updateProfile.isPending}
                    className="bg-brand-blue hover:bg-blue-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70"
                  >
                    {updateProfile.isPending ? 'Saving...' : 'Save Changes'}
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setEditingProfile(false)
                      setProfileError('')
                    }}
                    className="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-2 rounded-lg text-sm font-medium transition-colors"
                  >
                    Cancel
                  </button>
                </div>
              </div>
            </form>
          ) : (
            <div className="space-y-4">
              <div className="flex items-center gap-4">
                <div className="w-16 h-16 rounded-full bg-brand-dark text-white flex items-center justify-center text-xl font-semibold flex-shrink-0">
                  {user?.name?.charAt(0) || '?'}
                </div>
                <div>
                  <p className="text-sm font-semibold text-slate-800">{user?.name || '—'}</p>
                  <p className="text-xs text-slate-500">{user?.email || '—'}</p>
                  <p className="text-xs text-slate-400 mt-1">User ID: {user?.id || '—'}</p>
                </div>
              </div>
              <div>
                <p className="text-xs font-medium text-slate-500 uppercase mb-1">Member Since</p>
                <p className="text-sm text-slate-700">
                  {user?.created_at ? new Date(user.created_at).toLocaleDateString(undefined, {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric',
                  }) : '—'}
                </p>
              </div>
            </div>
          )}
        </div>

        {/* Security / Password Section */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4 flex items-center gap-2">
            <i className="bi bi-shield-lock-fill text-brand-blue"></i>
            Security
          </h2>

          {passwordSuccess && (
            <div className="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-600 text-sm flex items-center gap-2">
              <i className="bi bi-check-circle-fill"></i>
              {passwordSuccess}
            </div>
          )}

          {passwordError && (
            <div className="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-600 text-sm flex items-center gap-2">
              <i className="bi bi-exclamation-circle-fill"></i>
              {passwordError}
            </div>
          )}

          <form onSubmit={handlePasswordSubmit}>
            <div className="space-y-4">
              <div>
                <label className="block text-xs font-medium text-slate-500 uppercase mb-1">Current Password</label>
                <input
                  required
                  type="password"
                  value={passwordForm.current_password}
                  onChange={(e) => setPasswordForm({ ...passwordForm, current_password: e.target.value })}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-slate-500 uppercase mb-1">New Password</label>
                <input
                  required
                  type="password"
                  minLength="8"
                  value={passwordForm.password}
                  onChange={(e) => setPasswordForm({ ...passwordForm, password: e.target.value })}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-slate-500 uppercase mb-1">Confirm New Password</label>
                <input
                  required
                  type="password"
                  minLength="8"
                  value={passwordForm.password_confirmation}
                  onChange={(e) => setPasswordForm({ ...passwordForm, password_confirmation: e.target.value })}
                  className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-brand-blue"
                />
              </div>
              <button
                type="submit"
                disabled={changePassword.isPending}
                className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-70 flex items-center gap-2"
              >
                <i className="bi bi-key-fill"></i>
                {changePassword.isPending ? 'Changing...' : 'Change Password'}
              </button>
            </div>
          </form>
        </div>
      </div>

      {/* Roles & Permissions */}
      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6">
        <h2 className="text-base font-semibold text-slate-800 mb-4 flex items-center gap-2">
          <i className="bi bi-shield-fill-check text-brand-blue"></i>
          Roles & Permissions
        </h2>
        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div>
            <p className="text-xs font-medium text-slate-500 uppercase mb-2">Roles</p>
            {(!roles || roles.length === 0) ? (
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
          <div className="md:col-span-2">
            <p className="text-xs font-medium text-slate-500 uppercase mb-2">
              Permissions ({permissions?.length || 0})
            </p>
            {(!permissions || permissions.length === 0) ? (
              <p className="text-sm text-slate-500">No permissions assigned.</p>
            ) : (
              <div className="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                {permissions.map((permission) => (
                  <span
                    key={permission}
                    className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-600"
                  >
                    {permission}
                  </span>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>

      {/* Session / Danger Zone */}
      <div className="bg-white rounded-xl border border-red-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-brand-red mb-2 flex items-center gap-2">
          <i className="bi bi-exclamation-triangle-fill"></i>
          Session
        </h2>
        <p className="text-sm text-slate-500 mb-4">
          Sign out of your account. You will need to sign in again to access the system.
        </p>
        <button
          onClick={handleLogout}
          className="bg-brand-red hover:bg-red-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="bi bi-box-arrow-right"></i>
          Logout
        </button>
      </div>
    </MainLayout>
  )
}
