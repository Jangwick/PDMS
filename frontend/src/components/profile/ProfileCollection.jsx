import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { asList } from '../../lib/exams'
import AwardList from '../recognition/AwardList'

function formatDate(value) {
  if (!value) return ''
  return new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })
}

// The employee's own collection on the Profile tab: badges and recognitions
// they were awarded, plus the course and training certificates granted to them.
export default function ProfileCollection() {
  const awards = useQuery({
    queryKey: ['recognitions', 'mine', 'collection'],
    queryFn: async () => (await api.get('/recognitions?mine=1&status=approved&per_page=50')).data,
    staleTime: 30_000,
  })
  const enrollments = useQuery({
    queryKey: ['learning', 'my-certificates'],
    queryFn: async () => (await api.get('/learning/enrollments?per_page=100')).data,
    staleTime: 30_000,
  })
  const trainingCerts = useQuery({
    queryKey: ['training', 'my-certificates'],
    queryFn: async () => (await api.get('/training-certificates')).data,
    staleTime: 30_000,
  })

  const awardsList = asList(awards.data)
  const courseCerts = asList(enrollments.data).filter((enrollment) => enrollment.certificate_granted_at)
  const trainingCertsList = asList(trainingCerts.data)
  const hasCertificates = courseCerts.length > 0 || trainingCertsList.length > 0
  const totalPoints = awards.data?.summary?.total_points ?? awardsList.reduce((sum, award) => sum + (award.points || 0), 0)

  return (
    <div className="space-y-6">
      <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="collection-awards">
        <div className="mb-3 flex items-center justify-between gap-3">
          <div>
            <h2 id="collection-awards" className="text-base font-semibold text-slate-900">
              <i className="fa-solid fa-award mr-2 text-amber-500" aria-hidden="true" />Badges &amp; recognition
            </h2>
            <p className="mt-0.5 text-xs text-slate-500">{totalPoints} points collected</p>
          </div>
          <Link to="/recognitions" className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-blue hover:text-blue-700">All recognition<i className="fa-solid fa-arrow-right" aria-hidden="true" /></Link>
        </div>
        {awards.isLoading ? (
          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">{Array.from({ length: 2 }, (_, index) => <div key={index} className="h-16 animate-pulse rounded-lg bg-slate-100" />)}</div>
        ) : (
          <AwardList awards={awardsList} empty="No badges or recognition yet — they show up here when awarded." />
        )}
      </section>

      <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="collection-certs">
        <div className="mb-3">
          <h2 id="collection-certs" className="text-base font-semibold text-slate-900">
            <i className="fa-solid fa-certificate mr-2 text-emerald-600" aria-hidden="true" />Certificates
          </h2>
          <p className="mt-0.5 text-xs text-slate-500">Course and training certificates granted to you.</p>
        </div>
        {enrollments.isLoading || trainingCerts.isLoading ? (
          <div className="space-y-2">{Array.from({ length: 2 }, (_, index) => <div key={index} className="h-12 animate-pulse rounded-lg bg-slate-100" />)}</div>
        ) : !hasCertificates ? (
          <div className="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">No certificates yet — finish a course or attend a training session to earn one.</div>
        ) : (
          <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200">
            {courseCerts.map((enrollment) => (
              <li key={`c-${enrollment.id}`} className="flex items-center justify-between gap-3 px-3 py-2.5">
                <div className="flex min-w-0 items-center gap-3">
                  <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><i className="fa-solid fa-book-open" aria-hidden="true" /></span>
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium text-slate-900">{enrollment.course?.title || 'Course'}</p>
                    <p className="text-xs text-slate-500">Course certificate · {formatDate(enrollment.certificate_granted_at)}</p>
                  </div>
                </div>
                <Link to={`/certificates/${enrollment.id}`} target="_blank" rel="noreferrer" className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                  <i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" />View
                </Link>
              </li>
            ))}
            {trainingCertsList.map((cert) => (
              <li key={`t-${cert.attendance_id}`} className="flex items-center justify-between gap-3 px-3 py-2.5">
                <div className="flex min-w-0 items-center gap-3">
                  <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-brand-blue"><i className="fa-solid fa-chalkboard-user" aria-hidden="true" /></span>
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium text-slate-900">{cert.training_title || 'Training'}</p>
                    <p className="truncate text-xs text-slate-500">{cert.certificate_number} · {formatDate(cert.completed_at)}</p>
                  </div>
                </div>
                <Link to={`/certificates/training/${cert.attendance_id}`} target="_blank" rel="noreferrer" className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                  <i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" />View
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  )
}
