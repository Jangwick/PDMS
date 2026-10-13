import { useEffect, useRef } from 'react'

export default function Modal({ isOpen, onClose, title, children, size }) {
  const closeRef = useRef(null)
  // Keep the latest onClose in a ref so the effect below only re-runs when
  // isOpen changes — parents pass inline arrows, and re-running the effect
  // on every render steals focus (closeRef.focus()) from whatever the user
  // is typing in.
  const onCloseRef = useRef(onClose)
  onCloseRef.current = onClose

  useEffect(() => {
    if (!isOpen) return

    const handleKey = (e) => {
      if (e.key === 'Escape') onCloseRef.current()
    }

    document.addEventListener('keydown', handleKey)
    closeRef.current?.focus()
    document.body.style.overflow = 'hidden'

    return () => {
      document.removeEventListener('keydown', handleKey)
      document.body.style.overflow = ''
    }
  }, [isOpen])

  if (!isOpen) return null

  return (
    <div
      className="fixed inset-0 z-50 flex items-start sm:items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm"
      onClick={onClose}
      role="dialog"
      aria-modal="true"
      aria-labelledby="modal-title"
    >
      <div
        className={`bg-white rounded-xl border border-slate-200 shadow-2xl w-full max-h-[90vh] overflow-y-auto ${size === 'xl' ? 'max-w-6xl' : 'max-w-2xl'}`}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between p-5 border-b border-slate-200">
          <h2 id="modal-title" className="text-lg font-semibold text-slate-800">
            {title}
          </h2>
          <button
            ref={closeRef}
            onClick={onClose}
            className="w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center text-slate-500 transition-colors"
            aria-label="Close modal"
          >
            <i className="fa-solid fa-xmark"></i>
          </button>
        </div>
        <div className="p-5">{children}</div>
      </div>
    </div>
  )
}
