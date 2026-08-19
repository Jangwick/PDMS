import { useState } from 'react'
import { courseStatusLabel, courseStatusTone } from '../../lib/learning'

export default function CourseCard({
  course,
  canManage,
  onEdit,
  onDelete,
  onAddModule,
  onEditModule,
  onDeleteModule,
  onAddLesson,
  onEditLesson,
  onDeleteLesson,
}) {
  const [expandedCourse, setExpandedCourse] = useState(false)
  const [expandedModule, setExpandedModule] = useState(null)
  const modules = course.modules || []

  return (
    <article className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-base font-semibold text-slate-900">{course.title}</h3>
              <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${course.is_published ? courseStatusTone('published') : courseStatusTone('draft')}`}>
                {course.is_published ? courseStatusLabel('published') : courseStatusLabel('draft')}
              </span>
            </div>
            <p className="mt-1 line-clamp-2 text-sm text-slate-500">{course.description || 'No description provided.'}</p>
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-folder-open" aria-hidden="true" />
                {course.category || 'Uncategorized'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-clock" aria-hidden="true" />
                {course.duration_minutes || 0} min
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-cubes" aria-hidden="true" />
                {modules.length} {modules.length === 1 ? 'module' : 'modules'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-user-graduate" aria-hidden="true" />
                {course.enrollments_count ?? course.enrollments?.length ?? 0} enrolled
              </span>
            </div>
          </div>

          <div className="flex items-center gap-1">
            <button
              type="button"
              onClick={() => setExpandedCourse((prev) => !prev)}
              aria-label={expandedCourse ? 'Hide modules' : 'View modules'}
              title={expandedCourse ? 'Hide modules' : 'View modules'}
              className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100"
            >
              <i className={`fa-solid ${expandedCourse ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
            </button>
            {canManage && (
              <>
                <button
                  type="button"
                  onClick={() => onAddModule(course)}
                  aria-label="Add module"
                  title="Add module"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-solid fa-circle-plus" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onEdit(course)}
                  aria-label="Edit course"
                  title="Edit course"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                >
                  <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  onClick={() => onDelete(course)}
                  aria-label="Delete course"
                  title="Delete course"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                >
                  <i className="fa-regular fa-trash-can" aria-hidden="true" />
                </button>
              </>
            )}
          </div>
        </div>
      </div>

      {expandedCourse && (
        <div className="border-t border-slate-100 bg-slate-50 p-4">
          {modules.length === 0 ? (
            <p className="py-4 text-center text-sm text-slate-500">No modules yet.</p>
          ) : (
            <div className="space-y-3">
              {modules.map((module) => {
                const isOpen = expandedModule === module.id

                return (
                  <div key={module.id} className="rounded-lg border border-slate-200 bg-white p-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                      <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-2">
                          <i className="fa-solid fa-layer-group text-slate-400" aria-hidden="true" />
                          <span className="text-sm font-semibold text-slate-800">{module.title}</span>
                          <span className="text-xs text-slate-500">({module.lessons?.length || 0} lessons)</span>
                        </div>
                      </div>

                      <div className="flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => setExpandedModule(isOpen ? null : module.id)}
                          aria-label={isOpen ? 'Hide lessons' : 'View lessons'}
                            title={isOpen ? 'Hide lessons' : 'View lessons'}
                          className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100"
                        >
                          <i className={`fa-solid ${isOpen ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" />
                        </button>
                        {canManage && (
                          <>
                            <button
                              type="button"
                              onClick={() => onAddLesson(course, module)}
                              aria-label="Add lesson"
                              title="Add lesson"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                            >
                              <i className="fa-solid fa-circle-plus" aria-hidden="true" />
                            </button>
                            <button
                              type="button"
                              onClick={() => onEditModule(course, module)}
                              aria-label="Edit module"
                              title="Edit module"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                            >
                              <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                            </button>
                            <button
                              type="button"
                              onClick={() => onDeleteModule(course, module)}
                              aria-label="Delete module"
                              title="Delete module"
                              className="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                            >
                              <i className="fa-regular fa-trash-can" aria-hidden="true" />
                            </button>
                          </>
                        )}
                      </div>
                    </div>

                    {isOpen && (
                      <div className="mt-3 border-t border-slate-100 pt-3">
                        {!module.lessons?.length ? (
                          <p className="py-2 text-center text-xs text-slate-500">No lessons yet.</p>
                        ) : (
                          <ul className="space-y-1">
                            {module.lessons.map((lesson) => (
                              <li key={lesson.id} className="flex items-center justify-between rounded-lg px-2 py-1.5 hover:bg-slate-50">
                                <div className="flex items-center gap-2 text-sm text-slate-700">
                                  <i className="fa-regular fa-circle-play text-slate-400 text-xs" aria-hidden="true" />
                                  {lesson.title}
                                  {lesson.duration_minutes > 0 && <span className="text-xs text-slate-500">{lesson.duration_minutes} min</span>}
                                </div>
                                {canManage && (
                                  <div className="flex items-center gap-1">
                                    <button
                                      type="button"
                                      onClick={() => onEditLesson(course, module, lesson)}
                                      aria-label="Edit lesson"
                                      title="Edit lesson"
                                      className="flex h-7 w-7 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
                                    >
                                      <i className="fa-regular fa-pen-to-square" aria-hidden="true" />
                                    </button>
                                    <button
                                      type="button"
                                      onClick={() => onDeleteLesson(course, module, lesson)}
                                      aria-label="Delete lesson"
                                      title="Delete lesson"
                                      className="flex h-7 w-7 items-center justify-center rounded-lg text-red-600 hover:bg-red-50"
                                    >
                                      <i className="fa-regular fa-trash-can" aria-hidden="true" />
                                    </button>
                                  </div>
                                )}
                              </li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )}
                  </div>
                )
              })}
            </div>
          )}
        </div>
      )}
    </article>
  )
}
