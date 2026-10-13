import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Modal from '../components/ui/Modal'
import PasswordChecklist from '../components/ui/PasswordChecklist'
import ProfileCollection from '../components/profile/ProfileCollection'
import { api, signOut } from '../lib/api'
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

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

export default function Settings() {
  const navigate = useNavigate()
  const { user, roles, permissions, setUser } = useAuthStore()

  const [activeTab, setActiveTab] = useState('profile')

  const [profileForm, setProfileForm] = useState({ name: user?.name || '' })
  const [profileError, setProfileError] = useState('')
  const [profileSuccess, setProfileSuccess] = useState('')
  const [isEditingProfile, setIsEditingProfile] = useState(false)

  // Change-email dialog: 'request' asks for the new address and the current
  // password, 'confirm' takes the emailed code (the address only changes then).
  const [emailDialogOpen, setEmailDialogOpen] = useState(false)
  const [emailStep, setEmailStep] = useState('request')
  const [emailForm, setEmailForm] = useState({ email: '', current_password: '', code: '' })
  const [emailChallenge, setEmailChallenge] = useState(null)
  const [emailFormError, setEmailFormError] = useState('')
  const [emailFieldErrors, setEmailFieldErrors] = useState({})

  const [passwordForm, setPasswordForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [passwordError, setPasswordError] = useState('')
  const [passwordFieldErrors, setPasswordFieldErrors] = useState({})
  const [passwordSuccess, setPasswordSuccess] = useState('')
  const [securityNotice, setSecurityNotice] = useState(null)
  const [showLogoutConfirm, setShowLogoutConfirm] = useState(false)

  useEffect(() => {
    setProfileForm({ name: user?.name || '' })
  }, [user])

  const { data: security, isLoading: securityLoading, isError: securityIsError, error: securityError, refetch: refetchSecurity } = useQuery({
    queryKey: ['profile-security'],
    queryFn: async () => (await api.get('/profile/security')).data,
    // Only fetched while the Security tab is on screen.
    enabled: activeTab === 'security',
  })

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

  // Asking for an email change sends the new address with the current
  // password; the server mails a code to the new address instead of changing it.
  const requestEmailChange = useMutation({
    mutationFn: (payload) => api.put('/profile', payload),
    onSuccess: (response) => {
      const data = response.data || {}
      if (data.email_confirmation_required) {
        setEmailChallenge({ challenge: data.challenge, sentTo: data.sent_to, expiresIn: data.expires_in })
        setEmailStep('confirm')
        setEmailFieldErrors({})
        setEmailFormError('')
        setEmailForm((current) => ({ ...current, code: '' }))
      } else {
        // No confirmation needed (same address): the change went through directly.
        setUser(data.data || data)
        setEmailDialogOpen(false)
        setProfileSuccess('Profile updated successfully.')
        setTimeout(() => setProfileSuccess(''), 4000)
      }
    },
    onError: (err) => {
      const fieldErrors = err?.response?.data?.errors
      if (fieldErrors) {
        setEmailFieldErrors(fieldErrors)
        setEmailFormError('')
      } else {
        setEmailFormError(apiError(err, 'Could not start the email change.'))
        setEmailFieldErrors({})
      }
    },
  })

  const confirmEmailChange = useMutation({
    mutationFn: (payload) => api.post('/profile/email/confirm', payload),
    onSuccess: (response) => {
      setUser(response.data?.data || response.data)
      setEmailDialogOpen(false)
      setProfileSuccess('Email address updated.')
      setProfileError('')
      setTimeout(() => setProfileSuccess(''), 4000)
    },
    onError: (err) => {
      const fieldErrors = err?.response?.data?.errors
      if (err?.response?.status === 410) {
        // The code expired or ran out of tries: start over from the email form.
        setEmailStep('request')
        setEmailChallenge(null)
        setEmailFieldErrors({})
        setEmailFormError('That code expired. Send a new code to continue.')
      } else {
        // 422 answers land in `errors` (validation) or a plain `message`
        // (wrong code, "N tries left"). Either way the code is cleared for re-entry.
        setEmailFieldErrors(fieldErrors || {})
        setEmailFormError(fieldErrors ? '' : apiError(err, 'The code could not be checked. Please try again.'))
        setEmailForm((current) => ({ ...current, code: '' }))
      }
    },
  })

  const changePassword = useMutation({
    mutationFn: (payload) => api.post('/change-password', payload),
    onSuccess: (response) => {
      setPasswordSuccess(response.data?.message || 'Password changed successfully.')
      setPasswordError('')
      setPasswordFieldErrors({})
      setPasswordForm({ current_password: '', password: '', password_confirmation: '' })
      refetchSecurity()
      setTimeout(() => setPasswordSuccess(''), 4000)
    },
    onError: (err) => {
      const fieldErrors = err?.response?.data?.errors
      setPasswordFieldErrors(fieldErrors || {})
      setPasswordError(fieldErrors ? '' : apiError(err, 'Failed to change password.'))
      setPasswordSuccess('')
    },
  })

  const logoutOthers = useMutation({
    mutationFn: () => api.post('/logout-others'),
    onSuccess: () => {
      refetchSecurity()
      setSecurityNotice({ type: 'success', message: 'Other devices were signed out.' })
      setTimeout(() => setSecurityNotice(null), 4000)
    },
    onError: (err) => {
      setSecurityNotice({ type: 'error', message: apiError(err, 'Could not sign out other devices.') })
      setTimeout(() => setSecurityNotice(null), 4000)
    },
  })

  const handleProfileSubmit = (event) => {
    event.preventDefault()
    setProfileError('')
    setProfileSuccess('')
    updateProfile.mutate({ name: profileForm.name })
  }

  const openEmailDialog = () => {
    setEmailForm({ email: '', current_password: '', code: '' })
    setEmailChallenge(null)
    setEmailStep('request')
    setEmailFormError('')
    setEmailFieldErrors({})
    setEmailDialogOpen(true)
  }

  const handleEmailRequestSubmit = (event) => {
    event.preventDefault()
    setEmailFormError('')
    setEmailFieldErrors({})
    requestEmailChange.mutate({ email: emailForm.email.trim(), current_password: emailForm.current_password })
  }

  const handleEmailConfirmSubmit = (event) => {
    event.preventDefault()
    setEmailFormError('')
    setEmailFieldErrors({})
    confirmEmailChange.mutate({ challenge: emailChallenge?.challenge, code: emailForm.code })
  }

  const handlePasswordSubmit = (event) => {
    event.preventDefault()
    setPasswordError('')
    setPasswordFieldErrors({})
    setPasswordSuccess('')
    if (passwordForm.password !== passwordForm.password_confirmation) {
      setPasswordError('New password and confirmation do not match.')
      return
    }
    changePassword.mutate(passwordForm)
  }

  const handleLogout = () => {
    signOut()
    navigate('/login', { replace: true })
  }

  const passwordMatch = passwordForm.password && passwordForm.password === passwordForm.password_confirmation

  const twoStep = security?.otp_required
    ? (security.otp_destination ? { text: `On to ${security.otp_destination}`, tone: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' } : { text: 'Required for admins', tone: 'bg-blue-50 text-blue-700 ring-blue-600/20' })
    : { text: 'Off', tone: 'bg-slate-100 text-slate-700 ring-slate-500/20' }

  const fieldErrors = (list) =>
    Array.isArray(list) ? list.map((message) => <p key={message} className="mt-1 text-xs text-red-600">{message}</p>) : null

  const roleColors = {
    Employee: 'bg-blue-50 text-blue-700',
    Admin: 'bg-slate-800 text-white',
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
                <Field label="Email" htmlFor="profile-email" help="Changing the email asks for your password and emails a code to the new address.">
                  <div className="mt-1.5 flex items-center gap-2">
                    <input
                      id="profile-email"
                      type="email"
                      value={user?.email || ''}
                      readOnly
                      aria-readonly="true"
                      className="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2.5 text-sm text-slate-500 outline-none"
                    />
                    <button
                      type="button"
                      onClick={openEmailDialog}
                      className="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300"
                    >
                      Change email
                    </button>
                  </div>
                </Field>
                <div className="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                  <button
                    type="button"
                    onClick={() => { setIsEditingProfile(false); setProfileForm({ name: user?.name || '' }); setProfileError('') }}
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
                    <button
                      type="button"
                      onClick={openEmailDialog}
                      className="mt-1 inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:text-blue-700"
                    >
                      <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                      Change email
                    </button>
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

        {activeTab === 'profile' && <ProfileCollection />}

        {activeTab === 'security' && (
          <section className="space-y-6">
            <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
              <h2 className="text-base font-semibold text-slate-900">Security overview</h2>
              <p className="mt-0.5 text-xs text-slate-500">Sign-in protection and sessions for this account.</p>

              {security?.must_change_password && (
                <div role="alert" className="mt-4 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                  <i className="fa-solid fa-triangle-exclamation mt-0.5" aria-hidden="true" />
                  Your account requires a new password. Set one below to keep the account secure.
                </div>
              )}

              {securityNotice && (
                <div role="status" aria-live="polite" className={`mt-4 flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${securityNotice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
                  <i className={`fa-solid ${securityNotice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
                  {securityNotice.message}
                </div>
              )}

              {securityLoading ? (
                <div className="mt-4 space-y-3">
                  {Array.from({ length: 3 }, (_, index) => <div key={index} className="h-10 animate-pulse rounded-lg bg-slate-100" />)}
                </div>
              ) : securityIsError ? (
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">
                  <span className="flex items-center gap-2"><i className="fa-solid fa-circle-exclamation" aria-hidden="true" />{apiError(securityError, 'Could not load security details.')}</span>
                  <button type="button" onClick={() => refetchSecurity()} className="inline-flex items-center gap-1.5 rounded-lg border border-red-300 bg-white px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100">
                    <i className="fa-solid fa-rotate-right" aria-hidden="true" />Try again
                  </button>
                </div>
              ) : (
                <dl className="mt-2 divide-y divide-slate-100">
                  <div className="flex flex-wrap items-center justify-between gap-2 py-3">
                    <dt className="text-sm text-slate-600">Two-step sign-in</dt>
                    <dd><span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ${twoStep.tone}`}>{twoStep.text}</span></dd>
                  </div>
                  <div className="flex flex-wrap items-center justify-between gap-2 py-3">
                    <dt className="text-sm text-slate-600">Password last changed</dt>
                    <dd className="text-sm font-semibold text-slate-900">
                      {security?.password_changed_at ? new Date(security.password_changed_at).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }) : 'Not yet'}
                    </dd>
                  </div>
                  <div className="flex flex-wrap items-center justify-between gap-2 py-3">
                    <dt className="text-sm text-slate-600">Active sessions</dt>
                    <dd className="flex items-center gap-3">
                      <span className="text-sm font-semibold text-slate-900">{security?.sessions ?? 0}</span>
                      <button
                        type="button"
                        onClick={() => logoutOthers.mutate()}
                        disabled={logoutOthers.isPending}
                        className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 disabled:opacity-60"
                      >
                        <i className={`fa-solid ${logoutOthers.isPending ? 'fa-circle-notch animate-spin' : 'fa-arrow-right-from-bracket'}`} aria-hidden="true" />
                        {logoutOthers.isPending ? 'Signing out...' : 'Sign out other devices'}
                      </button>
                    </dd>
                  </div>
                </dl>
              )}
            </div>

            <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
              <h2 className="mb-4 text-base font-semibold text-slate-900">Change password</h2>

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
                    autoComplete="current-password"
                    value={passwordForm.current_password}
                    onChange={(event) => setPasswordForm({ ...passwordForm, current_password: event.target.value })}
                    className={fieldClass}
                  />
                  {fieldErrors(passwordFieldErrors.current_password)}
                </Field>

                <Field label="New password" htmlFor="new-password">
                  <input
                    id="new-password"
                    required
                    type="password"
                    minLength="12"
                    autoComplete="new-password"
                    value={passwordForm.password}
                    onChange={(event) => setPasswordForm({ ...passwordForm, password: event.target.value })}
                    className={fieldClass}
                  />
                  <PasswordChecklist password={passwordForm.password} userName={user?.name} userEmail={user?.email} />
                  {fieldErrors(passwordFieldErrors.password)}
                </Field>

                <Field label="Confirm new password" htmlFor="confirm-password">
                  <input
                    id="confirm-password"
                    required
                    type="password"
                    minLength="12"
                    autoComplete="new-password"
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
                  {fieldErrors(passwordFieldErrors.password_confirmation)}
                </Field>

                <div className="pt-2">
                  <button
                    type="submit"
                    disabled={changePassword.isPending || !passwordMatch}
                    className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                  >
                    <i className="fa-solid fa-key" aria-hidden="true" />
                    {changePassword.isPending ? 'Changing...' : 'Change password'}
                  </button>
                </div>
              </form>
            </div>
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

      <Modal isOpen={emailDialogOpen} onClose={() => setEmailDialogOpen(false)} title="Change email">
        {emailStep === 'request' ? (
          <form onSubmit={handleEmailRequestSubmit} className="space-y-5">
            <p className="text-sm text-slate-600">
              Enter the new email address and your current password. A sign-in code is sent to the new address — the email only changes after the code is entered.
            </p>

            {emailFormError && (
              <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
                {emailFormError}
              </div>
            )}

            <Field label="New email" htmlFor="change-email">
              <input
                id="change-email"
                type="email"
                required
                autoComplete="email"
                value={emailForm.email}
                onChange={(event) => setEmailForm({ ...emailForm, email: event.target.value })}
                placeholder="name@example.com"
                className={fieldClass}
              />
              {fieldErrors(emailFieldErrors.email)}
            </Field>

            <Field label="Current password" htmlFor="change-email-password">
              <input
                id="change-email-password"
                type="password"
                required
                autoComplete="current-password"
                value={emailForm.current_password}
                onChange={(event) => setEmailForm({ ...emailForm, current_password: event.target.value })}
                className={fieldClass}
              />
              {fieldErrors(emailFieldErrors.current_password)}
            </Field>

            <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
              <button
                type="button"
                onClick={() => setEmailDialogOpen(false)}
                className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={requestEmailChange.isPending}
                className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
              >
                <i className={`fa-solid ${requestEmailChange.isPending ? 'fa-circle-notch animate-spin' : 'fa-paper-plane'}`} aria-hidden="true" />
                {requestEmailChange.isPending ? 'Sending...' : 'Send code'}
              </button>
            </div>
          </form>
        ) : (
          <form onSubmit={handleEmailConfirmSubmit} className="space-y-5">
            <div className="rounded-lg border border-blue-100 bg-blue-50 p-3 text-sm text-slate-700">
              <p className="font-semibold text-slate-900">
                <i className="fa-solid fa-shield-halved mr-2 text-brand-blue" aria-hidden="true" />
                Check your email
              </p>
              <p className="mt-1">
                We sent a 6-digit code to <strong>{emailChallenge?.sentTo}</strong>. Enter it to finish changing your email
                {emailChallenge?.expiresIn ? ` — it expires in ${Math.max(1, Math.round(emailChallenge.expiresIn / 60))} minutes` : ''}.
              </p>
            </div>

            {emailFormError && (
              <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
                {emailFormError}
              </div>
            )}

            <Field label="Confirmation code" htmlFor="change-email-code">
              <div className="relative mt-1.5">
                <i className="fa-solid fa-key absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                <input
                  id="change-email-code"
                  type="text"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  autoFocus
                  maxLength={6}
                  value={emailForm.code}
                  onChange={(event) => setEmailForm({ ...emailForm, code: event.target.value.replace(/\D/g, '').slice(0, 6) })}
                  placeholder="000000"
                  className="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-center text-lg font-semibold tracking-[0.5em] text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                />
              </div>
              {fieldErrors(emailFieldErrors.code)}
            </Field>

            <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-between">
              <button
                type="button"
                onClick={() => { setEmailStep('request'); setEmailChallenge(null); setEmailFormError(''); setEmailFieldErrors({}) }}
                className="rounded-lg px-3 py-2.5 text-sm font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-arrow-left mr-1.5" aria-hidden="true" />
                Start over
              </button>
              <button
                type="submit"
                disabled={confirmEmailChange.isPending || emailForm.code.length !== 6}
                className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
              >
                <i className={`fa-solid ${confirmEmailChange.isPending ? 'fa-circle-notch animate-spin' : 'fa-check'}`} aria-hidden="true" />
                {confirmEmailChange.isPending ? 'Checking...' : 'Confirm email'}
              </button>
            </div>
          </form>
        )}
      </Modal>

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
