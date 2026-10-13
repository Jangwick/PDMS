import { useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import PasswordChecklist from '../components/ui/PasswordChecklist'
import IntegrationClients from '../components/users/IntegrationClients'
import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

const iconButtonClass = 'flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-300'

// There is no roles list endpoint; the backend seeds exactly these two.
const roleOptions = ['Admin', 'Employee']

const statusColors = {
  active: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
  locked: 'bg-amber-50 text-amber-700 ring-amber-600/20',
  deactivated: 'bg-slate-100 text-slate-700 ring-slate-500/20',
}

const initialForm = { name: '', email: '', roles: ['Employee'], password: '' }

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
}

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

function roleNamesOf(user) {
  return (Array.isArray(user?.roles) ? user.roles : []).map((role) => (typeof role === 'string' ? role : role?.name)).filter(Boolean)
}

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

function UserRow({ item, isSelf, onEdit, onResetPassword, onUnlock, onOtpEmail, onArchive, onRestore }) {
  const initials = (item.name || '?').split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase()
  const roleNames = roleNamesOf(item)
  const status = item.status || 'active'
  // Admins always need the sign-in code; others only when a verification email is bound.
  const twoStep = item.otp_bound || roleNames.includes('Admin')

  return (
    <tr className="transition-colors hover:bg-slate-50">
      <td className="py-3.5 pl-4 pr-4">
        <div className="flex items-center gap-3">
          <span className="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-lg bg-brand-dark text-xs font-bold text-white">{initials}</span>
          <span className="min-w-0">
            <span className="block truncate font-semibold text-slate-900">
              {item.name}
              {isSelf && <span className="ml-1.5 text-xs font-normal text-slate-400">(you)</span>}
            </span>
            <span className="block truncate text-xs text-slate-500">{item.email}</span>
          </span>
        </div>
      </td>
      <td className="py-3.5 pr-4">
        <div className="flex flex-wrap gap-1.5">
          {roleNames.length === 0 ? (
            <span className="text-slate-400">—</span>
          ) : (
            roleNames.map((role) => (
              <span key={role} className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ${role === 'Admin' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600'}`}>
                {role}
              </span>
            ))
          )}
        </div>
      </td>
      <td className="py-3.5 pr-4">
        <div className="flex flex-wrap items-center gap-1.5">
          <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold capitalize ring-1 ring-inset ${statusColors[status] || statusColors.deactivated}`}>
            {status === 'locked' && <i className="fa-solid fa-lock mr-1" aria-hidden="true" />}
            {status}
          </span>
          {item.must_change_password && (
            <span className="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20">
              <i className="fa-solid fa-key mr-1" aria-hidden="true" />
              must set password
            </span>
          )}
          {item.archived_at && (
            <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-500/20">
              <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />
              Archived
            </span>
          )}
        </div>
      </td>
      <td className="py-3.5 pr-4">
        {twoStep ? (
          <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-700" title={item.otp_bound ? 'Two-step sign-in is on' : 'Two-step sign-in is required for admins'}>
            <i className="fa-solid fa-shield-halved" aria-hidden="true" />
            {item.otp_bound ? 'On' : 'Required'}
          </span>
        ) : (
          <span className="text-slate-400">—</span>
        )}
      </td>
      <td className="py-3.5 pr-4">
        <div className="flex items-center justify-end gap-1">
          <button type="button" onClick={() => onEdit(item)} title="Edit user" aria-label={`Edit ${item.name}`} className={iconButtonClass}>
            <i className="fa-solid fa-pen" aria-hidden="true" />
          </button>
          <button type="button" onClick={() => onResetPassword(item)} title="Reset password" aria-label={`Reset password for ${item.name}`} className={iconButtonClass}>
            <i className="fa-solid fa-key" aria-hidden="true" />
          </button>
          {status === 'locked' && (
            <button type="button" onClick={() => onUnlock(item)} title="Unlock account" aria-label={`Unlock ${item.name}`} className={iconButtonClass}>
              <i className="fa-solid fa-unlock" aria-hidden="true" />
            </button>
          )}
          <button type="button" onClick={() => onOtpEmail(item)} title="Verification email" aria-label={`Verification email for ${item.name}`} className={iconButtonClass}>
            <i className="fa-solid fa-envelope" aria-hidden="true" />
          </button>
          {item.archived_at ? (
            <button type="button" onClick={() => onRestore(item)} title="Restore user" aria-label={`Restore ${item.name}`} className={iconButtonClass}>
              <i className="fa-solid fa-rotate-left" aria-hidden="true" />
            </button>
          ) : (
            !isSelf && (
              <button type="button" onClick={() => onArchive(item)} title="Archive user" aria-label={`Archive ${item.name}`} className={iconButtonClass}>
                <i className="fa-solid fa-box-archive" aria-hidden="true" />
              </button>
            )
          )}
        </div>
      </td>
    </tr>
  )
}

// Admin-only page: manages the user accounts people sign in with.
export default function Users() {
  const queryClient = useQueryClient()
  const { user: authUser } = useAuthStore()

  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [archived, setArchived] = useState('0')
  const [page, setPage] = useState(1)
  const [notice, setNotice] = useState(null)

  // `editing` is 'create' for the new-user form or the user object for edit.
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState(initialForm)
  const [formError, setFormError] = useState('')
  const [formFieldErrors, setFormFieldErrors] = useState({})

  const [resetTarget, setResetTarget] = useState(null)
  // A generated password is shown exactly once: { name, password }.
  const [tempResult, setTempResult] = useState(null)
  const [copied, setCopied] = useState(false)

  const [otpTarget, setOtpTarget] = useState(null)
  const [otpEmail, setOtpEmail] = useState('')
  const [otpError, setOtpError] = useState('')

  const [archiveTarget, setArchiveTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)

  useEffect(() => {
    const timeout = setTimeout(() => {
      setSearch(searchInput.trim())
      setPage(1)
    }, 350)
    return () => clearTimeout(timeout)
  }, [searchInput])

  const queryParams = useMemo(() => {
    const params = new URLSearchParams({ page: String(page), archived })
    if (search) params.set('search', search)
    return params.toString()
  }, [page, search, archived])

  const { data: usersPage, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['users', page, search, archived],
    queryFn: async () => (await api.get(`/users?${queryParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const usersList = asList(usersPage)

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refreshUsers = () => queryClient.invalidateQueries({ queryKey: ['users'] })

  const fieldErrors = (list) =>
    Array.isArray(list) ? list.map((message) => <p key={message} className="mt-1 text-xs text-red-600">{message}</p>) : null

  const saveUser = useMutation({
    mutationFn: ({ id, payload }) => (id ? api.put(`/users/${id}`, payload) : api.post('/users', payload)),
    onSuccess: (response, { id }) => {
      refreshUsers()
      const data = response?.data?.data || response?.data || {}
      const temporary = data.temporary_password || response?.data?.temporary_password
      setEditing(null)
      if (temporary) {
        setTempResult({ name: data.user?.name || data.name || form.name, password: temporary })
        setCopied(false)
      }
      showNotice(id ? 'User updated.' : 'User created.')
    },
    onError: (err) => {
      const fieldErrs = err?.response?.data?.errors
      if (fieldErrs) {
        setFormFieldErrors(fieldErrs)
        setFormError('')
      } else {
        setFormError(apiError(err, 'Could not save the user.'))
        setFormFieldErrors({})
      }
    },
  })

  const resetPassword = useMutation({
    mutationFn: (item) => api.post(`/users/${item.id}/reset-password`),
    // The dialog clears resetTarget before this runs — the name rides in variables.
    onSuccess: (response, item) => {
      const temporary = response?.data?.temporary_password || response?.data?.data?.temporary_password
      if (temporary) {
        setTempResult({ name: item.name, password: temporary })
        setCopied(false)
      }
      refreshUsers()
      showNotice(`Password reset for ${item.name || 'the user'}.`)
    },
    onError: (err) => showNotice(apiError(err, 'Could not reset the password.'), 'error'),
  })

  const unlockUser = useMutation({
    mutationFn: (id) => api.post(`/users/${id}/unlock`),
    onSuccess: () => {
      refreshUsers()
      showNotice('Account unlocked.')
    },
    onError: (err) => showNotice(apiError(err, 'Could not unlock the account.'), 'error'),
  })

  const saveOtpEmail = useMutation({
    mutationFn: ({ id, otp_email }) => api.put(`/users/${id}/otp-email`, { otp_email }),
    onSuccess: (_response, { otp_email }) => {
      refreshUsers()
      setOtpTarget(null)
      showNotice(otp_email ? 'Verification email attached.' : 'Verification email removed.')
    },
    onError: (err) => setOtpError(apiError(err, 'Could not update the verification email.')),
  })

  const archiveUser = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/users/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => {
      refreshUsers()
      showNotice('User archived. You can restore it from the Archived view.')
    },
    onError: (err) => showNotice(apiError(err, 'Could not archive the user.'), 'error'),
  })

  const restoreUser = useMutation({
    mutationFn: (id) => api.post(`/users/${id}/restore`),
    onSuccess: () => {
      refreshUsers()
      showNotice('User restored.')
    },
    onError: (err) => showNotice(apiError(err, 'Could not restore the user.'), 'error'),
  })

  const openCreate = () => {
    setForm(initialForm)
    setFormError('')
    setFormFieldErrors({})
    setEditing('create')
  }

  const openEdit = (item) => {
    const roleNames = roleNamesOf(item)
    setForm({ name: item.name || '', email: item.email || '', roles: roleNames.length ? roleNames : ['Employee'], password: '' })
    setFormError('')
    setFormFieldErrors({})
    setEditing(item)
  }

  const toggleRole = (role) => {
    setForm((current) => ({
      ...current,
      roles: current.roles.includes(role) ? current.roles.filter((name) => name !== role) : [...current.roles, role],
    }))
  }

  const handleFormSubmit = (event) => {
    event.preventDefault()
    setFormError('')
    setFormFieldErrors({})
    if (form.roles.length === 0) {
      setFormError('Pick at least one role.')
      return
    }
    if (editing === 'create') {
      const payload = { name: form.name.trim(), email: form.email.trim(), roles: form.roles }
      // Blank means the server generates a temporary password (shown once).
      if (form.password) payload.password = form.password
      saveUser.mutate({ id: null, payload })
    } else {
      saveUser.mutate({ id: editing.id, payload: { name: form.name.trim(), roles: form.roles } })
    }
  }

  const openOtpDialog = (item) => {
    setOtpEmail('')
    setOtpError('')
    setOtpTarget(item)
  }

  const copyTempPassword = async () => {
    try {
      await navigator.clipboard.writeText(tempResult?.password || '')
      setCopied(true)
      setTimeout(() => setCopied(false), 2000)
    } catch {
      // Clipboard unavailable (insecure context): the field is read-only and selectable.
    }
  }

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Administration</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Users</h1>
            <p className="mt-1 text-sm text-slate-500">Manage accounts, roles and access.</p>
          </div>
        </header>

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        <section className="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="users-heading">
          <div className="border-b border-slate-200 p-4 sm:p-5">
            <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
              <div>
                <h2 id="users-heading" className="text-base font-semibold text-slate-900">User accounts</h2>
                <p className="mt-0.5 text-xs text-slate-500">{usersPage?.total ?? 0} matching records</p>
              </div>
              <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                <label className="relative sm:w-72">
                  <span className="sr-only">Search users</span>
                  <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                  <input
                    type="search"
                    value={searchInput}
                    onChange={(event) => setSearchInput(event.target.value)}
                    placeholder="Search name or email"
                    className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                  />
                </label>
                <button
                  type="button"
                  onClick={openCreate}
                  className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-300"
                >
                  <i className="fa-solid fa-plus" aria-hidden="true" />
                  New user
                </button>
              </div>
            </div>
            <div className="mt-4 max-w-sm">
              <ArchiveTabs value={archived} onChange={(value) => { setArchived(value); setPage(1) }} label="User archive filter" />
            </div>
          </div>

          {isError ? (
            <div className="p-10 text-center" role="alert">
              <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
              <h3 className="mt-3 font-semibold text-slate-900">Could not load users</h3>
              <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
              <button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
            </div>
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full min-w-[860px] text-left text-sm">
                  <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                      <th className="py-3 pl-4 pr-4">User</th>
                      <th className="py-3 pr-4">Roles</th>
                      <th className="py-3 pr-4">Status</th>
                      <th className="py-3 pr-4">2-step</th>
                      <th className="py-3 pr-4 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {isLoading ? (
                      Array.from({ length: 6 }, (_, index) => (
                        <tr key={index}><td colSpan={5} className="px-4 py-3"><div className="h-10 animate-pulse rounded-lg bg-slate-100" /></td></tr>
                      ))
                    ) : usersList.length === 0 ? (
                      <tr>
                        <td colSpan={5} className="px-4 py-14 text-center">
                          <i className="fa-solid fa-users-slash text-2xl text-slate-300" aria-hidden="true" />
                          <h3 className="mt-3 font-semibold text-slate-700">No users found</h3>
                          <p className="mt-1 text-sm text-slate-500">Try adjusting or clearing the current filters.</p>
                        </td>
                      </tr>
                    ) : (
                      usersList.map((item) => (
                        <UserRow
                          key={item.id}
                          item={item}
                          isSelf={item.id === authUser?.id}
                          onEdit={openEdit}
                          onResetPassword={setResetTarget}
                          onUnlock={(target) => unlockUser.mutate(target.id)}
                          onOtpEmail={openOtpDialog}
                          onArchive={setArchiveTarget}
                          onRestore={setRestoreTarget}
                        />
                      ))
                    )}
                  </tbody>
                </table>
              </div>
              {isFetching && !isLoading && <div className="border-t border-slate-100 px-5 py-2 text-xs font-medium text-slate-400">Refreshing users...</div>}
              <div className="px-4 pb-4">
                <Pagination
                  currentPage={usersPage?.current_page || 1}
                  lastPage={usersPage?.last_page || 1}
                  total={usersPage?.total || 0}
                  from={usersPage?.from || 0}
                  to={usersPage?.to || 0}
                  onPageChange={setPage}
                />
              </div>
            </>
          )}
        </section>

        <IntegrationClients onNotice={showNotice} />
      </div>

      <Modal isOpen={editing !== null} onClose={() => setEditing(null)} title={editing === 'create' ? 'Create user' : 'Edit user'}>
        <form onSubmit={handleFormSubmit} className="space-y-5">
          {formError && (
            <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
              <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
              {formError}
            </div>
          )}

          <Field label="Name" htmlFor="user-name">
            <input
              id="user-name"
              required
              maxLength={255}
              value={form.name}
              onChange={(event) => setForm({ ...form, name: event.target.value })}
              className={fieldClass}
            />
            {fieldErrors(formFieldErrors.name)}
          </Field>

          {editing === 'create' && (
            <Field label="Email" htmlFor="user-email">
              <input
                id="user-email"
                type="email"
                required
                maxLength={255}
                value={form.email}
                onChange={(event) => setForm({ ...form, email: event.target.value })}
                placeholder="name@example.com"
                className={fieldClass}
              />
              {fieldErrors(formFieldErrors.email)}
            </Field>
          )}

          <fieldset className="rounded-lg border border-slate-200 p-4">
            <legend className="px-1 text-xs font-semibold text-slate-700">Roles</legend>
            <div className="space-y-2">
              {roleOptions.map((role) => (
                <label key={role} className="flex cursor-pointer items-center gap-3 text-sm font-semibold text-slate-700">
                  <input
                    type="checkbox"
                    checked={form.roles.includes(role)}
                    onChange={() => toggleRole(role)}
                    className="h-4 w-4 rounded border-slate-300 text-brand-blue focus:ring-2 focus:ring-brand-blue/20"
                  />
                  {role}
                  {role === 'Admin' && <span className="text-xs font-normal text-slate-500">Two-step sign-in is required</span>}
                </label>
              ))}
            </div>
            {fieldErrors(formFieldErrors.roles)}
          </fieldset>

          {editing === 'create' && (
            <Field label="Password" htmlFor="user-password" help="Leave blank to generate a temporary password, shown once after saving.">
              <input
                id="user-password"
                type="password"
                autoComplete="new-password"
                minLength={12}
                value={form.password}
                onChange={(event) => setForm({ ...form, password: event.target.value })}
                className={fieldClass}
              />
              {form.password && <PasswordChecklist password={form.password} userName={form.name} userEmail={form.email} />}
              {fieldErrors(formFieldErrors.password)}
            </Field>
          )}

          <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button
              type="button"
              onClick={() => setEditing(null)}
              className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={saveUser.isPending}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${saveUser.isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
              {saveUser.isPending ? 'Saving...' : editing === 'create' ? 'Create user' : 'Update user'}
            </button>
          </div>
        </form>
      </Modal>

      <Modal isOpen={tempResult !== null} onClose={() => setTempResult(null)} title="Temporary password">
        <div className="flex items-start gap-3">
          <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-amber-50">
            <i className="bi bi-exclamation-triangle-fill text-lg text-amber-500" />
          </div>
          <p className="pt-2 text-sm text-slate-600">
            Share this temporary password with <strong>{tempResult?.name}</strong>. It is shown once — copy it now. The user must set a new password at the next sign-in.
          </p>
        </div>
        <div className="mt-4 flex gap-2">
          <input
            readOnly
            value={tempResult?.password || ''}
            onFocus={(event) => event.target.select()}
            aria-label="Temporary password"
            className="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2.5 font-mono text-sm text-slate-900 outline-none"
          />
          <button
            type="button"
            onClick={copyTempPassword}
            className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
          >
            <i className={`fa-solid ${copied ? 'fa-check' : 'fa-copy'}`} aria-hidden="true" />
            {copied ? 'Copied' : 'Copy'}
          </button>
        </div>
        <div className="flex justify-end pt-4">
          <button
            type="button"
            onClick={() => setTempResult(null)}
            className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
          >
            Done
          </button>
        </div>
      </Modal>

      <Modal isOpen={otpTarget !== null} onClose={() => setOtpTarget(null)} title="Verification email">
        <form onSubmit={(event) => { event.preventDefault(); saveOtpEmail.mutate({ id: otpTarget.id, otp_email: otpEmail.trim() }) }} className="space-y-5">
          <p className="text-sm text-slate-600">
            Sign-in codes for <strong>{otpTarget?.name}</strong> go to this address instead of the account email.
            {otpTarget?.otp_bound && ' An address is already bound — saving replaces it.'}
          </p>

          {otpError && (
            <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
              <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
              {otpError}
            </div>
          )}

          <Field label="Verification email" htmlFor="otp-email">
            <input
              id="otp-email"
              type="email"
              required
              maxLength={255}
              value={otpEmail}
              onChange={(event) => setOtpEmail(event.target.value)}
              placeholder="name@example.com"
              className={fieldClass}
            />
          </Field>

          <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button
              type="button"
              onClick={() => setOtpTarget(null)}
              className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
              Cancel
            </button>
            {otpTarget?.otp_bound && (
              <button
                type="button"
                onClick={() => saveOtpEmail.mutate({ id: otpTarget.id, otp_email: null })}
                disabled={saveOtpEmail.isPending}
                className="rounded-lg border border-red-300 bg-white px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-60"
              >
                Remove
              </button>
            )}
            <button
              type="submit"
              disabled={saveOtpEmail.isPending}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
            >
              <i className={`fa-solid ${saveOtpEmail.isPending ? 'fa-circle-notch animate-spin' : 'fa-paperclip'}`} aria-hidden="true" />
              {saveOtpEmail.isPending ? 'Saving...' : otpTarget?.otp_bound ? 'Replace' : 'Attach'}
            </button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        isOpen={resetTarget !== null}
        onClose={() => setResetTarget(null)}
        onConfirm={() => resetPassword.mutate(resetTarget)}
        title="Reset password"
        message={`Reset the password for "${resetTarget?.name}"? Their sessions end and a temporary password is generated.`}
        confirmLabel="Reset password"
        cancelLabel="Cancel"
        variant="warning"
      />

      <ConfirmDialog
        isOpen={archiveTarget !== null}
        onClose={() => setArchiveTarget(null)}
        onConfirm={(reason) => archiveUser.mutate({ id: archiveTarget.id, reason })}
        title="Archive user"
        message={`Archive "${archiveTarget?.name}"? Their sign-in is deactivated.`}
        confirmLabel="Archive"
        cancelLabel="Cancel"
        variant="warning"
        showReason
      />

      <ConfirmDialog
        isOpen={restoreTarget !== null}
        onClose={() => setRestoreTarget(null)}
        onConfirm={() => restoreUser.mutate(restoreTarget.id)}
        title="Restore user"
        message={`Restore "${restoreTarget?.name}"? Their sign-in works again.`}
        confirmLabel="Restore"
        cancelLabel="Cancel"
        variant="primary"
      />
    </MainLayout>
  )
}
