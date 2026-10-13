import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import CourseModules from './CourseModules'
import CourseSessions from './CourseSessions'
import Modal from '../ui/Modal'
import { courseStatusLabel, courseStatusTone, formatCourseDate, formatCourseTimeSlot, formatDuration } from '../../lib/learning'

// `canManage` is the Admin's control of the course record and certificates;
// `canEditContent` also covers the course's own trainer, who manages its
// modules, lessons and session attendance but not the course itself.
export default function CourseCard({ course, canManage, canEditContent, onCertificates, onEdit, onDelete, onRestore, onAddModule, onEditModule, onDeleteModule, onRestoreModule, onAddLesson, onEditLesson, onDeleteLesson, onRestoreLesson }) {
  // One pop-up per course, with its modules and its daily sessions as tabs.
  // Null while it is closed.
  const [openTab, setOpenTab] = useState(null)
  // Deep link (a locked exam's "Finish X first" chip): /learning?course=ID
  // opens this card's content straight to the modules the employee must finish.
  const [searchParams, setSearchParams] = useSearchParams()
  // Admins get the catalog modal here; the page routes employees to their
  // enrollment's progress view instead (that's where lessons get finished).
  useEffect(() => {
    if (canManage && Number(searchParams.get('course')) === course.id) {
      setOpenTab('modules')
      searchParams.delete('course')
      setSearchParams(searchParams, { replace: true })
    }
  }, [searchParams, course.id, setSearchParams, canManage])

  const modules = course.modules || []
  const contentTabs = [
    { key: 'modules', label: 'Modules & lessons', icon: 'fa-cubes' },
    { key: 'sessions', label: 'Sessions', icon: 'fa-calendar-days' },
  ]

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
              {course.archived_at && (
                <span className="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                  <i className="fa-solid fa-box-archive mr-1" aria-hidden="true" />Archived
                </span>
              )}
            </div>
            <p className="mt-1 line-clamp-2 text-sm text-slate-500">{course.description || 'No description provided.'}</p>
            <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-folder-open" aria-hidden="true" />
                {course.category || 'Uncategorized'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-clock" aria-hidden="true" />
                {formatDuration(course.duration_minutes) || 'No duration'}{course.session_start_time && course.duration_minutes ? ' a day' : ''}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-cubes" aria-hidden="true" />
                {modules.length} {modules.length === 1 ? 'module' : 'modules'}
              </span>
              <span className="inline-flex items-center gap-1">
                <i className="fa-solid fa-user-graduate" aria-hidden="true" />
                {course.enrollments_count ?? course.enrollments?.length ?? 0} enrolled
              </span>
              {course.start_date && (
                <span className="inline-flex items-center gap-1">
                  <i className="fa-solid fa-calendar-days" aria-hidden="true" />
                  {formatCourseDate(course.start_date)} to {formatCourseDate(course.end_date)}
                  {formatCourseTimeSlot(course) && ` · daily ${formatCourseTimeSlot(course)}`}
                  {course.has_ended && <span className="ml-1 rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-slate-600">Ended</span>}
                </span>
              )}
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-1">
            {/* Employees get their enrolled progress view — the catalog modal
                is browse-only and watching there records no progress. */}
            {(canManage || canEditContent) ? (
              <button
                type="button"
                onClick={() => setOpenTab('modules')}
                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                <i className="fa-solid fa-cubes" aria-hidden="true" />
                Modules &amp; sessions
              </button>
            ) : (
              <Link
                to={`/learning?course=${course.id}`}
                className="inline-flex items-center gap-2 rounded-lg bg-brand-blue px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-900"
              >
                <i className="fa-solid fa-play" aria-hidden="true" />
                Open course
              </Link>
            )}
            {canEditContent && !course.archived_at && (
              <button
                type="button"
                onClick={() => onAddModule(course)}
                aria-label="Add module"
                title="Add module"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-brand-blue hover:bg-blue-50"
              >
                <i className="fa-solid fa-circle-plus" aria-hidden="true" />
              </button>
            )}
            {canManage && !course.archived_at && (
              <>
                <button
                  type="button"
                  onClick={() => onCertificates(course)}
                  aria-label={`Enrolled employees and certificates for ${course.title}`}
                  title="Enrolled employees and certificates"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50"
                >
                  <i className="fa-solid fa-award" aria-hidden="true" />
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
                  aria-label="Archive course"
                  title="Archive course"
                  className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                >
                  <i className="fa-solid fa-box-archive" aria-hidden="true" />
                </button>
              </>
            )}
            {canManage && course.archived_at && (
              <button
                type="button"
                onClick={() => onRestore(course)}
                aria-label={`Restore ${course.title}`}
                title="Restore course"
                className="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900"
              >
                <i className="fa-solid fa-rotate-left" aria-hidden="true" />
              </button>
            )}
          </div>
        </div>
      </div>

      {/* Sits inside the card, which comes before the page's form modals, so a form opened from here appears on top. */}
      <Modal isOpen={openTab !== null} onClose={() => setOpenTab(null)} title={course.title}>
        {openTab !== null && (
          <div className="space-y-4">
            <div role="tablist" aria-label="Course content" className="flex gap-1 border-b border-slate-200">
              {contentTabs.map((tab) => (
                <button
                  key={tab.key}
                  type="button"
                  role="tab"
                  id={`course-${course.id}-tab-${tab.key}`}
                  aria-selected={openTab === tab.key}
                  aria-controls={`course-${course.id}-panel`}
                  onClick={() => setOpenTab(tab.key)}
                  className={`-mb-px inline-flex items-center gap-2 border-b-2 px-3 pb-2 text-sm font-semibold transition ${openTab === tab.key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-800'}`}
                >
                  <i className={`fa-solid ${tab.icon}`} aria-hidden="true" />
                  {tab.label}
                </button>
              ))}
            </div>

            <div id={`course-${course.id}-panel`} role="tabpanel" aria-labelledby={`course-${course.id}-tab-${openTab}`}>
              {openTab === 'modules' && (
                <CourseModules
                  course={course}
                  canManage={canEditContent}
                  onAddModule={onAddModule}
                  onEditModule={onEditModule}
                  onDeleteModule={onDeleteModule}
                  onRestoreModule={onRestoreModule}
                  onAddLesson={onAddLesson}
                  onEditLesson={onEditLesson}
                  onDeleteLesson={onDeleteLesson}
                  onRestoreLesson={onRestoreLesson}
                />
              )}
              {openTab === 'sessions' && <CourseSessions course={course} canManage={canEditContent} />}
            </div>
          </div>
        )}
      </Modal>
    </article>
  )
}
