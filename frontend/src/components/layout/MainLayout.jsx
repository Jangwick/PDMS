import { useState } from 'react'
import Sidebar from './Sidebar'
import Topbar from './Topbar'

export default function MainLayout({ children }) {
  const [sidebarOpen, setSidebarOpen] = useState(false)

  return (
    <div className="flex h-screen overflow-hidden text-slate-800">
      <Sidebar isOpen={sidebarOpen} onClose={() => setSidebarOpen(false)} />

      <div className="flex min-w-0 flex-1 flex-col overflow-hidden bg-brand-gray">
        <Topbar sidebarOpen={sidebarOpen} onMenuClick={() => setSidebarOpen(true)} />

        <main className="custom-scrollbar flex-1 overflow-y-auto overflow-x-hidden p-4 sm:p-6">
          <div className="mx-auto w-full min-w-0 max-w-7xl">
            {children}

            <footer className="mt-8 flex justify-center border-t border-slate-200 pb-2 pt-4">
              <p className="text-center text-xs text-slate-500">
                &copy; {new Date().getFullYear()} Archon Nell. All rights reserved.
              </p>
            </footer>
          </div>
        </main>
      </div>
    </div>
  )
}
