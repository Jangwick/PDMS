import { create } from 'zustand'

export const useAuthStore = create((set) => ({
  user: null,
  token: localStorage.getItem('pdms_token') || null,
  roles: [],
  permissions: [],
  isAuthenticated: !!localStorage.getItem('pdms_token'),

  login: (userData, token, roles = [], permissions = []) => {
    localStorage.setItem('pdms_token', token)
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
    set({
      user: null,
      token: null,
      roles: [],
      permissions: [],
      isAuthenticated: false,
    })
  },

  setUser: (userData) => {
    set({ user: userData })
  },
}))
