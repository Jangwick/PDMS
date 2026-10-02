import { useState } from 'react'
import { downloadMaterial, formatFileSize } from '../../lib/learning'

// The learning materials of one module: uploaded files to download and video links to open.
// With onRemove (an Admin editing the module) each one can be taken off.
export default function ModuleMaterials({ materials, onRemove, removingId }) {
  const [busyId, setBusyId] = useState(null)
  const [error, setError] = useState('')

  if (!materials?.length) return null

  const download = async (material) => {
    setBusyId(material.id)
    setError('')
    try {
      await downloadMaterial(material)
    } catch {
      setError(`“${material.title}” could not be downloaded. Please try again.`)
    } finally {
      setBusyId(null)
    }
  }

  return (
    <div>
      <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
        {materials.map((material) => {
          const isLink = material.type === 'link'

          return (
            <li key={material.id} className="flex items-center justify-between gap-3 px-3 py-2">
              <div className="flex min-w-0 items-center gap-3">
                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${isLink ? 'bg-red-50 text-red-600' : 'bg-blue-50 text-brand-blue'}`}>
                  <i className={`fa-solid ${isLink ? 'fa-circle-play' : 'fa-file-lines'}`} aria-hidden="true" />
                </span>
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium text-slate-900">{material.title}</p>
                  <p className="truncate text-xs text-slate-500">{isLink ? material.url : formatFileSize(material.size_bytes)}</p>
                </div>
              </div>
              <div className="flex shrink-0 items-center gap-1">
                {isLink ? (
                  <a href={material.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                    <i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" />Watch
                  </a>
                ) : (
                  <button type="button" onClick={() => download(material)} disabled={busyId !== null} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60">
                    <i className={`fa-solid ${busyId === material.id ? 'fa-circle-notch animate-spin' : 'fa-download'}`} aria-hidden="true" />Download
                  </button>
                )}
                {onRemove && (
                  <button type="button" onClick={() => onRemove(material)} disabled={removingId != null} aria-label={`Remove ${material.title}`} title="Remove" className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50 disabled:opacity-60">
                    <i className={`fa-solid ${removingId === material.id ? 'fa-circle-notch animate-spin' : 'fa-xmark'}`} aria-hidden="true" />
                  </button>
                )}
              </div>
            </li>
          )
        })}
      </ul>
      {error && <p role="alert" className="mt-2 text-xs font-medium text-red-600">{error}</p>}
    </div>
  )
}
