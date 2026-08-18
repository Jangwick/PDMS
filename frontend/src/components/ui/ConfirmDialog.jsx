import Modal from './Modal'

export default function ConfirmDialog({
  isOpen,
  onClose,
  onConfirm,
  title = 'Confirm Action',
  message,
  confirmLabel = 'Confirm',
  cancelLabel = 'Cancel',
  variant = 'danger',
}) {
  const confirmBtn = {
    danger: 'bg-red-600 hover:bg-red-700 text-white',
    primary: 'bg-brand-blue hover:bg-blue-700 text-white',
    warning: 'bg-amber-500 hover:bg-amber-600 text-white',
  }[variant] || 'bg-brand-blue hover:bg-blue-700 text-white'

  const icon = {
    danger: 'bi-exclamation-triangle-fill text-red-500',
    primary: 'bi-info-circle-fill text-brand-blue',
    warning: 'bi-exclamation-triangle-fill text-amber-500',
  }[variant] || 'bi-info-circle-fill text-brand-blue'

  return (
    <Modal isOpen={isOpen} onClose={onClose} title={title}>
      <div className="flex flex-col gap-4">
        <div className="flex items-start gap-3">
          <div className="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center flex-shrink-0">
            <i className={`bi ${icon} text-lg`}></i>
          </div>
          <p className="text-sm text-slate-600 pt-2">{message}</p>
        </div>
        <div className="flex justify-end gap-3 pt-2">
          <button
            onClick={onClose}
            className="px-4 py-2 rounded-lg text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors"
          >
            {cancelLabel}
          </button>
          <button
            onClick={() => {
              onConfirm()
              onClose()
            }}
            className={`px-4 py-2 rounded-lg text-sm font-medium transition-colors ${confirmBtn}`}
          >
            {confirmLabel}
          </button>
        </div>
      </div>
    </Modal>
  )
}
