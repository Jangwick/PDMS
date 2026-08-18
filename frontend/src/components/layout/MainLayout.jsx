import Sidebar from './Sidebar'
import Topbar from './Topbar'

export default function MainLayout({ children }) {
  return (
    <div className="flex h-screen overflow-hidden text-slate-800">
      <Sidebar />

      <div className="flex-1 flex flex-col h-full bg-brand-gray overflow-hidden md:ml-0 ml-0">
        <Topbar />

        <main className="flex-1 overflow-y-auto custom-scrollbar p-6">
          <div className="max-w-7xl mx-auto w-full">
            {children}

            <footer className="mt-8 pt-4 border-t border-slate-200 flex flex-col md:flex-row justify-between items-center gap-4 pb-2">
              <p className="text-xs text-slate-500">
                &copy; {new Date().getFullYear()} Performance &amp; Development. All rights reserved.
              </p>
              <div className="flex items-center gap-4 text-xs text-slate-500">
                <a className="hover:text-brand-blue" href="#">
                  Privacy Policy
                </a>
                <a className="hover:text-brand-blue" href="#">
                  Terms of Service
                </a>
                <a className="hover:text-brand-blue" href="#">
                  Help Center
                </a>
              </div>
            </footer>
          </div>
        </main>
      </div>
    </div>
  )
}
