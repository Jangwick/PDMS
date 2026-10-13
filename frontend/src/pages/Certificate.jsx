import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import { api } from '../lib/api'
import { proficiencyLabel } from '../lib/competencies'
import { formatDuration } from '../lib/learning'

// Brand colours sampled from the Archon Nell logo.
const NAVY = '#183664'
const RED = '#b00f30'

// Everything on the sheet is sized in cqw (1% of the sheet's width), so the
// certificate looks the same on a phone, on a desktop and on an A4 page.
const printStyles = `
  @page { size: A4 landscape; margin: 0; }
  @media print {
    html, body { background: #fff !important; }
    .certificate-sheet {
      width: 297mm !important;
      height: 210mm !important;
      max-width: none !important;
      margin: 0 !important;
      box-shadow: none !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
  }
`

// One sheet, three ways to earn it: a completed course an Admin has certified, attendance at a
// completed training session, or an assessed competency an Admin has certified.
const kinds = {
  course: {
    endpoint: (id) => `/learning/enrollments/${id}/certificate`,
    subtitle: 'of Completion',
    phrase: 'for successfully completing the course',
    dateLabel: 'Date of completion',
    back: '/learning',
    backLabel: 'Back to Learning',
    notYet: 'A certificate is available once the course is completed and an Admin has granted it.',
  },
  training: {
    endpoint: (id) => `/training-attendance/${id}/certificate`,
    subtitle: 'of Completion',
    phrase: 'for successfully completing the training',
    dateLabel: 'Date of completion',
    back: '/training',
    backLabel: 'Back to Training',
    notYet: 'A certificate is issued once the session is completed and attendance is recorded.',
  },
  competency: {
    endpoint: (id) => `/competency-profiles/${id}/certificate`,
    subtitle: 'of Competency',
    phrase: 'for demonstrating proficiency in',
    dateLabel: 'Date of certification',
    back: '/competencies',
    backLabel: 'Back to Competencies',
    notYet: 'A certificate is available once an Admin has granted it for this assessment.',
  },
}

