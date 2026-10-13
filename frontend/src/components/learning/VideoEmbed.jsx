import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../../lib/api'
import { asList } from '../../lib/exams'
import { youtubeId } from '../../lib/learning'
import { useWatchStore } from '../../store/watchStore'

// The IFrame API loads once; callbacks queue behind the first registration.
const ytCallbacks = []
function whenYouTubeReady(callback) {
  if (window.YT?.Player) return callback()
  ytCallbacks.push(callback)
  if (!document.querySelector('script[src*="iframe_api"]')) {
    window.onYouTubeIframeAPIReady = () => { while (ytCallbacks.length) ytCallbacks.shift()() }
    const tag = document.createElement('script')
    tag.src = 'https://www.youtube.com/iframe_api'
    document.head.appendChild(tag)
  }
}

/**
 * Plays a YouTube video inline with the native control bar, so the employee
 * can pause, scrub or fast-forward. The lesson still completes only on ENDED.
 */
export default function VideoEmbed({ url, onEnded, watchKey }) {
  const id = youtubeId(url)
  const holder = useRef(null)
  const wrapper = useRef(null)
  const key = watchKey ?? id
  const watched = useWatchStore((state) => state.watched.has(key))
  const markWatched = useWatchStore((state) => state.markWatched)
  const [unavailable, setUnavailable] = useState(false)
  const endedRef = useRef(() => {})
  endedRef.current = () => {
    markWatched(key)
    onEnded?.()
  }

  useEffect(() => {
    if (!id || !holder.current) return undefined
    let player
    let mounted = true
    const mount = () => {
      if (!mounted || player) return
      whenYouTubeReady(() => {
        if (player) return
        player = new window.YT.Player(holder.current, {
        videoId: id,
        playerVars: { controls: 1, rel: 0, modestbranding: 1, playsinline: 1 },
          events: {
            // 100 = deleted/private, 101/150/153 = embed blocked — the metadata
            // lied (or changed since). Fall back to an external watch link.
            // The parent's onEnded marks the lesson watched, which is what
            // unlocks the manual "Mark complete" button — firing it here keeps
            // that escape hatch open when the video itself can never play.
            onError: () => {
              setUnavailable(true)
              endedRef.current?.()
            },
            onStateChange: (event) => {
              if (event.data === window.YT.PlayerState.ENDED) {
                endedRef.current?.()
              }
            },
          },
        })
      })
    }
    // Players cost ~500KB each; mount only when scrolled into view.
    const observer = new IntersectionObserver(
      ([entry]) => entry.isIntersecting && (mount(), observer.disconnect()),
      { rootMargin: '200px' }
    )
    observer.observe(holder.current)
    return () => { mounted = false; observer.disconnect(); player?.destroy() }
  }, [id])

  if (!id) return null

  if (unavailable) {
    return (
      <div className="mt-2 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
        <i className="fa-solid fa-circle-exclamation mr-1.5 text-amber-500" aria-hidden="true" />
        This video can no longer play here — you can mark the lesson complete, or{' '}
        <a href={`https://www.youtube.com/watch?v=${id}`} target="_blank" rel="noreferrer" className="font-semibold text-brand-blue hover:underline">watch it on YouTube instead</a>.
      </div>
    )
  }

  return (
    <div className="mt-2 space-y-2">
      <div ref={wrapper} className="group relative aspect-video w-full overflow-hidden rounded-lg border border-slate-200 bg-black">
        <div ref={holder} className="h-full w-full" title="Training video" />
        {/* YT.Player replaces `holder` with an iframe, so fullscreen hangs off
            the wrapper ref instead — holder.current is detached after mount. */}
        <button
          type="button"
          onClick={() => wrapper.current?.requestFullscreen?.()}
          aria-label="Watch in fullscreen"
          title="Fullscreen"
          className="absolute right-2 top-2 flex h-9 w-9 items-center justify-center rounded-lg bg-black/60 text-white opacity-0 transition hover:bg-black/80 focus:opacity-100 group-hover:opacity-100"
        >
          <i className="fa-solid fa-expand" aria-hidden="true" />
        </button>
      </div>
      {watched ? (
        <p className="text-xs font-semibold text-emerald-600"><i className="fa-solid fa-circle-check mr-1" aria-hidden="true" />Video finished</p>
      ) : (
        <p className="text-xs text-slate-500">Finish the video to complete the lesson.</p>
      )}
    </div>
  )
}

/**
 * "Take the exam" shown after a video/lesson is finished: resolves the training
 * exam gated on this course, links straight to it when one is published and
 * takeable, otherwise sends the employee to Training Management.
 */
export function TakeExamLink({ courseId, className = '' }) {
  const { data, isLoading } = useQuery({
    queryKey: ['exams', 'for-course', courseId],
    queryFn: async () => (await api.get(`/exams?requires_course=${courseId}&archived=0`)).data,
    staleTime: 30_000,
    enabled: Boolean(courseId),
  })
  const exam = asList(data)[0]

  // Until the lookup lands the destination is unknown — a premature
  // "Go to Training Management" link would bounce the employee off the
  // course→exam flow for a moment. Stay inert instead.
  if (isLoading) {
    return (
      <span className={`inline-flex items-center gap-2 rounded-lg bg-brand-blue px-3 py-2 text-xs font-semibold text-white opacity-70 ${className}`}>
        <i className="fa-solid fa-circle-notch fa-spin" aria-hidden="true" />
        Finding the exam...
      </span>
    )
  }

  // The exam exists but the gate is still shut (attendance or prerequisite
  // course) — send the employee to the course instead of a 403.
  if (exam && exam.eligible === false && exam.locked_reason === 'prerequisite' && Number(exam.prerequisite?.course_id) === Number(courseId)) {
    // The gate is the course on screen right now — a link to it goes nowhere.
    return (
      <span className={`inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 ${className}`}>
        <i className="fa-solid fa-lock" aria-hidden="true" />
        Finish this course to unlock the exam
      </span>
    )
  }

  if (exam && exam.eligible === false) {
    return (
      <Link
        to={exam.locked_reason === 'prerequisite' && exam.prerequisite?.course_id ? `/learning?course=${exam.prerequisite.course_id}` : `/learning?course=${courseId}`}
        className={`inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 ${className}`}
      >
        <i className="fa-solid fa-lock" aria-hidden="true" />
        Finish the course first
      </Link>
    )
  }

  // No exam gates or links to this course — nothing to offer.
  if (!exam) return null

  return (
    <Link
      to={`/exams/${exam.id}/take`}
      className={`inline-flex items-center gap-2 rounded-lg bg-brand-blue px-3 py-2 text-xs font-semibold text-white hover:bg-blue-900 ${className}`}
    >
      <i className="fa-solid fa-pen-to-square" aria-hidden="true" />
      Take the exam
    </Link>
  )
}
