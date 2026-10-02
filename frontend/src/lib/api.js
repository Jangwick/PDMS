import axios from 'axios'
import { useAuthStore } from '../store/authStore'

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || (import.meta.env.PROD ? '/api' : 'http://127.0.0.1:8000/api'),
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
})

// Signs out here at once and deletes the token on the server, so it cannot be used again.
export function signOut() {
  const token = useAuthStore.getState().token
  useAuthStore.getState().logout()
  if (token) {
    api.post('/logout', null, { headers: { Authorization: `Bearer ${token}` } }).catch(() => {})
  }
}

api.interceptors.request.use(
  (config) => {
    const token = useAuthStore.getState().token
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  },
  (error) => Promise.reject(error),
)

api.interceptors.response.use(
  (response) => response,
  (error) => {
    // A 401 from /login means bad credentials, not an expired session —
    // let the login form show the error instead of hard-reloading.
    const isLoginCall = error.config?.url?.endsWith('/login')
    if (error.response?.status === 401 && !isLoginCall) {
      useAuthStore.getState().logout()
      if (window.location.pathname !== '/login') {
        window.location.href = '/login'
      }
    }
    return Promise.reject(error)
  },
)
