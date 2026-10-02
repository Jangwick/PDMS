import { create } from 'zustand'

const storedToken = localStorage.getItem('pdms_token')
const storedUser = localStorage.getItem('pdms_user')
const storedRoles = localStorage.getItem('pdms_roles')
const storedPermissions = localStorage.getItem('pdms_permissions')

const parsedUser = storedUser ? JSON.parse(storedUser) : null
const parsedRoles = storedRoles ? JSON.parse(storedRoles) : (parsedUser?.roles || [])
const parsedPermissions = storedPermissions ? JSON.parse(storedPermissions) : (parsedUser?.permissions || [])

export const useAuthStore = create((set) => ({
  user: parsedUser,
  token: storedToken || null,
  roles: parsedRoles,
  permissions: parsedPermissions,
  isAuthenticated: !!storedToken,

  login: (userData, token, roles = [], permissions = []) => {
    const effectiveRoles = roles.length ? roles : (userData?.roles || [])
    const effectivePermissions = permissions.length ? permissions : (userData?.permissions || [])

    localStorage.setItem('pdms_token', token)
    localStorage.setItem('pdms_user', JSON.stringify(userData))
    localStorage.setItem('pdms_roles', JSON.stringify(effectiveRoles))
    localStorage.setItem('pdms_permissions', JSON.stringify(effectivePermissions))
    set({
      user: userData,
      token,
      roles: effectiveRoles,
      permissions: effectivePermissions,
      isAuthenticated: true,
    })
  },

  logout: () => {
    localStorage.removeItem('pdms_token')
    localStorage.removeItem('pdms_user')
    localStorage.removeItem('pdms_roles')
    localStorage.removeItem('pdms_permissions')
    // The idle clock (SessionTimeout) starts over with the next sign-in.
    localStorage.removeItem('pdms_last_activity')
    set({
      user: null,
      token: null,
      roles: [],
      permissions: [],
      isAuthenticated: false,
    })
  },

  setUser: (userData) => {
    localStorage.setItem('pdms_user', JSON.stringify(userData))
    set({ user: userData })
  },
}))
