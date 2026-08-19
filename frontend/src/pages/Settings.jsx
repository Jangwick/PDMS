import { useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import { api } from '../lib/api'
import { useAuthStore } from '../store/authStore'

const fieldClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, children, help }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {help && <p className="mt-1 text-xs text-slate-500">{help}</p>}
    </div>
  )
}

function passwordStrength(password) {
  if (!password) return { score: 0, label: 'Empty', color: 'bg-slate-200' }
  let score = 0
  if (password.length >= 8) score += 1
  if (/[A-Z]/.test(password)) score += 1
  if (/[0-9]/.test(password)) score += 1
  if (/[^A-Za-z0-9]/.test(password)) score += 1

  const levels = [
    { label: 'Weak', color: 'bg-red-500' },
    { label: 'Fair', color: 'bg-amber-500' },
    { label: 'Good', color: 'bg-blue-500' },
    { label: 'Strong', color: 'bg-emerald-500' },
    { label: 'Very strong', color: 'bg-emerald-600' },
  ]
  return { ...levels[score], score }
}

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

export default function Settings() {
  const navigate = useNavigate()
  const { user, roles, permissions, logout, setUser } = useAuthStore()

  const [activeTab, setActiveTab] = useState('profile')

  const [profileForm, setProfileForm] = useState({ name: user?.name || '', email: user?.email || '' })
  const [profileError, setProfileError] = useState('')
  const [profileSuccess, setProfileSuccess] = useState('')
  const [isEditingProfile, setIsEditingProfile] = useState(false)

  const [passwordForm, setPasswordForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [passwordError, setPasswordError] = useState('')
  const [passwordSuccess, setPasswordSuccess] = useState('')
  const [showLogoutConfirm, setShowLogoutConfirm] = useState(false)

  useEffect(() => {
    setProfileForm({ name: user?.name || '', email: user?.email || '' })
  }, [user])

  const updateProfile = useMutation({
    mutationFn: (payload) => api.put('/profile', payload),
    onSuccess: (response) => {
      const updatedUser = response.data.data || response.data
      setUser(updatedUser)
      setProfileSuccess('Profile updated successfully.')
      setProfileError('')
      setIsEditingProfile(false)
      setTimeout(() => setProfileSuccess(''), 4000)
    },
    onError: (err) => {
      setProfileError(apiError(err, 'Failed to update profile.'))
      setProfileSuccess('')
    },
  })

  const changePassword = useMutation({
    mutationFn: (payload) => api.post('/change-password', payload),
    onSuccess: () => {
      setPasswordSuccess('Password changed successfully.')
      setPasswordError('')
      setPasswordForm({ current_password: '', password: '', password_confirmation: '' })
      setTimeout(() => setPasswordSuccess(''), 4000)
    },
    onError: (err) => {
      setPasswordError(apiError(err, 'Failed to change password.'))
      setPasswordSuccess('')
    },
  })

  const handleProfileSubmit = (event) => {
    event.preventDefault()
    setProfileError('')
    setProfileSuccess('')
    updateProfile.mutate(profileForm)
  }

  const handlePasswordSubmit = (event) => {
    event.preventDefault()
    setPasswordError('')
    setPasswordSuccess('')
    if (passwordForm.password !== passwordForm.password_confirmation) {
      setPasswordError('New password and confirmation do not match.')
      return
    }
    changePassword.mutate(passwordForm)
  }

  const handleLogout = () => {
    logout()
    navigate('/login', { replace: true })
  }

  const strength = useMemo(() => passwordStrength(passwordForm.password), [passwordForm.password])
  const passwordMatch = passwordForm.password && passwordForm.password === passwordForm.password_confirmation

  const roleColors = {
    Employee: 'bg-blue-50 text-blue-700',
    Manager: 'bg-purple-50 text-purple-700',
    'HR Admin': 'bg-emerald-50 text-emerald-700',
    'System Admin': 'bg-slate-800 text-white',
  }

  const tabs = [
    { key: 'profile', label: 'Profile', icon: 'fa-user' },
    { key: 'security', label: 'Security', icon: 'fa-shield-halved' },
    { key: 'account', label: 'Account', icon: 'fa-id-card' },
  ]

  return (
    <MainLayout>
      <div className="mx-auto max-w-4xl space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Preferences</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Settings</h1>
            <p className="mt-1 text-sm text-slate-500">Manage your profile, security, and session.</p>
          </div>
        </header>

        <div className="flex items-center gap-4 border-b border-slate-200">
          {tabs.map((tab) => (
            <button
              key={tab.key}
              onClick={() => setActiveTab(tab.key)}
              className={`flex items-center gap-2 border-b-2 pb-2 text-sm font-semibold transition-colors ${
                activeTab === tab.key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-700'
              }`}
            >
              <i className={`fa-solid ${tab.icon}`} aria-hidden="true" />
              {tab.label}
            </button>
          ))}
        </div>

        {activeTab === 'profile' && (
          <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-base font-semibold text-slate-900">Profile</h2>
              {!isEditingProfile && (
                <button
                  type="button"
                  onClick={() => { setIsEditingProfile(true); setProfileError(''); setProfileSuccess('') }}
                  className="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-sm font-semibold text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                  Edit
                </button>
              )}
            </div>

            {profileSuccess && (
              <div role="status" className="mb-4 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-700">
                <i className="fa-solid fa-circle-check" aria-hidden="true" />
                {profileSuccess}
              </div>
            )}

            {profileError && (
              <div role="alert" className="mb-4 flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm font-medium text-red-700">
                <i className="fa-solid fa-circle-exclamation" aria-hidden="true" />
                {profileError}
              </div>
            )}

            {isEditingProfile ? (
              <form onSubmit={handleProfileSubmit} className="space-y-4">
                <Field label="Name" htmlFor="profile-name">
                  <input
                    id="profile-name"
                    required
                    value={profileForm.name}
                    onChange={(event) => setProfileForm({ ...profileForm, name: event.target.value })}
                    className={fieldClass}
                  />
                </Field>
                <Field label="Email" htmlFor="profile-email">
                  <input
                    id="profile-email"
                    required
                    type="email"
                    value={profileForm.email}
                    onChange={(event) => setProfileForm({ ...profileForm, email: event.target.value })}
                    className={fieldClass}
                  />
                </Field>
                <div className="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                  <button
                    type="button"
                    onClick={() => { setIsEditingProfile(false); setProfileForm({ name: user?.name || '', email: user?.email || '' }); setProfileError('') }}
                    className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    disabled={updateProfile.isPending}
                    className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
                  >
                    <i className={`fa-solid ${updateProfile.isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
                    {updateProfile.isPending ? 'Saving...' : 'Save changes'}
                  </button>
                </div>
              </form>
            ) : (
              <div className="space-y-4">
                <div className="flex items-center gap-4">
                  <div className="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-full bg-brand-dark text-2xl font-semibold text-white">
                    {user?.name?.charAt(0) || '?'}
                  </div>
                  <div>
                    <p className="text-lg font-semibold text-slate-900">{user?.name || '—'}</p>
                    <p className="text-sm text-slate-500">{user?.email || '—'}</p>
                    <p className="text-xs text-slate-400">User ID: {user?.id || '—'}</p>
                  </div>
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Member since</p>
                    <p className="text-sm text-slate-700">
                      {user?.created_at ? new Date(user.created_at).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }) : '—'}
                    </p>
                  </div>
                  <div>
                    <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Last updated</p>
                    <p className="text-sm text-slate-700">
                      {user?.updated_at ? new Date(user.updated_at).toLocaleString() : '—'}
                    </p>
                  </div>
                </div>
              </div>
            )}
          </section>
        )}

        {activeTab === 'security' && (
          <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="mb-4 text-base font-semibold text-slate-900">Security</h2>

            {passwordSuccess && (
              <div role="status" className="mb-4 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-700">
                <i className="fa-solid fa-circle-check" aria-hidden="true" />
                {passwordSuccess}
              </div>
            )}

            {passwordError && (
              <div role="alert" className="mb-4 flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm font-medium text-red-700">
                <i className="fa-solid fa-circle-exclamation" aria-hidden="true" />
                {passwordError}
              </div>
            )}

            <form onSubmit={handlePasswordSubmit} className="space-y-4">
              <Field label="Current password" htmlFor="current-password">
                <input
                  id="current-password"
                  required
                    type="password"
                    value={passwordForm.current_password}
                    onChange={(event) => setPasswordForm({ ...passwordForm, current_password: event.target.value })}
                    className={fieldClass}
                />
              </Field>

              <Field label="New password" htmlFor="new-password" help="Minimum 8 characters, include uppercase, number, and symbol for stronger security.">
                <input
                  id="new-password"
                  required
                  type="password"
                  minLength="8"
                  value={passwordForm.password}
                  onChange={(event) => setPasswordForm({ ...passwordForm, password: event.target.value })}
                  className={fieldClass}
                />
                {passwordForm.password && (
                  <div className="mt-2">
                    <div className="flex items-center justify-between text-xs">
                      <span className="text-slate-600">{strength.label}</span>
                      <span className="text-slate-400">{strength.score + 1}/5</span>
                    </div>
                    <div className="mt-1 h-1.5 w-full rounded-full bg-slate-100">
                      <div className={`h-1.5 rounded-full transition-all ${strength.color}`} style={{ width: `${(strength.score + 1) * 20}%` }} />
                    </div>
                  </div>
                )}
              </Field>

              <Field label="Confirm new password" htmlFor="confirm-password">
                <input
                  id="confirm-password"
                  required
                  type="password"
                  minLength="8"
                  value={passwordForm.password_confirmation}
                  onChange={(event) => setPasswordForm({ ...passwordForm, password_confirmation: event.target.value })}
                  className={fieldClass}
                />
                {passwordForm.password_confirmation && !passwordMatch && (
                  <p className="mt-1 text-xs text-red-600">Passwords do not match.</p>
                )}
                {passwordForm.password_confirmation && passwordMatch && (
                  <p className="mt-1 text-xs text-emerald-600">Passwords match.</p>
                )}
              </Field>

              <div className="pt-2">
                <button
                  type="submit"
                  disabled={changePassword.isPending || !passwordMatch || strength.score < 1}
                  className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                >
                  <i className="fa-solid fa-key" aria-hidden="true" />
                  {changePassword.isPending ? 'Changing...' : 'Change password'}
                </button>
              </div>
            </form>
          </section>
        )}

        {activeTab === 'account' && (
          <section className="space-y-6">
            <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
              <h2 className="mb-4 text-base font-semibold text-slate-900">Roles & Permissions</h2>
              <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
                <div className="md:col-span-1">
                  <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Roles</p>
                  {(!roles || roles.length === 0) ? (
                    <p className="mt-1 text-sm text-slate-500">No roles assigned.</p>
                  ) : (
                    <div className="mt-2 flex flex-wrap gap-2">
                      {roles.map((role) => (
                        <span key={typeof role === 'string' ? role : role?.name} className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${roleColors[typeof role === 'string' ? role : role?.name] || 'bg-slate-100 text-slate-700'}`}>
                          {typeof role === 'string' ? role : role?.name}
                        </span>
                      ))}
                    </div>
                  )}
                </div>
                <div className="md:col-span-2">
                  <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Permissions ({permissions?.length || 0})</p>
                  {(!permissions || permissions.length === 0) ? (
                    <p className="mt-1 text-sm text-slate-500">No permissions assigned.</p>
                  ) : (
                    <div className="mt-2 flex flex-wrap gap-1.5">
                      {permissions.map((permission) => (
                        <span key={typeof permission === 'string' ? permission : permission?.name} className="inline-flex items-center rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">
                          {typeof permission === 'string' ? permission : permission?.name}
                        </span>
                      ))}
                    </div>
                  )}
                </div>
              </div>
            </div>

            <div className="rounded-xl border border-red-200 bg-white p-5 shadow-sm">
              <h2 className="mb-2 text-base font-semibold text-red-700 flex items-center gap-2">
                <i className="fa-solid fa-triangle-exclamation" aria-hidden="true" />
                Session
              </h2>
              <p className="text-sm text-slate-500">Sign out of your account. You will need to sign in again to access the system.</p>
              <button
                type="button"
                onClick={() => setShowLogoutConfirm(true)}
                className="mt-4 inline-flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700"
              >
                <i className="fa-solid fa-arrow-right-from-bracket" aria-hidden="true" />
                Logout
              </button>
            </div>
          </section>
        )}
      </div>

      <ConfirmDialog
        isOpen={showLogoutConfirm}
        onClose={() => setShowLogoutConfirm(false)}
        onConfirm={handleLogout}
        title="Logout"
        message="Are you sure you want to sign out?"
        confirmLabel="Logout"
        cancelLabel="Cancel"
        variant="danger"
      />
    </MainLayout>
  )
}
