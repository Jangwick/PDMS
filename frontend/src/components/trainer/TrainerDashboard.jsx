import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import MainLayout from '../layout/MainLayout'
import { useAuthStore } from '../../store/authStore'
import { api } from '../../lib/api'
import { apiError } from '../../lib/exams'
import { downloadApiCsv } from '../../lib/csv'

// Schedule rows carry a date plus clock times; the times may arrive as "HH:MM"
// office time or as full instants — show a clock reading either way.
function formatClock(value) {
  if (!value) return ''
  if (String(value).includes('T')) {
    return new Date(value).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
  }
  const [hours, minutes] = String(value).split(':')
  return new Date(1970, 0, 1, Number(hours), Number(minutes)).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
}

function formatDay(value) {
  if (!value) return ''
  // Noon keeps a time zone from showing the day before.
  const day = String(value).includes('T') ? new Date(value) : new Date(`${value}T12:00:00`)
  return day.toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' })
}

function SummaryCard({ label, value, icon, tone, loading }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex items-center justify-between gap-3">
        <div>
          <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>
          {loading ? <div className="mt-2 h-7 w-12 animate-pulse rounded bg-slate-100" /> : <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>}
        </div>
        <span className={`flex h-10 w-10 items-center justify-center rounded-lg ${tone}`}>
          <i className={`fa-solid ${icon}`} aria-hidden="true" />
        </span>
      </div>
    </article>
  )
}

function SessionRow({ session }) {
  const parent = session.parent || {}
  return (
    <li className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0">
        <p className="truncate text-sm font-semibold text-slate-900">{session.title || parent.title || 'Session'}</p>
        <p className="text-xs text-slate-500">
          {parent.title && session.title && session.title !== parent.title ? `${parent.title} · ` : ''}
          {parent.type === 'course' ? 'Course' : 'Training'}
          {session.location ? ` · ${session.location}` : ''}
        </p>
      </div>
      <p className="shrink-0 text-xs font-semibold text-slate-600">
        <i className="fa-regular fa-clock mr-1.5" aria-hidden="true" />
        {formatClock(session.start_time)}{session.end_time ? ` – ${formatClock(session.end_time)}` : ''}
      </p>
    </li>
  )
}

