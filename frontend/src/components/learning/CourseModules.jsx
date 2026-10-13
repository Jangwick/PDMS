import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import Modal from '../ui/Modal'
import ModuleMaterials from './ModuleMaterials'
import VideoEmbed, { TakeExamLink } from './VideoEmbed'
import { youtubeId } from '../../lib/learning'
import { api } from '../../lib/api'
import { apiError } from '../../lib/exams'

// The "Modules & lessons" tab of a course's pop-up: its modules, each of which opens into its lessons.
export default function CourseModules({ course, canManage, onAddModule, onEditModule, onDeleteModule, onRestoreModule, onAddLesson, onEditLesson, onDeleteLesson, onRestoreLesson }) {
  const queryClient = useQueryClient()
  const [openModuleId, setOpenModuleId] = useState(null)
  const [openLessonId, setOpenLessonId] = useState(null)
  const [generating, setGenerating] = useState(false)
  const [generateCount, setGenerateCount] = useState(3)
  const [generateError, setGenerateError] = useState('')

  // AI outline: drafts modules + lessons (with video links) from the course topic.
  const [generateDone, setGenerateDone] = useState(null)

  const generateModules = useMutation({
    mutationFn: () => api.post(`/courses/${course.id}/modules/generate`, { modules: generateCount }),
    onSuccess: (response) => {
      setGenerating(false)
      setGenerateError('')
      setGenerateDone({
        added: response.data?.modules?.length ?? 0,
        skipped: response.data?.skipped ?? 0,
      })
      queryClient.invalidateQueries({ queryKey: ['learning-courses'] })
    },
    onError: (err) => setGenerateError(apiError(err, 'Could not generate the modules. Try again.')),
  })
  const modules = course.modules || []
  const lessonCount = modules.reduce((total, module) => total + (module.lessons?.length || 0), 0)

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-slate-500">
          <i className="fa-solid fa-cubes mr-1.5" aria-hidden="true" />{modules.length} {modules.length === 1 ? 'module' : 'modules'}
          <span className="mx-2 text-slate-300">|</span>
          <i className="fa-regular fa-circle-play mr-1.5" aria-hidden="true" />{lessonCount} {lessonCount === 1 ? 'lesson' : 'lessons'}
          {generateDone && (
            <span className="ml-2 text-xs font-semibold text-emerald-600">
              <i className="fa-solid fa-circle-check mr-1" aria-hidden="true" />
              Added {generateDone.added} {generateDone.added === 1 ? 'module' : 'modules'}{generateDone.skipped > 0 ? ` — skipped ${generateDone.skipped} ${generateDone.skipped === 1 ? 'duplicate' : 'duplicates'}` : ''}
            </span>
          )}
        </p>
        {canManage ? (
          <div className="flex items-center gap-2">
            <button type="button" onClick={() => { setGenerateDone(null); setGenerating(true) }} className="inline-flex items-center gap-2 rounded-lg border border-brand-blue bg-blue-50 px-3 py-2 text-xs font-semibold text-brand-blue hover:bg-blue-100">
              <i className="fa-solid fa-wand-magic-sparkles" aria-hidden="true" />Generate with AI
            </button>
            <button type="button" onClick={() => onAddModule(course)} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">
              <i className="fa-solid fa-plus" aria-hidden="true" />Add module
            </button>
          </div>
        ) : (
          // Employees browsing the catalog get the exam CTA too — it resolves
          // to "Take the exam" or a locked "finish the course" hint by itself.
          <TakeExamLink courseId={course.id} />
        )}
      </div>

      {modules.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-cubes text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">No modules yet</p>
        </div>
      ) : (
        modules.map((module, index) => {
          const lessons = module.lessons || []
          const materials = module.materials || []
          const isOpen = openModuleId === module.id

          return (
            <section key={module.id} className="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label={`Module: ${module.title}`}>
              <div className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <button
                  type="button"
                  onClick={() => setOpenModuleId(isOpen ? null : module.id)}
                  aria-expanded={isOpen}
                  aria-controls={`module-${module.id}-lessons`}
                  className="flex min-w-0 flex-1 items-center gap-3 rounded-lg text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-200"
                >
                  <i className={`fa-solid ${isOpen ? 'fa-chevron-up' : 'fa-chevron-down'} w-4 text-xs text-slate-400`} aria-hidden="true" />
                  <span className="min-w-0">
                    <span className="flex flex-wrap items-center gap-2">
                      <span className="block text-[11px] font-semibold uppercase tracking-wide text-slate-400">Module {index + 1}</span>
                      {module.archived_at && (
                        <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                          <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                        </span>
                      )}
                    </span>
                    <span className="block truncate text-sm font-semibold text-slate-900">{module.title}</span>
                    <span className="mt-0.5 block text-xs text-slate-500">
                      {lessons.length} {lessons.length === 1 ? 'lesson' : 'lessons'}
                      {materials.length > 0 && ` · ${materials.length} ${materials.length === 1 ? 'material' : 'materials'}`}
                    </span>
                  </span>
                </button>
                {canManage && !module.archived_at && (
                  <div className="flex shrink-0 items-center gap-1">
                    <button type="button" onClick={() => onAddLesson(course, module)} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                      <i className="fa-solid fa-plus" aria-hidden="true" />Add lesson
                    </button>
                    <button type="button" onClick={() => onEditModule(course, module)} aria-label={`Edit module ${module.title}`} title="Edit module" className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50">
                      <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                    </button>
                    <button type="button" onClick={() => onDeleteModule(course, module)} aria-label={`Archive module ${module.title}`} title="Archive module" className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                      <i className="fa-solid fa-box-archive" aria-hidden="true" />
                    </button>
                  </div>
                )}
                {canManage && module.archived_at && (
                  <button type="button" onClick={() => onRestoreModule(course, module)} aria-label={`Restore module ${module.title}`} title="Restore module" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                    <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                  </button>
                )}
              </div>

              {isOpen && materials.length > 0 && (
                <div className="border-t border-slate-200 bg-slate-50 p-4">
                  <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Learning materials</p>
                  <ModuleMaterials materials={materials} />
                </div>
              )}

              {!isOpen ? null : lessons.length === 0 ? (
                <p id={`module-${module.id}-lessons`} className="border-t border-slate-200 p-4 text-center text-xs text-slate-500">No lessons in this module yet.</p>
              ) : (
                <ol id={`module-${module.id}-lessons`} className="divide-y divide-slate-100 border-t border-slate-200">
                  {lessons.map((lesson, lessonIndex) => {
                    const lessonOpen = openLessonId === lesson.id
                    return (
                    <li key={lesson.id} className="px-4 py-2.5">
                      <div className="flex items-center justify-between gap-3">
                      <button
                        type="button"
                        onClick={() => setOpenLessonId(lessonOpen ? null : lesson.id)}
                        aria-expanded={lessonOpen}
                        aria-controls={`lesson-${lesson.id}-detail`}
                        className="flex min-w-0 flex-1 items-center gap-3 rounded-lg text-left text-sm text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-200"
                      >
                        <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">{lessonIndex + 1}</span>
                        <span className="truncate font-medium">{lesson.title}</span>
                        {lesson.archived_at && <span className="inline-flex shrink-0 items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"><i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived</span>}
                        {lesson.video_url && <i className="fa-regular fa-circle-play shrink-0 text-xs text-brand-blue" title="Has video" aria-hidden="true" />}
                        {lesson.duration_minutes > 0 && <span className="shrink-0 text-xs text-slate-500">{lesson.duration_minutes} min</span>}
                        <i className={`fa-solid ${lessonOpen ? 'fa-chevron-up' : 'fa-chevron-down'} ml-auto w-4 shrink-0 text-xs text-slate-400`} aria-hidden="true" />
                      </button>
                      {canManage && (
                        <div className="flex shrink-0 items-center gap-1">
                          {!lesson.archived_at && (
                            <>
                              <button type="button" onClick={() => onEditLesson(course, module, lesson)} aria-label={`Edit lesson ${lesson.title}`} title="Edit lesson" className="flex h-7 w-7 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50">
                                <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                              </button>
                              <button type="button" onClick={() => onDeleteLesson(course, module, lesson)} aria-label={`Archive lesson ${lesson.title}`} title="Archive lesson" className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                                <i className="fa-solid fa-box-archive" aria-hidden="true" />
                              </button>
                            </>
                          )}
                          {lesson.archived_at && (
                            <button type="button" onClick={() => onRestoreLesson(course, module, lesson)} aria-label={`Restore lesson ${lesson.title}`} title="Restore lesson" className="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
                              <i className="fa-solid fa-rotate-left" aria-hidden="true" />
                            </button>
                          )}
                        </div>
                      )}
                      </div>
                      {lesson.video_url && (
                        <div className="mt-2 pl-9">
                          {youtubeId(lesson.video_url)
                            ? <VideoEmbed url={lesson.video_url} watchKey={lesson.id} />
                            : <a href={lesson.video_url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:underline"><i className="fa-solid fa-circle-play" aria-hidden="true" />Watch video</a>}
                        </div>
                      )}
                      {lessonOpen && (
                        <div id={`lesson-${lesson.id}-detail`} className="mt-2 pl-9">
                          {lesson.content
                            ? <p className="whitespace-pre-line text-sm leading-relaxed text-slate-600">{lesson.content}</p>
                            : <p className="text-sm italic text-slate-400">No written content for this lesson.</p>}
                        </div>
                      )}
                    </li>
                  )})}
                </ol>
              )}
            </section>
          )
        })
      )}

      <Modal isOpen={generating} onClose={() => !generateModules.isPending && setGenerating(false)} title="Generate modules with AI">
        <div className="space-y-4">
          <p className="text-sm text-slate-600">
            Drafts a module outline from <span className="font-semibold">{course.title}</span>'s topic — each lesson gets text and a related video link. Everything is editable afterwards.
          </p>
          {modules.length > 0 && (
            <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
              <i className="fa-solid fa-circle-info mr-1.5" aria-hidden="true" />
              This course already has {modules.length} {modules.length === 1 ? 'module' : 'modules'} — AI appends new ones and skips titles that already exist.
            </p>
          )}
          {generateError && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{generateError}</p>}
          <div>
            <label htmlFor="generate-modules-count" className="text-xs font-semibold text-slate-700">Modules</label>
            <select id="generate-modules-count" value={generateCount} onChange={(event) => setGenerateCount(Number(event.target.value))} className="mt-1.5 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-brand-blue focus:ring-2 focus:ring-blue-100">
              {[2, 3, 5].map((count) => <option key={count} value={count}>{count} modules</option>)}
            </select>
          </div>
          <div className="flex flex-col-reverse gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button type="button" onClick={() => setGenerating(false)} disabled={generateModules.isPending} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">Cancel</button>
            <button type="button" onClick={() => generateModules.mutate()} disabled={generateModules.isPending} className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-blue px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60">
              <i className={`fa-solid ${generateModules.isPending ? 'fa-circle-notch fa-spin' : 'fa-wand-magic-sparkles'}`} aria-hidden="true" />
              {generateModules.isPending ? 'Generating...' : 'Generate modules'}
            </button>
          </div>
        </div>
      </Modal>
    </div>
  )
}
