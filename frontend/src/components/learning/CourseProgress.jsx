import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import ModuleMaterials from './ModuleMaterials'
import VideoEmbed, { TakeExamLink } from './VideoEmbed'
import { youtubeId } from '../../lib/learning'
import { useWatchStore } from '../../store/watchStore'

const byOrder = (a, b) => (a.order_index ?? 0) - (b.order_index ?? 0) || a.id - b.id

export default function CourseProgress({ enrollmentId }) {
  const queryClient = useQueryClient()
  // Lessons whose embedded video played to the end — gates "Mark complete".
  // Lives in a session store so collapsing a module doesn't drop the flag.
  const isWatched = useWatchStore((state) => state.isWatched)
  const { data, isLoading, error } = useQuery({
    queryKey: ['learning-progress', enrollmentId],
    queryFn: async () => (await api.get(`/learning/progress?enrollment_id=${enrollmentId}`)).data,
    staleTime: 0,
  })

  const complete = useMutation({
    mutationFn: (lessonId) => api.post('/learning/complete-lesson', { enrollment_id: enrollmentId, lesson_id: lessonId }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-progress', enrollmentId] })
      queryClient.invalidateQueries({ queryKey: ['learning-enrollments'] })
    },
  })

  if (isLoading) {
    return <div className="space-y-3" aria-busy="true">{Array.from({ length: 4 }, (_, index) => <div key={index} className="h-12 animate-pulse rounded-lg bg-slate-100" />)}</div>
  }

  if (error || !data) {
    return <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error?.response?.data?.message || 'Could not load this course. Please try again.'}</p>
  }

  const { enrollment } = data
  const courseId = enrollment.course?.id
  const modules = [...(enrollment.course?.modules || [])].sort(byOrder)
  const completedLessons = new Set((enrollment.progress || []).filter((item) => item.is_completed).map((item) => item.lesson_id))
  const isCompleted = enrollment.status === 'completed'
  const percent = Math.round(data.progress_percent || 0)
  const hasMaterials = modules.some((module) => module.materials?.length)

  return (
    <div className="space-y-5">
      <div>
        <div className="mb-1.5 flex items-center justify-between text-xs">
          <span className="text-slate-500">{data.completed_lessons} of {data.total_lessons} lessons completed</span>
          <span className="font-semibold text-slate-700">{percent}%</span>
        </div>
        <div className="h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} aria-label="Course progress">
          <div className={`h-full rounded-full transition-all ${isCompleted ? 'bg-emerald-500' : 'bg-brand-blue'}`} style={{ width: `${percent}%` }} />
        </div>
      </div>

      {isCompleted && (
        <div className="flex flex-col gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 sm:flex-row sm:items-center sm:justify-between" role="status">
          <div className="flex items-start gap-3">
            <i className="fa-solid fa-award mt-0.5 text-xl text-emerald-600" aria-hidden="true" />
            <div>
              <p className="text-sm font-semibold text-emerald-900">Course completed</p>
              <p className="text-xs text-emerald-800">
                {enrollment.certificate_granted_at
                  ? 'An Archon Nell certificate has been granted for this course.'
                  : 'The certificate becomes available once an Admin grants it.'}
              </p>
            </div>
          </div>
          <div className="flex shrink-0 items-center gap-2">
            {/* Only a finished course offers the exam — finishing every
                lesson is what flipped the enrollment to completed. */}
            <TakeExamLink courseId={courseId} />
            {enrollment.certificate_granted_at && (
              <Link to={`/certificates/${enrollmentId}`} target="_blank" rel="noreferrer" className="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                <i className="fa-solid fa-arrow-up-right-from-square text-xs" aria-hidden="true" />View certificate
              </Link>
            )}
          </div>
        </div>
      )}

      {complete.isError && (
        <p role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{complete.error?.response?.data?.message || 'Could not mark the lesson as complete. Please try again.'}</p>
      )}

      {data.total_lessons === 0 && !hasMaterials ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
          <i className="fa-solid fa-book-open text-2xl text-slate-300" aria-hidden="true" />
          <p className="mt-2 text-sm font-semibold text-slate-700">This course has no lessons or materials yet</p>
          <p className="mt-1 text-xs text-slate-500">They appear here as soon as they are added.</p>
        </div>
      ) : (
        modules.map((module) => (
          <section key={module.id} aria-label={module.title}>
            <h3 className="text-sm font-semibold text-slate-900">{module.title}</h3>
            {module.materials?.length > 0 && <div className="mt-2"><ModuleMaterials materials={module.materials} /></div>}
            <ul className={`mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200 ${module.lessons?.length ? '' : 'hidden'}`}>
              {[...(module.lessons || [])].sort(byOrder).map((lesson) => {
                const done = completedLessons.has(lesson.id)
                const pending = complete.isPending && complete.variables === lesson.id
                // An embedded video must be watched to the end before the
                // lesson can be marked complete.
                const mustWatch = Boolean(youtubeId(lesson.video_url)) && !done
                const watched = isWatched(lesson.id)

                return (
                  <li key={lesson.id} className="p-3">
                    <div className="flex items-center justify-between gap-3">
                      <div className="flex min-w-0 items-center gap-3">
                        <i className={`fa-solid ${done ? 'fa-circle-check text-emerald-500' : 'fa-circle text-slate-200'}`} aria-hidden="true" />
                        <div className="min-w-0">
                          <p className="truncate text-sm font-medium text-slate-900">{lesson.title}</p>
                          {lesson.duration_minutes ? <p className="text-xs text-slate-500">{lesson.duration_minutes} min</p> : null}
                        </div>
                      </div>
                      {done ? (
                        <span className="shrink-0 text-xs font-semibold text-emerald-600">Completed</span>
                      ) : (
                        <button type="button" onClick={() => complete.mutate(lesson.id)} disabled={complete.isPending || enrollment.status === 'dropped' || (mustWatch && !watched)} title={mustWatch && !watched ? 'Watch the video to the end first' : undefined} className="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60">
                          {pending ? 'Saving...' : mustWatch && !watched ? 'Watch the video first' : 'Mark complete'}
                        </button>
                      )}
                    </div>
                    {(lesson.content || lesson.video_url) && (
                      <details className="mt-2 pl-7">
                        <summary className="cursor-pointer text-xs font-semibold text-brand-blue">Lesson material</summary>
                        {lesson.content && <p className="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">{lesson.content}</p>}
                        {lesson.video_url && (youtubeId(lesson.video_url)
                          ? <VideoEmbed url={lesson.video_url} watchKey={lesson.id} onEnded={() => !done && complete.mutate(lesson.id)} />
                          : <a href={lesson.video_url} target="_blank" rel="noreferrer" className="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-blue hover:underline"><i className="fa-solid fa-circle-play" aria-hidden="true" />Watch the video</a>)}
                      </details>
                    )}
                  </li>
                )
              })}
            </ul>
          </section>
        ))
      )}

    </div>
  )
}
