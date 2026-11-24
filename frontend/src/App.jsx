import { lazy, Suspense, useEffect } from 'react'
import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom'
import { useAuthStore } from './store/authStore'
import { api } from './lib/api'
import ProtectedRoute from './components/auth/ProtectedRoute'
import SessionTimeout from './components/auth/SessionTimeout'
import Login from './pages/Login'
import PageLoader from './components/ui/PageLoader'

// Lazy-load all authenticated pages so each route gets its own JS chunk.
// The sidebar hover-prefetch warms the React Query cache, and Vite
// loads the chunk in parallel — making navigation feel instant.
const Dashboard = lazy(() => import('./pages/Dashboard'))
const Employees = lazy(() => import('./pages/Employees'))
const Performance = lazy(() => import('./pages/Performance'))
const Goals = lazy(() => import('./pages/Goals'))
const Training = lazy(() => import('./pages/Training'))
const CompetencyManagement = lazy(() => import('./pages/CompetencyManagement'))
const LearningManagement = lazy(() => import('./pages/LearningManagement'))
const Certificate = lazy(() => import('./pages/Certificate'))
const SuccessionPlanning = lazy(() => import('./pages/SuccessionPlanning'))
const SocialRecognition = lazy(() => import('./pages/SocialRecognition'))
const Reports = lazy(() => import('./pages/Reports'))
const AiModels = lazy(() => import('./pages/AiModels'))
const Integrations = lazy(() => import('./pages/Integrations'))
const AuditLogs = lazy(() => import('./pages/AuditLogs'))
const Settings = lazy(() => import('./pages/Settings'))
const ExamTake = lazy(() => import('./pages/ExamTake'))
const ExamBuilder = lazy(() => import('./pages/ExamBuilder'))

function App() {
  const { token, isAuthenticated } = useAuthStore()

  useEffect(() => {
    if (!token || !isAuthenticated) return

    api
      .get('/user')
      .then((response) => {
        const user = response.data
        // Not if the session ended while this was on its way (it would sign back in).
        if (user && useAuthStore.getState().token === token) {
          useAuthStore.getState().login(
            user,
            token,
            user.roles || [],
            user.permissions || []
          )
        }
      })
      .catch(() => {
        // Token may be invalid; ignore here and let route guards handle it
      })
  }, [token, isAuthenticated])

  return (
    <BrowserRouter>
      {isAuthenticated && <SessionTimeout />}
      <Suspense fallback={<PageLoader />}>
        <Routes>
          <Route path="/login" element={<Login />} />

          <Route
            path="/"
            element={
              <ProtectedRoute>
                <Dashboard />
              </ProtectedRoute>
            }
          />

          <Route
            path="/dashboard"
            element={
              <ProtectedRoute>
                <Dashboard />
              </ProtectedRoute>
            }
          />

          <Route
            path="/employees"
            element={
              <ProtectedRoute>
                <Employees />
              </ProtectedRoute>
            }
          />

          <Route
            path="/performance"
            element={
              <ProtectedRoute>
                <Performance />
              </ProtectedRoute>
            }
          />

          <Route
            path="/goals"
            element={
              <ProtectedRoute>
                <Goals />
              </ProtectedRoute>
            }
          />

          <Route path="/kpi" element={<Navigate to="/performance" replace />} />

          <Route
            path="/training"
            element={
              <ProtectedRoute>
                <Training />
              </ProtectedRoute>
            }
          />

          <Route
            path="/competencies"
            element={
              <ProtectedRoute>
                <CompetencyManagement />
              </ProtectedRoute>
            }
          />

          <Route
            path="/learning"
            element={
              <ProtectedRoute>
                <LearningManagement />
              </ProtectedRoute>
            }
          />

          <Route
            path="/certificates/:id"
            element={
              <ProtectedRoute>
                <Certificate kind="course" />
              </ProtectedRoute>
            }
          />

          <Route
            path="/certificates/competency/:id"
            element={
              <ProtectedRoute>
                <Certificate kind="competency" />
              </ProtectedRoute>
            }
          />

          <Route
            path="/certificates/training/:id"
            element={
              <ProtectedRoute>
                <Certificate kind="training" />
              </ProtectedRoute>
            }
          />

          <Route
            path="/succession"
            element={
              <ProtectedRoute>
                <SuccessionPlanning />
              </ProtectedRoute>
            }
          />

          <Route
            path="/recognitions"
            element={
              <ProtectedRoute>
                <SocialRecognition />
              </ProtectedRoute>
            }
          />

          <Route
            path="/reports"
            element={
              <ProtectedRoute>
                <Reports />
              </ProtectedRoute>
            }
          />

          <Route
            path="/settings"
            element={
              <ProtectedRoute>
                <Settings />
              </ProtectedRoute>
            }
          />

          <Route
            path="/audit-logs"
            element={
              <ProtectedRoute allowedRoles={['Admin']}>
                <AuditLogs />
              </ProtectedRoute>
            }
          />

          <Route
            path="/ai-models"
            element={
              <ProtectedRoute allowedRoles={['Admin']}>
                <AiModels />
              </ProtectedRoute>
            }
          />

          <Route
            path="/integrations"
            element={
              <ProtectedRoute allowedRoles={['Admin']}>
                <Integrations />
              </ProtectedRoute>
            }
          />

          <Route
            path="/exams/:examId/take"
            element={
              <ProtectedRoute>
                <ExamTake />
              </ProtectedRoute>
            }
          />

          <Route
            path="/exams/:examId/builder"
            element={
              <ProtectedRoute allowedRoles={['Admin', 'Trainer']}>
                <ExamBuilder />
              </ProtectedRoute>
            }
          />

          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </Suspense>
    </BrowserRouter>
  )
}

export default App
