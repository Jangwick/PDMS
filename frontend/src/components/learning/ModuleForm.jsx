import { useState } from 'react'
import ModuleMaterials from './ModuleMaterials'
import { formatFileSize, materialFileTypes, maxMaterialBytes } from '../../lib/learning'

const fieldClass = 'mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-blue focus:ring-2 focus:ring-blue-100'

function Field({ label, htmlFor, hint, children }) {
  return (
    <div>
      <label htmlFor={htmlFor} className="text-xs font-semibold text-slate-700">
        {label}
      </label>
      {children}
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

// A module is its title plus its learning materials: files dropped in, and links to videos.
// form.files and form.links are what is still to be saved; materials are the ones already saved.
export default function ModuleForm({ form, setForm, formError, editingId, isPending, onSubmit, onCancel, materials = [], onRemoveMaterial, removingMaterialId, onRestoreMaterial, restoringMaterialId }) {
  const [dragging, setDragging] = useState(false)
  const [link, setLink] = useState('')
  const [problem, setProblem] = useState('')

  const addFiles = (fileList) => {
    const accepted = []
    const refused = []
    for (const file of fileList) {
      const extension = file.name.split('.').pop().toLowerCase()
      if (!materialFileTypes.includes(extension)) refused.push(`${file.name}: this kind of file is not accepted`)
      else if (file.size > maxMaterialBytes) refused.push(`${file.name}: larger than ${formatFileSize(maxMaterialBytes)}`)
      else if (!form.files.some((existing) => existing.name === file.name && existing.size === file.size)) accepted.push(file)
    }
    setProblem(refused.join('. '))
    if (accepted.length) setForm({ ...form, files: [...form.files, ...accepted] })
  }

  const addLink = () => {
    const value = link.trim()
    if (!value) return
    let valid = false
    try { valid = ['http:', 'https:'].includes(new URL(value).protocol) } catch { valid = false }
    if (!valid) { setProblem('Paste a full web address that starts with http:// or https://'); return }
    setProblem('')
    if (!form.links.includes(value)) setForm({ ...form, links: [...form.links, value] })
    setLink('')
  }

  return (
    <form onSubmit={onSubmit} className="space-y-5">
      {formError && (
        <div role="alert" className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
          {formError}
        </div>
      )}

      <Field label="Module title" htmlFor="module-title">
        <input
          id="module-title"
          required
          value={form.title}
          onChange={(event) => setForm({ ...form, title: event.target.value })}
          placeholder="e.g. Getting Started"
          className={fieldClass}
        />
      </Field>

      <div>
        <p className="text-xs font-semibold text-slate-700">Learning materials</p>
        {/* A label, so a click anywhere on it opens the file picker and the keyboard reaches the input inside. */}
        <label
          htmlFor="module-files"
          onDragOver={(event) => { event.preventDefault(); setDragging(true) }}
          onDragLeave={() => setDragging(false)}
          onDrop={(event) => { event.preventDefault(); setDragging(false); addFiles(event.dataTransfer.files) }}
          className={`mt-1.5 flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed px-4 py-6 text-center transition focus-within:border-brand-blue focus-within:ring-2 focus-within:ring-blue-100 ${dragging ? 'border-brand-blue bg-blue-50' : 'border-slate-300 bg-slate-50 hover:border-slate-400'}`}
        >
          <i className="fa-solid fa-cloud-arrow-up text-2xl text-slate-400" aria-hidden="true" />
          <span className="text-sm font-semibold text-slate-700">Drag and drop files here, or click to choose</span>
          <span className="text-xs text-slate-500">PDF, Word, PowerPoint, Excel, text, images or ZIP, up to {formatFileSize(maxMaterialBytes)} each</span>
          <input
            id="module-files"
            type="file"
            multiple
            accept={materialFileTypes.map((type) => `.${type}`).join(',')}
            onChange={(event) => { addFiles(event.target.files); event.target.value = '' }}
            className="sr-only"
          />
        </label>

        {form.files.length > 0 && (
          <ul className="mt-2 divide-y divide-slate-100 rounded-lg border border-slate-200">
            {form.files.map((file) => (
              <li key={`${file.name}-${file.size}`} className="flex items-center justify-between gap-3 px-3 py-2">
                <span className="min-w-0 truncate text-sm text-slate-800"><i className="fa-solid fa-file-lines mr-2 text-slate-400" aria-hidden="true" />{file.name} <span className="text-xs text-slate-500">· {formatFileSize(file.size)} · to upload</span></span>
                <button type="button" onClick={() => setForm({ ...form, files: form.files.filter((item) => item !== file) })} aria-label={`Remove ${file.name}`} className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100"><i className="fa-solid fa-xmark" aria-hidden="true" /></button>
              </li>
            ))}
          </ul>
        )}
      </div>

      <Field label="Video link" htmlFor="module-link" hint="Paste the address of a video (YouTube, Vimeo, Drive, ...) and add it. Learners open it to watch.">
        <div className="mt-1.5 flex gap-2">
          <input
            id="module-link"
            type="url"
            inputMode="url"
            value={link}
            onChange={(event) => setLink(event.target.value)}
            onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); addLink() } }}
            placeholder="https://www.youtube.com/watch?v=..."
            className={`${fieldClass} mt-0 min-w-0 flex-1`}
          />
          <button type="button" onClick={addLink} disabled={!link.trim()} className="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">Add link</button>
        </div>
      </Field>

      {form.links.length > 0 && (
        <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200">
          {form.links.map((item) => (
            <li key={item} className="flex items-center justify-between gap-3 px-3 py-2">
              <span className="min-w-0 truncate text-sm text-slate-800"><i className="fa-solid fa-circle-play mr-2 text-red-500" aria-hidden="true" />{item} <span className="text-xs text-slate-500">· to add</span></span>
              <button type="button" onClick={() => setForm({ ...form, links: form.links.filter((other) => other !== item) })} aria-label={`Remove ${item}`} className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100"><i className="fa-solid fa-xmark" aria-hidden="true" /></button>
            </li>
          ))}
        </ul>
      )}

      {problem && <p role="alert" className="text-xs font-medium text-red-600"><i className="fa-solid fa-circle-exclamation mr-1.5" aria-hidden="true" />{problem}</p>}

      {materials.length > 0 && (
        <div>
          <p className="mb-1.5 text-xs font-semibold text-slate-700">Already in this module</p>
          <ModuleMaterials materials={materials} onRemove={onRemoveMaterial} removingId={removingMaterialId} onRestore={onRestoreMaterial} restoringId={restoringMaterialId} />
        </div>
      )}

      <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
        <button
          type="button"
          onClick={onCancel}
          className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
        >
          Cancel
        </button>
        <button
          type="submit"
          disabled={isPending || !form.title}
          className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
        >
          <i className={`fa-solid ${isPending ? 'fa-circle-notch animate-spin' : 'fa-floppy-disk'}`} aria-hidden="true" />
          {isPending ? 'Saving...' : editingId ? 'Update module' : 'Create module'}
        </button>
      </div>
    </form>
  )
}