// What a signed-in trainer sees on /dashboard: their next sessions, the grading
// queue, pass rates on their trainings, and their full schedule with CSV export.
export default function TrainerDashboard() {
  const { user } = useAuthStore()
  const [csvError, setCsvError] = useState('')

  const { data: dash, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['trainer-dashboard'],
    queryFn: async () => (await api.get('/trainers/me/dashboard')).data,
    staleTime: 0,
  })

  const { data: schedule, isLoading: scheduleLoading } = useQuery({
    queryKey: ['trainer-schedule'],
    queryFn: async () => (await api.get('/trainers/me/schedule')).data,
    staleTime: 0,
  })

  const todaySessions = dash?.today_sessions || []
  const weekSessions = dash?.week_sessions || []
  const passRates = dash?.pass_rates || []
  // The contract sends a count; keep the door open for a list of {exam_id,title,count}.
  const toGradeList = Array.isArray(dash?.trainees_to_grade) ? dash.trainees_to_grade : []
  const toGradeCount = Array.isArray(dash?.trainees_to_grade)
    ? dash.trainees_to_grade.reduce((total, item) => total + (item.count ?? item.pending ?? 1), 0)
    : (dash?.trainees_to_grade ?? 0)

  const sessions = schedule?.sessions || []
  const byDate = sessions.reduce((groups, session) => {
    const key = session.date || String(session.start_time || '').slice(0, 10) || 'Undated'
    groups[key] = [...(groups[key] || []), session]
    return groups
  }, {})
  const days = Object.keys(byDate).sort()

  const firstName = user?.name?.split(' ')[0] || 'Trainer'
  const today = new Intl.DateTimeFormat('en', { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date())

  const summaryCards = [
    { label: 'Sessions today', value: todaySessions.length, icon: 'fa-calendar-day', tone: 'bg-blue-50 text-blue-700' },
    { label: 'Sessions this week', value: weekSessions.length, icon: 'fa-calendar-week', tone: 'bg-teal-50 text-teal-700' },
    { label: 'Trainees to grade', value: toGradeCount, icon: 'fa-user-check', tone: 'bg-amber-50 text-amber-700' },
    { label: 'Schedule entries', value: sessions.length, icon: 'fa-calendar-check', tone: 'bg-slate-100 text-slate-700' },
  ]

  return (
    <MainLayout>
      <div className="space-y-6">
        <section className="overflow-hidden rounded-xl bg-brand-dark text-white shadow-sm" aria-labelledby="trainer-dashboard-title">
          <div className="grid gap-6 px-5 py-6 sm:px-7 lg:grid-cols-[1fr_auto] lg:items-center">
            <div>
              <p className="text-xs font-semibold uppercase tracking-[0.18em] text-blue-200">Trainer</p>
              <h1 id="trainer-dashboard-title" className="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">Welcome back, {firstName}</h1>
              <p className="mt-2 max-w-2xl text-sm leading-6 text-slate-300">Your sessions, exams to grade, and trainee results in one place.</p>
              <p className="mt-4 flex items-center gap-2 text-xs font-medium text-slate-400">
                <i className="fa-regular fa-calendar" aria-hidden="true" />
                {today}
              </p>
            </div>
            <nav className="flex flex-wrap gap-2" aria-label="Trainer shortcuts">
              <Link to="/training" className="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3.5 py-2.5 text-xs font-semibold text-white transition hover:border-white/25 hover:bg-white/15">
                <i className="fa-solid fa-chalkboard-user" aria-hidden="true" />My trainings
              </Link>
              <Link to="/learning" className="inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/10 px-3.5 py-2.5 text-xs font-semibold text-white transition hover:border-white/25 hover:bg-white/15">
                <i className="fa-solid fa-book-open" aria-hidden="true" />My courses
              </Link>
            </nav>
          </div>
        </section>

        {isError && (
          <div className="flex flex-col gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 sm:flex-row sm:items-center sm:justify-between" role="alert">
            <div className="flex items-start gap-3">
              <i className="fa-solid fa-circle-exclamation mt-0.5" aria-hidden="true" />
              <div>
                <p className="font-semibold">Dashboard data could not be loaded</p>
                <p className="mt-0.5 text-red-700">{apiError(error, 'Please check the connection and try again.')}</p>
              </div>
            </div>
            <button type="button" onClick={() => refetch()} className="inline-flex items-center justify-center gap-2 rounded-lg border border-red-300 bg-white px-3 py-2 text-xs font-semibold text-red-700 transition hover:bg-red-100">
              <i className="fa-solid fa-rotate-right" aria-hidden="true" />
              Try again
            </button>
          </div>
        )}

        <section className="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Trainer summary">
          {summaryCards.map((card) => <SummaryCard key={card.label} {...card} loading={isLoading} />)}
        </section>

        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
          <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="today-heading">
            <h2 id="today-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-calendar-day mr-2 text-brand-blue" aria-hidden="true" />Today</h2>
            {isLoading ? (
              <div className="mt-3 space-y-2">{Array.from({ length: 2 }, (_, index) => <div key={index} className="h-12 animate-pulse rounded-lg bg-slate-100" />)}</div>
            ) : todaySessions.length === 0 ? (
              <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">No sessions today.</p>
            ) : (
              <ul className="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200">
                {todaySessions.map((session) => <SessionRow key={`today-${session.parent?.type || 's'}-${session.id}`} session={session} />)}
              </ul>
            )}
          </section>

          <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="week-heading">
            <h2 id="week-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-calendar-week mr-2 text-brand-blue" aria-hidden="true" />This week</h2>
            {isLoading ? (
              <div className="mt-3 space-y-2">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-12 animate-pulse rounded-lg bg-slate-100" />)}</div>
            ) : weekSessions.length === 0 ? (
              <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Nothing scheduled this week.</p>
            ) : (
              <ul className="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200">
                {weekSessions.map((session) => <SessionRow key={`week-${session.parent?.type || 's'}-${session.id}`} session={session} />)}
              </ul>
            )}
          </section>
        </div>

        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
          <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="grading-heading">
            <h2 id="grading-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-user-check mr-2 text-amber-600" aria-hidden="true" />Trainees to grade</h2>
            <p className="mt-0.5 text-xs text-slate-500">Submitted exam answers waiting for your marks</p>
            {isLoading ? (
              <div className="mt-3 h-14 animate-pulse rounded-lg bg-slate-100" />
            ) : toGradeCount === 0 ? (
              <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Nothing is waiting for grading.</p>
            ) : toGradeList.length > 0 ? (
              <ul className="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200">
                {toGradeList.map((item, index) => (
                  <li key={item.exam_id ?? index} className="flex items-center justify-between gap-3 px-4 py-3">
                    <span className="min-w-0">
                      <span className="block truncate text-sm font-semibold text-slate-900">{item.title || item.exam_title || 'Exam'}</span>
                      <span className="text-xs text-slate-500">{item.count ?? item.pending ?? 1} to grade</span>
                    </span>
                    {item.exam_id && (
                      <Link to={`/exams/${item.exam_id}/builder?tab=results`} className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                        Grade<i className="fa-solid fa-arrow-right" aria-hidden="true" />
                      </Link>
                    )}
                  </li>
                ))}
              </ul>
            ) : (
              <div className="mt-3 flex items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                <p className="text-sm font-semibold text-amber-800">{toGradeCount} submitted {toGradeCount === 1 ? 'answer' : 'answers'} need grading.</p>
                <Link to="/training" className="inline-flex shrink-0 items-center gap-2 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                  Open exams<i className="fa-solid fa-arrow-right" aria-hidden="true" />
                </Link>
              </div>
            )}
          </section>

          <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="pass-rates-heading">
            <h2 id="pass-rates-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-chart-simple mr-2 text-emerald-600" aria-hidden="true" />Pass rates</h2>
            <p className="mt-0.5 text-xs text-slate-500">Graded exam attempts on your trainings and courses</p>
            {isLoading ? (
              <div className="mt-3 h-14 animate-pulse rounded-lg bg-slate-100" />
            ) : passRates.length === 0 ? (
              <p className="mt-3 rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">No graded exams yet.</p>
            ) : (
              <div className="mt-3 overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                    <tr>
                      <th className="py-2 pr-3">Exam</th>
                      <th className="py-2 pr-3 text-center">Graded</th>
                      <th className="py-2 pr-3 text-center">Passed</th>
                      <th className="py-2 w-28">Pass rate</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {passRates.map((row, index) => {
                      const rate = Math.round(row.rate ?? 0)
                      return (
                        <tr key={row.title ?? index}>
                          <td className="py-2.5 pr-3 font-medium text-slate-800">{row.title}</td>
                          <td className="py-2.5 pr-3 text-center text-slate-600">{row.graded ?? 0}</td>
                          <td className="py-2.5 pr-3 text-center text-slate-600">{row.passed ?? 0}</td>
                          <td className="py-2.5">
                            <div className="flex items-center gap-2">
                              <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={rate} aria-valuemin={0} aria-valuemax={100} aria-label={`Pass rate of ${row.title}`}>
                                <div className={`h-full rounded-full ${rate >= 70 ? 'bg-emerald-500' : rate >= 40 ? 'bg-amber-400' : 'bg-red-400'}`} style={{ width: `${Math.min(100, rate)}%` }} />
                              </div>
                              <span className="w-9 text-right text-xs font-semibold text-slate-700">{rate}%</span>
                            </div>
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </div>

        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="schedule-heading">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 id="schedule-heading" className="text-base font-semibold text-slate-900"><i className="fa-solid fa-calendar-check mr-2 text-brand-blue" aria-hidden="true" />My schedule</h2>
              <p className="mt-0.5 text-xs text-slate-500">Every session of your trainings and courses, by date</p>
            </div>
            <button
              type="button"
              onClick={() => { setCsvError(''); downloadApiCsv('/trainers/me/schedule?format=csv', 'my-schedule.csv').catch((err) => setCsvError(apiError(err, 'Could not download the schedule.'))) }}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <i className="fa-solid fa-file-csv" aria-hidden="true" />Download CSV
            </button>
          </div>
          {csvError && <p role="alert" className="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{csvError}</p>}
          {scheduleLoading ? (
            <div className="mt-4 space-y-2">{Array.from({ length: 3 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-lg bg-slate-100" />)}</div>
          ) : days.length === 0 ? (
            <p className="mt-4 rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">No sessions on your schedule yet.</p>
          ) : (
            <div className="mt-4 space-y-4">
              {days.map((day) => (
                <div key={day}>
                  <h3 className="text-xs font-semibold uppercase tracking-wide text-slate-400">{formatDay(day) || day}</h3>
                  <ul className="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200">
                    {byDate[day].map((session) => <SessionRow key={`${session.parent?.type || 's'}-${session.id}`} session={session} />)}
                  </ul>
                </div>
              ))}
            </div>
          )}
        </section>
      </div>
    </MainLayout>
  )
}
