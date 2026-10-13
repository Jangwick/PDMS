import { useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import ArchiveTabs from '../components/ui/ArchiveTabs'
import Pagination from '../components/ui/Pagination'
import CourseCard from '../components/learning/CourseCard'
import EnrollmentCard from '../components/learning/EnrollmentCard'
import CourseProgress from '../components/learning/CourseProgress'
import CourseCertificates from '../components/learning/CourseCertificates'
import CourseForm from '../components/learning/CourseForm'
import ModuleForm from '../components/learning/ModuleForm'
import LessonForm from '../components/learning/LessonForm'
import EnrollmentForm from '../components/learning/EnrollmentForm'

import { useAuthStore } from '../store/authStore'
import { api } from '../lib/api'
import { courseCategories } from '../lib/learning'

function asList(value) {
  if (Array.isArray(value)) return value
  if (Array.isArray(value?.data)) return value.data
  if (Array.isArray(value?.data?.data)) return value.data.data
  return []
}

function apiError(error, fallback) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors) return Object.values(validationErrors).flat()[0]
  return error?.response?.data?.message || fallback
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

const initialCourseForm = {
  title: '',
  description: '',
  category: '',
  is_published: false,
  trainer_id: '',
  competency_id: '',
  start_date: '',
  end_date: '',
  session_start_time: '',
  session_end_time: '',
}

// files and links are the materials still to be saved with the module.
const initialModuleForm = {
  title: '',
  files: [],
  links: [],
}

const initialLessonForm = {
  title: '',
  content: '',
  video_url: '',
  order_index: 0,
  duration_minutes: '',
}

const initialEnrollmentForm = {
  employee_id: '',
  course_id: '',
}

