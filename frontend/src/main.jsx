import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { MutationCache, QueryClient, QueryClientProvider, keepPreviousData } from '@tanstack/react-query'
import '@fortawesome/fontawesome-free/css/all.min.css'
import 'bootstrap-icons/font/bootstrap-icons.css'
import './index.css'
import App from './App.jsx'

const queryClient = new QueryClient({
  // A write on one page changes what other pages show (dashboard counts, employee
  // pickers), and those would otherwise stay "fresh" for 5 minutes. Mark everything
  // stale after any successful write so it reloads when next opened. No refetch here:
  // each page already refetches its own lists, and doing both doubles the requests.
  mutationCache: new MutationCache({ onSuccess: () => queryClient.invalidateQueries({ refetchType: 'none' }) }),
  defaultOptions: {
    queries: {
      // HR data rarely changes — keep fresh for 5 min to avoid refetch on navigation
      staleTime: 5 * 60 * 1000,
      // Keep cached data for 10 minutes before garbage collecting
      gcTime: 10 * 60 * 1000,
      // Show previous data while refetching instead of loading spinner
      placeholderData: keepPreviousData,
      // Don't refetch when switching browser tabs
      refetchOnWindowFocus: false,
      // Single retry to avoid compounding slow remote DB latency
      retry: 1,
    },
  },
})

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <App />
    </QueryClientProvider>
  </StrictMode>,
)
