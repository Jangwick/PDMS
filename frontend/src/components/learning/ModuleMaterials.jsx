import { useState } from 'react'
import { downloadMaterial, formatFileSize } from '../../lib/learning'
import VideoEmbed, { TakeExamLink } from './VideoEmbed'
import { youtubeId } from '../../lib/learning'

// The learning materials of one module: uploaded files to download and video links to open.
// With onRemove (an Admin editing the module) each one can be taken off.
// `courseId` unlocks the "Take the exam" button once a YouTube link has played out.
export default function ModuleMaterials({ materials, onRemove, removingId, onRestore, restoringId, courseId }) {
  const [busyId, setBusyId] = useState(null)
  const [error, setError] = useState('')
  // Material ids whose embedded video finished playing.
  const [watched, setWatched] = useState(new Set())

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
          const embeddable = isLink && youtubeId(material.url)

          return (
            <li key={material.id} className="px-3 py-2">
              <div className="flex items-center justify-between gap-3">
              <div className="flex min-w-0 items-center gap-3">
                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${isLink ? 'bg-red-50 text-red-600' : 'bg-blue-50 text-brand-blue'}`}>
                  <i className={`fa-solid ${isLink ? 'fa-circle-play' : 'fa-file-lines'}`} aria-hidden="true" />
                </span>
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium text-slate-900">
                    {material.title}
                    {material.archived_at && <span className="ml-2 inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
                  </p>
                  <p className="truncate text-xs text-slate-500">{isLink ? material.url : formatFileSize(material.size_bytes)}</p>
                </div>
              </div>
              <div className="flex shrink-0 items-center gap-1">
                {embeddable ? null : isLink ? (
                  <a href={material.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                    <i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" />Watch
                  </a>
                ) : (
                  <button type="button" onClick={() => download(material)} disabled={busyId !== null} className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-60">
                    <i className={`fa-solid ${busyId === material.id ? 'fa-circle-notch animate-spin' : 'fa-download'}`} aria-hidden="true" />Download
                  </button>
                )}
                {onRestore && material.archived_at ? (
                  <button type="button" onClick={() => onRestore(material)} disabled={restoringId != null} aria-label={`Restore ${material.title}`} title="Restore" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-60">
                    <i className={`fa-solid ${restoringId === material.id ? 'fa-circle-notch animate-spin' : 'fa-rotate-left'}`} aria-hidden="true" />
                  </button>
                ) : onRemove && (
                  <button type="button" onClick={() => onRemove(material)} disabled={removingId != null} aria-label={`Archive ${material.title}`} title="Archive" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-60">
                    <i className={`fa-solid ${removingId === material.id ? 'fa-circle-notch animate-spin' : 'fa-box-archive'}`} aria-hidden="true" />
                  </button>
                )}
              </div>
              </div>
              {embeddable && (
                <div className="mt-2">
                  <VideoEmbed url={material.url} onEnded={() => setWatched((set) => new Set(set).add(material.id))} />
                  {watched.has(material.id) && courseId && <TakeExamLink courseId={courseId} className="mt-2" />}
                </div>
              )}
            </li>
          )
        })}
      </ul>
      {error && <p role="alert" className="mt-2 text-xs font-medium text-red-600">{error}</p>}
    </div>
  )
}