export default function LearningManagement() {
  const queryClient = useQueryClient()
  const { user, roles } = useAuthStore()
  const canManage = roles.some((role) => ['Admin'].includes(typeof role === 'string' ? role : role?.name))
  const [searchParams, setSearchParams] = useSearchParams()

  // Deep link (a locked exam's "Finish X first" chip): /learning?course=ID
  // for a non-admin means "go take the course", so it opens their enrollment's
  // progress view — enrolling them first if they are not enrolled yet.
  // Admins keep the course card's catalog modal (handled in CourseCard).
  useEffect(() => {
    const courseId = Number(searchParams.get('course'))
    if (!courseId || canManage) return
    searchParams.delete('course')
    setSearchParams(searchParams, { replace: true })

    const openProgress = async () => {
      try {
        const { data } = await api.get(`/learning/enrollments?course_id=${courseId}&per_page=1`)
        let enrollment = asList(data)[0]
        if (!enrollment) {
          enrollment = (await api.post('/learning/enroll', { course_id: courseId })).data
          refreshEnrollments()
        }
        setActiveTab('enrollments')
        setOpenEnrollment(enrollment)
      } catch {
        showNotice('Could not open that course. Please try again.', 'error')
      }
    }
    openProgress()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams, canManage])

  const [activeTab, setActiveTab] = useState('courses')

  const [coursePage, setCoursePage] = useState(1)
  const [courseSearchInput, setCourseSearchInput] = useState('')
  const [courseSearch, setCourseSearch] = useState('')
  const [courseCategory, setCourseCategory] = useState('')
  const [coursePublished, setCoursePublished] = useState('')

  const [enrollmentPage, setEnrollmentPage] = useState(1)
  const [enrollmentSearchInput, setEnrollmentSearchInput] = useState('')
  const [enrollmentSearch, setEnrollmentSearch] = useState('')
  const [enrollmentEmployeeId, setEnrollmentEmployeeId] = useState('')
  const [enrollmentCourseId, setEnrollmentCourseId] = useState('')
  const [enrollmentStatus, setEnrollmentStatus] = useState('')

  const [courseModal, setCourseModal] = useState(false)
  const [moduleModal, setModuleModal] = useState(false)
  const [lessonModal, setLessonModal] = useState(false)
  const [enrollmentModal, setEnrollmentModal] = useState(false)
  const [openEnrollment, setOpenEnrollment] = useState(null)
  const [certificateCourse, setCertificateCourse] = useState(null)


  const [editingCourseId, setEditingCourseId] = useState(null)
  const [editingModuleId, setEditingModuleId] = useState(null)
  const [editingLessonId, setEditingLessonId] = useState(null)
  const [selectedCourseId, setSelectedCourseId] = useState(null)
  const [selectedModuleId, setSelectedModuleId] = useState(null)

  const [courseForm, setCourseForm] = useState(initialCourseForm)
  const [moduleForm, setModuleForm] = useState(initialModuleForm)
  // The saved materials of the module being edited.
  const [moduleMaterials, setModuleMaterials] = useState([])
  const [lessonForm, setLessonForm] = useState(initialLessonForm)
  const [enrollmentForm, setEnrollmentForm] = useState(initialEnrollmentForm)

  const [courseError, setCourseError] = useState('')
  const [moduleError, setModuleError] = useState('')
  const [lessonError, setLessonError] = useState('')
  const [enrollmentError, setEnrollmentError] = useState('')

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [restoreTarget, setRestoreTarget] = useState(null)
  const [notice, setNotice] = useState(null)
  const [courseArchived, setCourseArchived] = useState('0')
  const [enrollmentArchived, setEnrollmentArchived] = useState('0')

  useEffect(() => {
    const timeout = setTimeout(() => { setCourseSearch(courseSearchInput.trim()); setCoursePage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [courseSearchInput])

  useEffect(() => { setCoursePage(1) }, [courseCategory, coursePublished])

  useEffect(() => {
    const timeout = setTimeout(() => { setEnrollmentSearch(enrollmentSearchInput.trim()); setEnrollmentPage(1) }, 350)
    return () => clearTimeout(timeout)
  }, [enrollmentSearchInput])

  useEffect(() => { setEnrollmentPage(1) }, [enrollmentEmployeeId, enrollmentCourseId, enrollmentStatus])

  const courseParams = useMemo(() => {
    const query = new URLSearchParams({ page: String(coursePage), archived: courseArchived })
    if (courseSearch) query.set('search', courseSearch)
    if (courseCategory) query.set('category', courseCategory)
    if (coursePublished !== '') query.set('is_published', coursePublished)
    return query.toString()
  }, [coursePage, courseSearch, courseCategory, coursePublished, courseArchived])

  const enrollmentParams = useMemo(() => {
    const query = new URLSearchParams({ page: String(enrollmentPage), archived: enrollmentArchived })
    if (enrollmentSearch) query.set('search', enrollmentSearch)
    if (enrollmentEmployeeId) query.set('employee_id', enrollmentEmployeeId)
    if (enrollmentCourseId) query.set('course_id', enrollmentCourseId)
    if (enrollmentStatus) query.set('status', enrollmentStatus)
    return query.toString()
  }, [enrollmentPage, enrollmentSearch, enrollmentEmployeeId, enrollmentCourseId, enrollmentStatus, enrollmentArchived])

  const {
    data: courses,
    isLoading: coursesLoading,
    isFetching: coursesFetching,
    isError: coursesError,
    error: coursesErrorObj,
    refetch: refetchCourses,
  } = useQuery({
    queryKey: ['learning-courses', coursePage, courseSearch, courseCategory, { is_published: coursePublished }, courseArchived],
    queryFn: async () => (await api.get(`/courses?${courseParams}`)).data,
    placeholderData: keepPreviousData,
  })

  const {
    data: enrollments,
    isLoading: enrollmentsLoading,
    isFetching: enrollmentsFetching,
    isError: enrollmentsError,
    error: enrollmentsErrorObj,
    refetch: refetchEnrollments,
  } = useQuery({
    queryKey: ['learning-enrollments', enrollmentPage, enrollmentSearch, { employee_id: enrollmentEmployeeId, course_id: enrollmentCourseId, status: enrollmentStatus }, enrollmentArchived],
    queryFn: async () => (await api.get(`/learning/enrollments?${enrollmentParams}`)).data,
    placeholderData: keepPreviousData,
    enabled: activeTab === 'enrollments',
  })

  const { data: employeeSelect } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => (await api.get('/employees?per_page=100')).data,
  })

  // Active trainer accounts feed the course's "Trainer (account)" select — Admin only.
  const { data: trainerSelect } = useQuery({
    queryKey: ['trainer-options'],
    queryFn: async () => (await api.get('/trainers?archived=0&per_page=100')).data,
    enabled: canManage,
  })

  // Active competencies feed the course's "Develops competency" select — what
  // review recommendations match on before falling back to keyword search.
  const { data: competencySelect } = useQuery({
    queryKey: ['competency-options'],
    queryFn: async () => (await api.get('/competencies?archived=0&per_page=100')).data,
    enabled: canManage,
  })

  const employeeList = asList(employeeSelect)
  const trainerOptions = asList(trainerSelect).map((profile) => ({
    id: profile.user_id ?? profile.user?.id,
    name: profile.user?.name || 'Trainer',
  }))
  const competencyOptions = asList(competencySelect)
  // An Admin manages everything; the assigned trainer manages a course's own
  // modules, lessons, materials, session attendance and exams — not the course record.
  const canEditContent = (course) => canManage || course.trainer_id === user?.id
  const courseList = asList(courses)
  const enrollmentList = asList(enrollments)

  const courseSummary = courses?.summary || {}
  const enrollmentSummary = enrollments?.summary || {}

  const showNotice = (message, type = 'success') => {
    setNotice({ message, type })
    setTimeout(() => setNotice(null), 4000)
  }

  const refreshCourses = () => queryClient.invalidateQueries({ queryKey: ['learning-courses'] })
  const refreshEnrollments = () => queryClient.invalidateQueries({ queryKey: ['learning-enrollments'] })
  const refreshAll = () => { refreshCourses(); refreshEnrollments() }

  const resetCourseForm = () => {
    setCourseForm(initialCourseForm)
    setCourseError('')
    setEditingCourseId(null)
    setCourseModal(false)
  }

  const resetModuleForm = () => {
    setModuleForm(initialModuleForm)
    setModuleMaterials([])
    setModuleError('')
    setEditingModuleId(null)
    setSelectedCourseId(null)
    setModuleModal(false)
  }

  const resetLessonForm = () => {
    setLessonForm(initialLessonForm)
    setLessonError('')
    setEditingLessonId(null)
    setSelectedCourseId(null)
    setSelectedModuleId(null)
    setLessonModal(false)
  }

  const resetEnrollmentForm = () => {
    setEnrollmentForm(initialEnrollmentForm)
    setEnrollmentError('')
    setEnrollmentModal(false)
  }

  const createCourse = useMutation({
    mutationFn: (payload) => api.post('/courses', payload),
    onSuccess: () => { refreshAll(); resetCourseForm(); showNotice('Course created successfully.') },
    onError: (err) => setCourseError(apiError(err, 'Failed to create course.')),
  })

  const updateCourse = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/courses/${id}`, payload),
    onSuccess: () => { refreshAll(); resetCourseForm(); showNotice('Course updated successfully.') },
    onError: (err) => setCourseError(apiError(err, 'Failed to update course.')),
  })

  const archiveCourse = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/courses/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Course archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive course.'), 'error'),
  })

  const restoreCourse = useMutation({
    mutationFn: (id) => api.post(`/courses/${id}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Course restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore course.'), 'error'),
  })

  // Uploads one at a time and takes each off the form once it is saved, so a retry after a
  // failure only sends what is still missing.
  const saveMaterials = async (courseId, moduleId, files, links) => {
    const url = `/courses/${courseId}/modules/${moduleId}/materials`
    for (const file of files) {
      const body = new FormData()
      body.append('file', file)
      await api.post(url, body, { headers: { 'Content-Type': 'multipart/form-data' } })
      setModuleForm((current) => ({ ...current, files: current.files.filter((item) => item !== file) }))
    }
    for (const link of links) {
      await api.post(url, { url: link })
      setModuleForm((current) => ({ ...current, links: current.links.filter((item) => item !== link) }))
    }
  }

  const createModule = useMutation({
    mutationFn: async ({ courseId, payload, files, links }) => {
      const { data: module } = await api.post(`/courses/${courseId}/modules`, payload)
      // The module exists from here on: if an upload fails, saving again must update it, not create a second one.
      setEditingModuleId(module.id)
      await saveMaterials(courseId, module.id, files, links)
    },
    onSuccess: () => { refreshAll(); resetModuleForm(); showNotice('Module created successfully.') },
    onError: (err) => { refreshAll(); setModuleError(apiError(err, 'Failed to create module.')) },
  })

  const updateModule = useMutation({
    mutationFn: async ({ courseId, moduleId, payload, files, links }) => {
      await api.put(`/courses/${courseId}/modules/${moduleId}`, payload)
      await saveMaterials(courseId, moduleId, files, links)
    },
    onSuccess: () => { refreshAll(); resetModuleForm(); showNotice('Module updated successfully.') },
    onError: (err) => { refreshAll(); setModuleError(apiError(err, 'Failed to update module.')) },
  })

  const removeMaterial = useMutation({
    mutationFn: (material) => api.post(`/courses/${selectedCourseId}/modules/${material.course_module_id}/materials/${material.id}/archive`),
    onSuccess: (_, material) => { refreshAll(); setModuleMaterials((current) => current.filter((item) => item.id !== material.id)) },
    onError: (err) => setModuleError(apiError(err, 'Could not archive the material.')),
  })

  const restoreMaterial = useMutation({
    mutationFn: (material) => api.post(`/courses/${selectedCourseId}/modules/${material.course_module_id}/materials/${material.id}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Material restored.') },
    onError: (err) => setModuleError(apiError(err, 'Could not restore the material.')),
  })

  const archiveModule = useMutation({
    mutationFn: ({ courseId, moduleId, reason }) => api.post(`/courses/${courseId}/modules/${moduleId}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Module archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive module.'), 'error'),
  })

  const restoreModule = useMutation({
    mutationFn: ({ courseId, moduleId }) => api.post(`/courses/${courseId}/modules/${moduleId}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Module restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore module.'), 'error'),
  })

  const createLesson = useMutation({
    mutationFn: ({ courseId, moduleId, payload }) => api.post(`/courses/${courseId}/modules/${moduleId}/lessons`, payload),
    onSuccess: () => { refreshAll(); resetLessonForm(); showNotice('Lesson created successfully.') },
    onError: (err) => setLessonError(apiError(err, 'Failed to create lesson.')),
  })

  const updateLesson = useMutation({
    mutationFn: ({ courseId, moduleId, lessonId, payload }) => api.put(`/courses/${courseId}/modules/${moduleId}/lessons/${lessonId}`, payload),
    onSuccess: () => { refreshAll(); resetLessonForm(); showNotice('Lesson updated successfully.') },
    onError: (err) => setLessonError(apiError(err, 'Failed to update lesson.')),
  })

  const archiveLesson = useMutation({
    mutationFn: ({ courseId, moduleId, lessonId, reason }) => api.post(`/courses/${courseId}/modules/${moduleId}/lessons/${lessonId}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Lesson archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive lesson.'), 'error'),
  })

  const restoreLesson = useMutation({
    mutationFn: ({ courseId, moduleId, lessonId }) => api.post(`/courses/${courseId}/modules/${moduleId}/lessons/${lessonId}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Lesson restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore lesson.'), 'error'),
  })

  const createEnrollment = useMutation({
    mutationFn: (payload) => api.post('/learning/enroll', payload),
    onSuccess: () => { refreshAll(); resetEnrollmentForm(); showNotice('Enrollment created successfully.') },
    onError: (err) => setEnrollmentError(apiError(err, 'Failed to enroll employee.')),
  })

  const archiveEnrollment = useMutation({
    mutationFn: ({ id, reason }) => api.post(`/learning/enrollments/${id}/archive`, reason ? { reason } : {}),
    onSuccess: () => { refreshAll(); showNotice('Enrollment archived. You can restore it from the Archived view.') },
    onError: (err) => showNotice(apiError(err, 'Failed to archive enrollment.'), 'error'),
  })

  const restoreEnrollment = useMutation({
    mutationFn: (id) => api.post(`/learning/enrollments/${id}/restore`),
    onSuccess: () => { refreshAll(); showNotice('Enrollment restored.') },
    onError: (err) => showNotice(apiError(err, 'Failed to restore enrollment.'), 'error'),
  })

  const startCourseEdit = (course) => {
    setCourseForm({
      title: course.title,
      description: course.description || '',
      category: course.category || '',
      is_published: course.is_published,
      trainer_id: course.trainer_id || '',
      competency_id: course.competency_id || '',
      start_date: course.start_date || '',
      end_date: course.end_date || '',
      // The server stores HH:MM:SS; the time input works in HH:MM.
      session_start_time: (course.session_start_time || '').slice(0, 5),
      session_end_time: (course.session_end_time || '').slice(0, 5),
    })
    setEditingCourseId(course.id)
    setCourseError('')
    setCourseModal(true)
  }

  const startModuleEdit = (course, module) => {
    setModuleForm({ ...initialModuleForm, title: module.title })
    setModuleMaterials(module.materials || [])
    setEditingModuleId(module.id)
    setSelectedCourseId(course.id)
    setModuleError('')
    setModuleModal(true)
  }

  const startLessonEdit = (course, module, lesson) => {
    setLessonForm({
      title: lesson.title,
      content: lesson.content || '',
      video_url: lesson.video_url || '',
      order_index: lesson.order_index,
      duration_minutes: lesson.duration_minutes || '',
    })
    setEditingLessonId(lesson.id)
    setSelectedCourseId(course.id)
    setSelectedModuleId(module.id)
    setLessonError('')
    setLessonModal(true)
  }

  const submitCourse = (event) => {
    event.preventDefault()
    setCourseError('')
    const payload = {
      ...courseForm,
      trainer_id: courseForm.trainer_id ? Number(courseForm.trainer_id) : null,
      competency_id: courseForm.competency_id ? Number(courseForm.competency_id) : null,
      // No duration here: the server takes it from the daily session times.
      start_date: courseForm.start_date || null,
      end_date: courseForm.end_date || null,
      session_start_time: courseForm.session_start_time || null,
      session_end_time: courseForm.session_end_time || null,
    }
    if (editingCourseId) updateCourse.mutate({ id: editingCourseId, payload })
    else createCourse.mutate(payload)
  }

  const submitModule = (event) => {
    event.preventDefault()
    setModuleError('')
    const { files, links } = moduleForm
    const payload = { title: moduleForm.title }
    if (editingModuleId) updateModule.mutate({ courseId: selectedCourseId, moduleId: editingModuleId, payload, files, links })
    else createModule.mutate({ courseId: selectedCourseId, payload, files, links })
  }

  const submitLesson = (event) => {
    event.preventDefault()
    setLessonError('')
    const payload = {
      ...lessonForm,
      order_index: Number(lessonForm.order_index) || 0,
      duration_minutes: lessonForm.duration_minutes ? Number(lessonForm.duration_minutes) : 0,
    }
    if (editingLessonId) updateLesson.mutate({ courseId: selectedCourseId, moduleId: selectedModuleId, lessonId: editingLessonId, payload })
    else createLesson.mutate({ courseId: selectedCourseId, moduleId: selectedModuleId, payload })
  }

  const submitEnrollment = (event) => {
    event.preventDefault()
    setEnrollmentError('')
    createEnrollment.mutate({
      employee_id: Number(enrollmentForm.employee_id),
      course_id: Number(enrollmentForm.course_id),
    })
  }

  const handleAddModule = (course) => {
    resetModuleForm()
    setSelectedCourseId(course.id)
    setModuleModal(true)
  }

  const handleAddLesson = (course, module) => {
    resetLessonForm()
    setSelectedCourseId(course.id)
    setSelectedModuleId(module.id)
    setLessonModal(true)
  }

  const handleDeleteCourse = (course) => setDeleteTarget({ type: 'course', id: course.id, name: course.title })
  const handleDeleteModule = (course, module) => setDeleteTarget({ type: 'module', courseId: course.id, id: module.id, name: module.title })
  const handleDeleteLesson = (course, module, lesson) => setDeleteTarget({ type: 'lesson', courseId: course.id, moduleId: module.id, id: lesson.id, name: lesson.title })
  const handleDeleteEnrollment = (enrollment) => setDeleteTarget({ type: 'enrollment', id: enrollment.id, name: enrollment.employee?.user?.name || 'this employee', course: enrollment.course?.title || 'this course' })

  const handleRestoreCourse = (course) => setRestoreTarget({ type: 'course', id: course.id, name: course.title })
  const handleRestoreModule = (course, module) => setRestoreTarget({ type: 'module', courseId: course.id, id: module.id, name: module.title })
  const handleRestoreLesson = (course, module, lesson) => setRestoreTarget({ type: 'lesson', courseId: course.id, moduleId: module.id, id: lesson.id, name: lesson.title })
  const handleRestoreEnrollment = (enrollment) => setRestoreTarget({ type: 'enrollment', id: enrollment.id, name: enrollment.employee?.user?.name || 'this employee', course: enrollment.course?.title || 'this course' })

  const confirmDelete = (reason) => {
    if (!deleteTarget) return
    switch (deleteTarget.type) {
      case 'course':
        archiveCourse.mutate({ id: deleteTarget.id, reason })
        break
      case 'module':
        archiveModule.mutate({ courseId: deleteTarget.courseId, moduleId: deleteTarget.id, reason })
        break
      case 'lesson':
        archiveLesson.mutate({ courseId: deleteTarget.courseId, moduleId: deleteTarget.moduleId, lessonId: deleteTarget.id, reason })
        break
      case 'enrollment':
        archiveEnrollment.mutate({ id: deleteTarget.id, reason })
        break
    }
    setDeleteTarget(null)
  }

  const confirmRestore = () => {
    if (!restoreTarget) return
    switch (restoreTarget.type) {
      case 'course':
        restoreCourse.mutate(restoreTarget.id)
        break
      case 'module':
        restoreModule.mutate({ courseId: restoreTarget.courseId, moduleId: restoreTarget.id })
        break
      case 'lesson':
        restoreLesson.mutate({ courseId: restoreTarget.courseId, moduleId: restoreTarget.moduleId, lessonId: restoreTarget.id })
        break
      case 'enrollment':
        restoreEnrollment.mutate(restoreTarget.id)
        break
    }
    setRestoreTarget(null)
  }

  const deleteDialogProps = () => {
    if (!deleteTarget) return {}
    if (deleteTarget.type === 'course') return { title: 'Archive Course', message: `Archive "${deleteTarget.name}"? You can restore it later from the Archived view.`, confirmLabel: 'Archive' }
    if (deleteTarget.type === 'module') return { title: 'Archive Module', message: `Archive "${deleteTarget.name}"? You can restore it later.`, confirmLabel: 'Archive' }
    if (deleteTarget.type === 'lesson') return { title: 'Archive Lesson', message: `Archive "${deleteTarget.name}"? You can restore it later.`, confirmLabel: 'Archive' }
    if (deleteTarget.type === 'enrollment') return { title: 'Archive Enrollment', message: `Archive the enrollment of ${deleteTarget.name} in "${deleteTarget.course}"? You can restore it later from the Archived view.`, confirmLabel: 'Archive' }
    return {}
  }

  const restoreDialogProps = () => {
    if (!restoreTarget) return {}
    if (restoreTarget.type === 'course') return { title: 'Restore Course', message: `Restore "${restoreTarget.name}"? It returns to the active list.` }
    if (restoreTarget.type === 'module') return { title: 'Restore Module', message: `Restore "${restoreTarget.name}"?` }
    if (restoreTarget.type === 'lesson') return { title: 'Restore Lesson', message: `Restore "${restoreTarget.name}"?` }
    if (restoreTarget.type === 'enrollment') return { title: 'Restore Enrollment', message: `Restore the enrollment of ${restoreTarget.name} in "${restoreTarget.course}"?` }
    return {}
  }

  const clearCourseFilters = () => {
    setCourseSearchInput('')
    setCourseSearch('')
    setCourseCategory('')
    setCoursePublished('')
    setCoursePage(1)
  }

  const clearEnrollmentFilters = () => {
    setEnrollmentSearchInput('')
    setEnrollmentSearch('')
    setEnrollmentEmployeeId('')
    setEnrollmentCourseId('')
    setEnrollmentStatus('')
    setEnrollmentPage(1)
  }

  const courseSummaryCards = [
    { label: 'Total courses', value: courseSummary.total ?? 0, icon: 'fa-book-open', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Published', value: courseSummary.published ?? 0, icon: 'fa-globe', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Drafts', value: courseSummary.drafts ?? 0, icon: 'fa-file-pen', tone: 'bg-slate-50 text-slate-600' },
    { label: 'Modules', value: courseSummary.modules ?? 0, icon: 'fa-cubes', tone: 'bg-blue-50 text-blue-700' },
  ]

  const enrollmentSummaryCards = [
    { label: 'Total enrollments', value: enrollmentSummary.total ?? 0, icon: 'fa-user-graduate', tone: 'bg-slate-100 text-slate-700' },
    { label: 'Enrolled', value: enrollmentSummary.enrolled ?? 0, icon: 'fa-user-plus', tone: 'bg-blue-50 text-blue-700' },
    { label: 'In Progress', value: enrollmentSummary.in_progress ?? 0, icon: 'fa-spinner', tone: 'bg-amber-50 text-amber-700' },
    { label: 'Completed', value: enrollmentSummary.completed ?? 0, icon: 'fa-circle-check', tone: 'bg-emerald-50 text-emerald-700' },
    { label: 'Dropped', value: enrollmentSummary.dropped ?? 0, icon: 'fa-user-xmark', tone: 'bg-red-50 text-red-700' },
  ]

  const courseOptions = courseList

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Development</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{canManage ? 'Learning Management' : 'Learning Materials'}</h1>
            <p className="mt-1 text-sm text-slate-500">{canManage ? 'Manage courses, modules, lessons, and employee enrollments.' : 'Browse your courses and track your progress.'}</p>
          </div>
          {canManage && (
            <button
              type="button"
              onClick={() => {
                if (activeTab === 'courses') { resetCourseForm(); setCourseModal(true) }
                else { resetEnrollmentForm(); setEnrollmentModal(true) }
              }}
              className="inline-flex items-center justify-center gap-2 rounded-lg bg-brand-dark px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-400"
            >
              <i className="fa-solid fa-plus" aria-hidden="true" />
              {activeTab === 'courses' ? 'Create course' : 'Enroll employee'}
            </button>
          )}
        </header>

        {notice && (
          <div role="status" aria-live="polite" className={`flex items-center gap-2 rounded-lg border p-3 text-sm font-medium ${notice.type === 'error' ? 'border-red-200 bg-red-50 text-red-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700'}`}>
            <i className={`fa-solid ${notice.type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'}`} aria-hidden="true" />
            {notice.message}
          </div>
        )}

        <div className="flex items-center gap-4 border-b border-slate-200">
          {['courses', 'enrollments'].map((tab) => (
            <button
              key={tab}
              onClick={() => setActiveTab(tab)}
              className={`border-b-2 pb-2 text-sm font-semibold transition-colors ${
                activeTab === tab ? 'border-brand-blue text-brand-blue' : 'border-transparent text-slate-500 hover:text-slate-700'
              }`}
            >
              {tab === 'courses' ? 'Courses' : canManage ? 'Enrollments' : 'My courses'}
            </button>
          ))}
        </div>

        {activeTab === 'courses' && (
          <section aria-labelledby="course-list-heading">
            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Course summary">
              {courseSummaryCards.map((card) => (
                <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={coursesLoading} />
              ))}
            </div>

            <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
              <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
              <div>
                <h2 id="course-list-heading" className="text-base font-semibold text-slate-900">Course catalog</h2>
                <p className="mt-0.5 text-xs text-slate-500">{courses?.total ?? 0} matching courses</p>
              </div>
              <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_auto]">
                <label className="relative">
                  <span className="sr-only">Search courses</span>
                  <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                  <input
                    type="search"
                    value={courseSearchInput}
                    onChange={(event) => setCourseSearchInput(event.target.value)}
                    placeholder="Search courses"
                    className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                  />
                </label>
                <select
                  aria-label="Filter by category"
                  value={courseCategory}
                  onChange={(event) => setCourseCategory(event.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                >
                  <option value="">All categories</option>
                  {courseCategories.map((cat) => (
                    <option key={cat} value={cat}>
                      {cat}
                    </option>
                  ))}
                </select>
                <select
                  aria-label="Filter by status"
                  value={coursePublished}
                  onChange={(event) => setCoursePublished(event.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                >
                  <option value="">All statuses</option>
                  <option value="1">Published</option>
                  <option value="0">Draft</option>
                </select>
                <button
                  type="button"
                  onClick={clearCourseFilters}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                  Clear
                </button>
              </div>
              </div>
              <div className="mt-4 max-w-sm"><ArchiveTabs value={courseArchived} onChange={(value) => { setCourseArchived(value); setCoursePage(1) }} label="Course archive filter" /></div>
            </div>

            {coursesError ? (
              <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
                <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
                <h3 className="mt-3 font-semibold text-slate-900">Could not load courses</h3>
                <p className="mt-1 text-sm text-slate-500">{apiError(coursesErrorObj, 'Please try again.')}</p>
                <button type="button" onClick={refetchCourses} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
              </div>
            ) : coursesLoading ? (
              <div className="grid grid-cols-1 gap-4" aria-label="Loading courses">
                {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-40 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
              </div>
            ) : courseList.length === 0 ? (
              <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
                <i className="fa-solid fa-book-open text-3xl text-slate-300" aria-hidden="true" />
                <h3 className="mt-3 font-semibold text-slate-800">No courses found</h3>
                <p className="mt-1 text-sm text-slate-500">Create one or adjust the current filters.</p>
              </div>
            ) : (
              <div className="space-y-4">
                {courseList.map((course) => (
                  <CourseCard
                    key={course.id}
                    course={course}
                    canManage={canManage}
                    canEditContent={canEditContent(course)}
                    onCertificates={setCertificateCourse}
                    onEdit={startCourseEdit}
                    onDelete={handleDeleteCourse}
                    onRestore={handleRestoreCourse}
                    onAddModule={handleAddModule}
                    onEditModule={startModuleEdit}
                    onDeleteModule={handleDeleteModule}
                    onRestoreModule={handleRestoreModule}
                    onAddLesson={handleAddLesson}
                    onEditLesson={startLessonEdit}
                    onDeleteLesson={handleDeleteLesson}
                    onRestoreLesson={handleRestoreLesson}
                  />
                ))}
              </div>
            )}
            {coursesFetching && !coursesLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing courses...</p>}
            <div className="mt-4">
              <Pagination
                currentPage={courses?.current_page || 1}
                lastPage={courses?.last_page || 1}
                total={courses?.total || 0}
                from={courses?.from || 0}
                to={courses?.to || 0}
                onPageChange={setCoursePage}
              />
            </div>
          </section>
        )}

        {activeTab === 'enrollments' && (
          <section aria-labelledby="enrollment-list-heading">
            <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5" aria-label="Enrollment summary">
              {enrollmentSummaryCards.map((card) => (
                <SummaryCard key={card.label} label={card.label} value={card.value} icon={card.icon} tone={card.tone} loading={enrollmentsLoading} />
              ))}
            </div>

            <div className="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
              <div className="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
              <div>
                <h2 id="enrollment-list-heading" className="text-base font-semibold text-slate-900">Enrollments</h2>
                <p className="mt-0.5 text-xs text-slate-500">{enrollments?.total ?? 0} matching enrollments</p>
              </div>
              <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <label className="relative">
                  <span className="sr-only">Search enrollments</span>
                  <i className="fa-solid fa-magnifying-glass absolute left-3 top-3 text-xs text-slate-400" aria-hidden="true" />
                  <input
                    type="search"
                    value={enrollmentSearchInput}
                    onChange={(event) => setEnrollmentSearchInput(event.target.value)}
                    placeholder="Search enrollments"
                    className="w-full rounded-lg border border-slate-300 py-2.5 pl-9 pr-3 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100"
                  />
                </label>
                <select
                  aria-label="Filter by employee"
                  value={enrollmentEmployeeId}
                  onChange={(event) => setEnrollmentEmployeeId(event.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                >
                  <option value="">All employees</option>
                  {employeeList.map((emp) => (
                    <option key={emp.id} value={emp.id}>
                      {emp.user?.name}
                    </option>
                  ))}
                </select>
                <select
                  aria-label="Filter by course"
                  value={enrollmentCourseId}
                    onChange={(event) => setEnrollmentCourseId(event.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                >
                  <option value="">All courses</option>
                  {courseOptions.map((course) => (
                    <option key={course.id} value={course.id}>
                      {course.title}
                    </option>
                  ))}
                </select>
                <select
                  aria-label="Filter by enrollment status"
                  value={enrollmentStatus}
                  onChange={(event) => setEnrollmentStatus(event.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm"
                >
                  <option value="">All statuses</option>
                  <option value="enrolled">Enrolled</option>
                  <option value="in_progress">In Progress</option>
                  <option value="completed">Completed</option>
                  <option value="dropped">Dropped</option>
                </select>
              </div>
              <button
                type="button"
                onClick={clearEnrollmentFilters}
                className="rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
              >
                Clear
              </button>
              </div>
              <div className="mt-4 max-w-sm"><ArchiveTabs value={enrollmentArchived} onChange={(value) => { setEnrollmentArchived(value); setEnrollmentPage(1) }} label="Enrollment archive filter" /></div>
            </div>

            {enrollmentsError ? (
              <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
                <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
                <h3 className="mt-3 font-semibold text-slate-900">Could not load enrollments</h3>
                <p className="mt-1 text-sm text-slate-500">{apiError(enrollmentsErrorObj, 'Please try again.')}</p>
                <button type="button" onClick={refetchEnrollments} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">Try again</button>
              </div>
            ) : enrollmentsLoading ? (
              <div className="grid grid-cols-1 gap-4" aria-label="Loading enrollments">
                {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-24 animate-pulse rounded-xl border border-slate-200 bg-white" />)}
              </div>
            ) : enrollmentList.length === 0 ? (
              <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
                <i className="fa-solid fa-user-graduate text-3xl text-slate-300" aria-hidden="true" />
                <h3 className="mt-3 font-semibold text-slate-800">No enrollments found</h3>
                <p className="mt-1 text-sm text-slate-500">{canManage ? 'Enroll an employee or adjust the filters.' : 'Enroll in a course or adjust the filters.'}</p>
              </div>
            ) : (
              <div className="space-y-3">
                {enrollmentList.map((enrollment) => (
                  <EnrollmentCard key={enrollment.id} enrollment={enrollment} canManage={canManage} onOpen={setOpenEnrollment} onCertificates={setCertificateCourse} onRemove={handleDeleteEnrollment} onRestore={handleRestoreEnrollment} />
                ))}
              </div>
            )}
            {enrollmentsFetching && !enrollmentsLoading && <p className="mt-3 text-xs font-medium text-slate-400">Refreshing enrollments...</p>}
            <div className="mt-4">
              <Pagination
                currentPage={enrollments?.current_page || 1}
                lastPage={enrollments?.last_page || 1}
                total={enrollments?.total || 0}
                from={enrollments?.from || 0}
                to={enrollments?.to || 0}
                onPageChange={setEnrollmentPage}
              />
            </div>
          </section>
        )}
      </div>

      <Modal isOpen={courseModal} onClose={resetCourseForm} title={editingCourseId ? 'Edit course' : 'Create course'}>
        <CourseForm
          form={courseForm}
          setForm={setCourseForm}
          formError={courseError}
          editingId={editingCourseId}
          isPending={createCourse.isPending || updateCourse.isPending}
          onSubmit={submitCourse}
          onCancel={resetCourseForm}
          trainerOptions={canManage ? trainerOptions : null}
          competencyOptions={canManage ? competencyOptions : null}
        />
      </Modal>

      <Modal isOpen={moduleModal} onClose={resetModuleForm} title={editingModuleId ? 'Edit module' : 'Create module'}>
        <ModuleForm
          form={moduleForm}
          setForm={setModuleForm}
          formError={moduleError}
          editingId={editingModuleId}
          isPending={createModule.isPending || updateModule.isPending}
          onSubmit={submitModule}
          onCancel={resetModuleForm}
          materials={moduleMaterials}
          onRemoveMaterial={(material) => removeMaterial.mutate(material)}
          removingMaterialId={removeMaterial.isPending ? removeMaterial.variables?.id : null}
          onRestoreMaterial={(material) => restoreMaterial.mutate(material)}
          restoringMaterialId={restoreMaterial.isPending ? restoreMaterial.variables?.id : null}
        />
      </Modal>

      <Modal isOpen={lessonModal} onClose={resetLessonForm} title={editingLessonId ? 'Edit lesson' : 'Create lesson'}>
        <LessonForm
          form={lessonForm}
          setForm={setLessonForm}
          formError={lessonError}
          editingId={editingLessonId}
          isPending={createLesson.isPending || updateLesson.isPending}
          onSubmit={submitLesson}
          onCancel={resetLessonForm}
        />
      </Modal>

      <Modal isOpen={!!certificateCourse} onClose={() => setCertificateCourse(null)} title={`${certificateCourse?.title || 'Course'}: enrolled employees`}>
        {certificateCourse && <CourseCertificates courseId={certificateCourse.id} />}
      </Modal>

      <Modal isOpen={!!openEnrollment} onClose={() => setOpenEnrollment(null)} title={openEnrollment?.course?.title || 'Course'}>
        {openEnrollment && (
          <CourseProgress enrollmentId={openEnrollment.id} />
        )}
      </Modal>

      <Modal isOpen={enrollmentModal} onClose={resetEnrollmentForm} title="Enroll employee">
        <EnrollmentForm
          form={enrollmentForm}
          setForm={setEnrollmentForm}
          formError={enrollmentError}
          isPending={createEnrollment.isPending}
          employees={employeeList}
          courses={courseOptions}
          onSubmit={submitEnrollment}
          onCancel={resetEnrollmentForm}
        />
      </Modal>

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={confirmDelete}
        variant="warning"
        showReason
        {...deleteDialogProps()}
      />

      <ConfirmDialog
        isOpen={!!restoreTarget}
        onClose={() => setRestoreTarget(null)}
        onConfirm={confirmRestore}
        confirmLabel="Restore"
        variant="primary"
        {...restoreDialogProps()}
      />
    </MainLayout>
  )
}
