import { create } from 'zustand'

const storedToken = localStorage.getItem('pdms_token')
const storedUser = localStorage.getItem('pdms_user')
const storedRoles = localStorage.getItem('pdms_roles')
const storedPermissions = localStorage.getItem('pdms_permissions')

export const useAuthStore = create((set) => ({
  user: storedUser ? JSON.parse(storedUser) : null,
  token: storedToken || null,
  roles: storedRoles ? JSON.parse(storedRoles) : [],
  permissions: storedPermissions ? JSON.parse(storedPermissions) : [],
  isAuthenticated: !!storedToken,

  login: (userData, token, roles = [], permissions = []) => {
    localStorage.setItem('pdms_token', token)
    localStorage.setItem('pdms_user', JSON.stringify(userData))
    localStorage.setItem('pdms_roles', JSON.stringify(roles))
    localStorage.setItem('pdms_permissions', JSON.stringify(permissions))
    set({
      user: userData,
      token,
      roles,
      permissions,
      isAuthenticated: true,
    })
  },

  logout: () => {
    localStorage.removeItem('pdms_token')
    localStorage.removeItem('pdms_user')
    localStorage.removeItem('pdms_roles')
    localStorage.removeItem('pdms_permissions')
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
