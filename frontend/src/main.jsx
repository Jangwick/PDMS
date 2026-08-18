import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { QueryClient, QueryClientProvider, keepPreviousData } from '@tanstack/react-query'
import '@fortawesome/fontawesome-free/css/all.min.css'
import 'bootstrap-icons/font/bootstrap-icons.css'
import './index.css'
import App from './App.jsx'

const queryClient = new QueryClient({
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