export default function Certificate({ kind = 'course' }) {
  const { id } = useParams()
  const { endpoint, subtitle, phrase, dateLabel, back, backLabel, notYet } = kinds[kind]
  const { data: certificate, isLoading, error } = useQuery({
    queryKey: ['certificate', kind, id],
    queryFn: async () => (await api.get(endpoint(id))).data,
    retry: false,
  })

  // The browser uses the page title as the default PDF file name.
  useEffect(() => {
    if (!certificate) return
    const previous = document.title
    document.title = `Certificate - ${certificate.course_title} - ${certificate.employee_name}`
    return () => { document.title = previous }
  }, [certificate])

  if (isLoading) {
    return <div className="flex min-h-screen items-center justify-center bg-slate-100 text-sm text-slate-500" aria-busy="true">Loading certificate...</div>
  }

  if (error || !certificate) {
    const status = error?.response?.status
    return (
      <div className="flex min-h-screen items-center justify-center bg-slate-100 p-6">
        <div className="w-full max-w-md rounded-xl border border-slate-200 bg-white p-8 text-center shadow-sm">
          <i className="fa-solid fa-award text-3xl text-slate-300" aria-hidden="true" />
          <h1 className="mt-3 text-lg font-semibold text-slate-900">{status === 404 ? 'No certificate yet' : 'Certificate unavailable'}</h1>
          <p className="mt-1 text-sm text-slate-500">
            {status === 404
              ? notYet
              : error?.response?.data?.message || 'This certificate could not be loaded. Please try again.'}
          </p>
          <Link to={back} className="mt-5 inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">
            <i className="fa-solid fa-arrow-left" aria-hidden="true" />{backLabel}
          </Link>
        </div>
      </div>
    )
  }

  const completedOn = new Date(certificate.completed_at).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })
  const duration = formatDuration(certificate.duration_minutes)
  const details = [
    certificate.course_category,
    certificate.proficiency_level && `${proficiencyLabel(certificate.proficiency_level)} level (${certificate.proficiency_level} of 5)`,
    certificate.trainer && `Conducted by ${certificate.trainer}`,
    certificate.location,
    duration && (kind === 'course' ? `${duration} of learning` : duration),
  ].filter(Boolean).join(' · ')

  return (
    <div className="min-h-screen bg-slate-100 p-4 sm:p-8 print:bg-white print:p-0">
      <style>{printStyles}</style>

      <div className="mx-auto mb-4 flex max-w-[1123px] flex-wrap items-center justify-between gap-3 print:hidden">
        <Link to={back} className="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-slate-900">
          <i className="fa-solid fa-arrow-left" aria-hidden="true" />{backLabel}
        </Link>
        <button type="button" onClick={() => window.print()} className="inline-flex items-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800">
          <i className="fa-solid fa-print" aria-hidden="true" />Print / Save as PDF
        </button>
      </div>

      <article
        aria-label={`Certificate ${subtitle.toLowerCase()} for ${certificate.employee_name}`}
        className="certificate-sheet relative mx-auto aspect-[297/210] w-full max-w-[1123px] overflow-hidden bg-white shadow-xl"
        style={{ containerType: 'inline-size' }}
      >
        {/* Frame: a heavy navy rule with a fine red rule inside it. */}
        <div className="absolute inset-[2.2cqw]" style={{ border: `0.45cqw solid ${NAVY}` }} />
        <div className="absolute inset-[3.1cqw]" style={{ border: `0.1cqw solid ${RED}` }} />

        <div className="relative flex h-full flex-col items-center px-[9cqw] pb-[5.2cqw] pt-[5.6cqw] text-center">
          <img src="/logo.png" alt="Archon Nell Incorporated" className="h-[10cqw] w-auto" />

          <h1 className="mt-[2.2cqw] font-serif text-[4.4cqw] font-bold uppercase leading-none tracking-[0.18em]" style={{ color: NAVY }}>Certificate</h1>
          <p className="mt-[0.9cqw] text-[1.35cqw] font-semibold uppercase tracking-[0.5em]" style={{ color: RED }}>{subtitle}</p>

          <p className="mt-[2.6cqw] text-[1.3cqw] text-slate-500">This certificate is proudly presented to</p>
          <p className="mt-[1cqw] font-serif text-[4cqw] font-semibold leading-tight" style={{ color: NAVY }}>{certificate.employee_name}</p>
          <div className="mt-[0.8cqw] h-[0.14cqw] w-[30cqw]" style={{ backgroundColor: RED }} />

          <p className="mt-[1.8cqw] text-[1.3cqw] text-slate-500">{phrase}</p>
          <p className="mt-[0.7cqw] text-[2.4cqw] font-bold leading-tight text-slate-900">{certificate.course_title}</p>
          {details && <p className="mt-[0.6cqw] text-[1.15cqw] text-slate-500">{details}</p>}
          {certificate.level_criteria?.criteria && (
            <p className="mt-[0.7cqw] max-w-[68cqw] text-[1.05cqw] leading-normal text-slate-500">
              <span className="font-semibold uppercase tracking-[0.2em] text-slate-400">Criteria met · </span>
              <span className="font-semibold text-slate-700">{certificate.level_criteria.label}:</span>{' '}
              {certificate.level_criteria.criteria}
            </p>
          )}

          <div className="mt-auto grid w-full grid-cols-3 items-end gap-[3cqw]">
            <div>
              <p className="text-[1.45cqw] font-semibold text-slate-900">{completedOn}</p>
              <div className="mx-auto mt-[0.5cqw] h-[0.1cqw] w-full bg-slate-400" />
              <p className="mt-[0.5cqw] text-[1cqw] uppercase tracking-[0.2em] text-slate-500">{dateLabel}</p>
            </div>
            <div className="flex flex-col items-center">
              <span className="flex h-[7cqw] w-[7cqw] items-center justify-center rounded-full text-[3.2cqw] text-white" style={{ backgroundColor: NAVY, boxShadow: `0 0 0 0.35cqw #fff, 0 0 0 0.5cqw ${RED}` }}>
                <i className="fa-solid fa-award" aria-hidden="true" />
              </span>
            </div>
            <div>
              <p className="text-[1.45cqw] font-semibold text-slate-900">Archon Nell Incorporated</p>
              <div className="mx-auto mt-[0.5cqw] h-[0.1cqw] w-full bg-slate-400" />
              <p className="mt-[0.5cqw] text-[1cqw] uppercase tracking-[0.2em] text-slate-500">Learning &amp; Development</p>
            </div>
          </div>

          <p className="mt-[1.4cqw] text-[0.95cqw] tracking-[0.15em] text-slate-400">Certificate No. {certificate.certificate_number}</p>
        </div>
      </article>
    </div>
  )
}
