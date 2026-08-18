import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import CourseForm from '../components/learning/CourseForm'
import ModuleForm from '../components/learning/ModuleForm'
import LessonForm from '../components/learning/LessonForm'
import EnrollmentForm from '../components/learning/EnrollmentForm'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Pagination from '../components/ui/Pagination'
import { api } from '../lib/api'

const initialCourseForm = {
  title: '',
  description: '',
  category: '',
  duration_minutes: '',
  is_published: false,
}

const initialModuleForm = {
  title: '',
  order_index: 0,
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

const enrollmentStatusColors = {
  enrolled: 'bg-blue-50 text-brand-blue',
  in_progress: 'bg-amber-50 text-amber-600',
  completed: 'bg-emerald-50 text-emerald-600',
  dropped: 'bg-red-50 text-brand-red',
}

export default function LearningManagement() {
  const queryClient = useQueryClient()
  const [activeTab, setActiveTab] = useState('courses')
  const [courseModal, setCourseModal] = useState(false)
  const [moduleModal, setModuleModal] = useState(false)
  const [lessonModal, setLessonModal] = useState(false)
  const [enrollmentModal, setEnrollmentModal] = useState(false)
  const [editingCourseId, setEditingCourseId] = useState(null)
  const [editingModuleId, setEditingModuleId] = useState(null)
  const [editingLessonId, setEditingLessonId] = useState(null)
  const [selectedCourseId, setSelectedCourseId] = useState(null)
  const [selectedModuleId, setSelectedModuleId] = useState(null)
  const [courseForm, setCourseForm] = useState(initialCourseForm)
  const [moduleForm, setModuleForm] = useState(initialModuleForm)
  const [lessonForm, setLessonForm] = useState(initialLessonForm)
  const [enrollmentForm, setEnrollmentForm] = useState(initialEnrollmentForm)
  const [courseError, setCourseError] = useState('')
  const [moduleError, setModuleError] = useState('')
  const [lessonError, setLessonError] = useState('')
  const [enrollmentError, setEnrollmentError] = useState('')
  const [expandedCourse, setExpandedCourse] = useState(null)
  const [expandedModule, setExpandedModule] = useState(null)
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [page, setPage] = useState(1)

  // Queries
  const { data: combined, isLoading: coursesLoading } = useQuery({
    queryKey: ['learning-data', page],
    queryFn: async () => {
      const { data } = await api.get(`/combined/learning-data?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const courses = combined?.courses
  const enrollments = combined?.enrollments
  const employees = combined?.employees

  // Course mutations
  const createCourse = useMutation({
    mutationFn: (payload) => api.post('/courses', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetCourseForm()
    },
    onError: (err) => setCourseError(err?.response?.data?.message || 'Failed to create course.'),
  })

  const updateCourse = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/courses/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetCourseForm()
    },
    onError: (err) => setCourseError(err?.response?.data?.message || 'Failed to update course.'),
  })

  const deleteCourse = useMutation({
    mutationFn: (id) => api.delete(`/courses/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['learning-data'] }),
  })

  // Module mutations
  const createModule = useMutation({
    mutationFn: ({ courseId, payload }) => api.post(`/courses/${courseId}/modules`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetModuleForm()
    },
    onError: (err) => setModuleError(err?.response?.data?.message || 'Failed to create module.'),
  })

  const updateModule = useMutation({
    mutationFn: ({ courseId, moduleId, payload }) =>
      api.put(`/courses/${courseId}/modules/${moduleId}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetModuleForm()
    },
    onError: (err) => setModuleError(err?.response?.data?.message || 'Failed to update module.'),
  })

  const deleteModule = useMutation({
    mutationFn: ({ courseId, moduleId }) =>
      api.delete(`/courses/${courseId}/modules/${moduleId}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['learning-data'] }),
  })

  // Lesson mutations
  const createLesson = useMutation({
    mutationFn: ({ courseId, moduleId, payload }) =>
      api.post(`/courses/${courseId}/modules/${moduleId}/lessons`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetLessonForm()
    },
    onError: (err) => setLessonError(err?.response?.data?.message || 'Failed to create lesson.'),
  })

  const updateLesson = useMutation({
    mutationFn: ({ courseId, moduleId, lessonId, payload }) =>
      api.put(`/courses/${courseId}/modules/${moduleId}/lessons/${lessonId}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetLessonForm()
    },
    onError: (err) => setLessonError(err?.response?.data?.message || 'Failed to update lesson.'),
  })

  const deleteLesson = useMutation({
    mutationFn: ({ courseId, moduleId, lessonId }) =>
      api.delete(`/courses/${courseId}/modules/${moduleId}/lessons/${lessonId}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['learning-data'] }),
  })

  // Enrollment mutations
  const createEnrollment = useMutation({
    mutationFn: (payload) => api.post('/learning/enroll', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['learning-data'] })
      resetEnrollmentForm()
    },
    onError: (err) =>
      setEnrollmentError(err?.response?.data?.message || 'Failed to enroll employee.'),
  })

  const deleteEnrollment = useMutation({
    mutationFn: (id) => api.delete(`/learning/enrollments/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['learning-data'] }),
  })

  // Reset functions
  const resetCourseForm = () => {
    setCourseForm(initialCourseForm)
    setCourseError('')
    setEditingCourseId(null)
    setCourseModal(false)
  }

  const resetModuleForm = () => {
    setModuleForm(initialModuleForm)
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

  // Edit starters
  const startCourseEdit = (course) => {
    setCourseForm({
      title: course.title,
      description: course.description || '',
      category: course.category || '',
      duration_minutes: course.duration_minutes || '',
      is_published: course.is_published,
    })
    setEditingCourseId(course.id)
    setCourseError('')
    setCourseModal(true)
  }

  const startModuleEdit = (courseId, module) => {
    setModuleForm({
      title: module.title,
      order_index: module.order_index,
    })
    setEditingModuleId(module.id)
    setSelectedCourseId(courseId)
    setModuleError('')
    setModuleModal(true)
  }

  const startLessonEdit = (courseId, moduleId, lesson) => {
    setLessonForm({
      title: lesson.title,
      content: lesson.content || '',
      video_url: lesson.video_url || '',
      order_index: lesson.order_index,
      duration_minutes: lesson.duration_minutes || '',
    })
    setEditingLessonId(lesson.id)
    setSelectedCourseId(courseId)
    setSelectedModuleId(moduleId)
    setLessonError('')
    setLessonModal(true)
  }

  // Submit handlers
  const handleCourseSubmit = (e) => {
    e.preventDefault()
    setCourseError('')
    const payload = {
      ...courseForm,
      duration_minutes: courseForm.duration_minutes ? Number(courseForm.duration_minutes) : 0,
    }
    if (editingCourseId) {
      updateCourse.mutate({ id: editingCourseId, payload })
    } else {
      createCourse.mutate(payload)
    }
  }

  const handleModuleSubmit = (e) => {
    e.preventDefault()
    setModuleError('')
    const payload = { ...moduleForm, order_index: Number(moduleForm.order_index) || 0 }
    if (editingModuleId) {
      updateModule.mutate({ courseId: selectedCourseId, moduleId: editingModuleId, payload })
    } else {
      createModule.mutate({ courseId: selectedCourseId, payload })
    }
  }

  const handleLessonSubmit = (e) => {
    e.preventDefault()
    setLessonError('')
    const payload = {
      ...lessonForm,
      order_index: Number(lessonForm.order_index) || 0,
      duration_minutes: lessonForm.duration_minutes ? Number(lessonForm.duration_minutes) : 0,
    }
    if (editingLessonId) {
      updateLesson.mutate({
        courseId: selectedCourseId,
        moduleId: selectedModuleId,
        lessonId: editingLessonId,
        payload,
      })
    } else {
      createLesson.mutate({ courseId: selectedCourseId, moduleId: selectedModuleId, payload })
    }
  }

  const handleEnrollmentSubmit = (e) => {
    e.preventDefault()
    setEnrollmentError('')
    createEnrollment.mutate({
      employee_id: Number(enrollmentForm.employee_id),
      course_id: Number(enrollmentForm.course_id),
    })
  }

  // Delete handlers
  const handleDeleteCourse = (course) => {
    setDeleteTarget({ type: 'course', id: course.id, name: course.title })
  }

  const handleDeleteModule = (courseId, module) => {
    setDeleteTarget({ type: 'module', courseId, id: module.id, name: module.title })
  }

  const handleDeleteLesson = (courseId, moduleId, lesson) => {
    setDeleteTarget({ type: 'lesson', courseId, moduleId, id: lesson.id, name: lesson.title })
  }

  const handleDeleteEnrollment = (enrollment) => {
    const name = enrollment.employee?.user?.name || 'this employee'
    const course = enrollment.course?.title || 'this course'
    setDeleteTarget({ type: 'enrollment', id: enrollment.id, name, course })
  }

  const handleConfirmDelete = () => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'course') {
      deleteCourse.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'module') {
      deleteModule.mutate({ courseId: deleteTarget.courseId, moduleId: deleteTarget.id })
    } else if (deleteTarget.type === 'lesson') {
      deleteLesson.mutate({
        courseId: deleteTarget.courseId,
        moduleId: deleteTarget.moduleId,
        lessonId: deleteTarget.id,
      })
    } else if (deleteTarget.type === 'enrollment') {
      deleteEnrollment.mutate(deleteTarget.id)
    }
    setDeleteTarget(null)
  }

  const deleteDialogProps = () => {
    if (!deleteTarget) return {}
    if (deleteTarget.type === 'course') {
      return {
        title: 'Delete Course',
        message: `Delete course "${deleteTarget.name}"?`,
        confirmLabel: 'Delete',
      }
    } else if (deleteTarget.type === 'module') {
      return {
        title: 'Delete Module',
        message: `Delete module "${deleteTarget.name}"?`,
        confirmLabel: 'Delete',
      }
    } else if (deleteTarget.type === 'lesson') {
      return {
        title: 'Delete Lesson',
        message: `Delete lesson "${deleteTarget.name}"?`,
        confirmLabel: 'Delete',
      }
    } else if (deleteTarget.type === 'enrollment') {
      return {
        title: 'Remove Enrollment',
        message: `Remove ${deleteTarget.name} from "${deleteTarget.course}"?`,
        confirmLabel: 'Remove',
      }
    }
    return {}
  }

  // Add button handlers
  const handleAddClick = () => {
    if (activeTab === 'courses') {
      resetCourseForm()
      setCourseModal(true)
    } else if (activeTab === 'enrollments') {
      resetEnrollmentForm()
      setEnrollmentModal(true)
    }
  }

  const handleAddModule = (courseId) => {
    resetModuleForm()
    setSelectedCourseId(courseId)
    setModuleModal(true)
  }

  const handleAddLesson = (courseId, moduleId) => {
    resetLessonForm()
    setSelectedCourseId(courseId)
    setSelectedModuleId(moduleId)
    setLessonModal(true)
  }

  const addButtonLabel = {
    courses: 'Add Course',
    enrollments: 'Enroll Employee',
  }

  const coursesData = courses?.data || []
  const enrollmentsData = enrollments?.data || []

  return (
    <MainLayout>
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Learning Management</h1>
          <p className="text-sm text-slate-500 mt-1">
            Manage course catalog, modules, lessons, and employee enrollments.
          </p>
        </div>
        {(activeTab === 'courses' || activeTab === 'enrollments') && (
          <button
            onClick={handleAddClick}
            className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
          >
            <i className="fa-solid fa-plus text-xs"></i>
            {addButtonLabel[activeTab]}
          </button>
        )}
      </div>

      <div className="flex items-center gap-4 border-b border-slate-200 mb-6">
        {['courses', 'enrollments'].map((tab) => (
          <button
            key={tab}
            onClick={() => setActiveTab(tab)}
            className={`pb-2 text-sm font-medium transition-colors capitalize ${
              activeTab === tab
                ? 'text-brand-blue border-b-2 border-brand-blue'
                : 'text-slate-500 hover:text-slate-700'
            }`}
          >
            {tab}
          </button>
        ))}
      </div>

      {/* Course Modal */}
      <Modal
        isOpen={courseModal}
        onClose={resetCourseForm}
        title={editingCourseId ? 'Edit Course' : 'Add Course'}
      >
        <CourseForm
          form={courseForm}
          setForm={setCourseForm}
          formError={courseError}
          editingId={editingCourseId}
          isPending={createCourse.isPending || updateCourse.isPending}
          onSubmit={handleCourseSubmit}
          onCancel={resetCourseForm}
        />
      </Modal>

      {/* Module Modal */}
      <Modal
        isOpen={moduleModal}
        onClose={resetModuleForm}
        title={editingModuleId ? 'Edit Module' : 'Add Module'}
      >
        <ModuleForm
          form={moduleForm}
          setForm={setModuleForm}
          formError={moduleError}
          editingId={editingModuleId}
          isPending={createModule.isPending || updateModule.isPending}
          onSubmit={handleModuleSubmit}
          onCancel={resetModuleForm}
        />
      </Modal>

      {/* Lesson Modal */}
      <Modal
        isOpen={lessonModal}
        onClose={resetLessonForm}
        title={editingLessonId ? 'Edit Lesson' : 'Add Lesson'}
      >
        <LessonForm
          form={lessonForm}
          setForm={setLessonForm}
          formError={lessonError}
          editingId={editingLessonId}
          isPending={createLesson.isPending || updateLesson.isPending}
          onSubmit={handleLessonSubmit}
          onCancel={resetLessonForm}
        />
      </Modal>

      {/* Enrollment Modal */}
      <Modal
        isOpen={enrollmentModal}
        onClose={resetEnrollmentForm}
        title="Enroll Employee"
      >
        <EnrollmentForm
          form={enrollmentForm}
          setForm={setEnrollmentForm}
          formError={enrollmentError}
          isPending={createEnrollment.isPending}
          employees={employees}
          courses={coursesData}
          onSubmit={handleEnrollmentSubmit}
          onCancel={resetEnrollmentForm}
        />
      </Modal>

      {/* Courses Tab */}
      {activeTab === 'courses' && (
        <div className="space-y-4">
          {coursesLoading ? (
            <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
              Loading...
            </div>
          ) : coursesData.length === 0 ? (
            <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 text-center text-slate-500">
              No courses found.
            </div>
          ) : (
            coursesData.map((course) => (
              <div key={course.id} className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div className="p-5">
                  <div className="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-3">
                    <div className="flex-1">
                      <div className="flex items-center gap-3">
                        <h3 className="text-base font-semibold text-slate-800">{course.title}</h3>
                        <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${course.is_published ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-600'}`}>
                          {course.is_published ? 'Published' : 'Draft'}
                        </span>
                      </div>
                      <p className="text-sm text-slate-500 mt-1">{course.description || '-'}</p>
                      <div className="flex items-center gap-4 mt-2 text-xs text-slate-500">
                        <span><i className="bi bi-tag mr-1"></i>{course.category || 'Uncategorized'}</span>
                        <span><i className="bi bi-clock mr-1"></i>{course.duration_minutes || 0} min</span>
                        <span><i className="bi bi-collection mr-1"></i>{course.modules?.length || 0} modules</span>
                        <span><i className="bi bi-people mr-1"></i>{course.enrollments?.length || 0} enrolled</span>
                      </div>
                    </div>
                    <div className="flex items-center gap-1">
                      <button
                        onClick={() => setExpandedCourse(expandedCourse === course.id ? null : course.id)}
                        title={expandedCourse === course.id ? 'Hide modules' : 'View modules'}
                        aria-label={expandedCourse === course.id ? 'Hide modules' : 'View modules'}
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 transition-colors"
                      >
                        <i className={`bi ${expandedCourse === course.id ? 'bi-chevron-up' : 'bi-chevron-down'}`}></i>
                      </button>
                      <button
                        onClick={() => handleAddModule(course.id)}
                        title="Add Module"
                        aria-label="Add Module"
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                      >
                        <i className="bi bi-plus-circle"></i>
                      </button>
                      <button
                        onClick={() => startCourseEdit(course)}
                        title="Edit"
                        aria-label="Edit"
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                      >
                        <i className="bi bi-pencil-square"></i>
                      </button>
                      <button
                        onClick={() => handleDeleteCourse(course)}
                        title="Delete"
                        aria-label="Delete"
                        className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                      >
                        <i className="bi bi-trash"></i>
                      </button>
                    </div>
                  </div>
                </div>

                {expandedCourse === course.id && (
                  <div className="border-t border-slate-100 bg-slate-50 p-4">
                    {!(course.modules || []).length ? (
                      <p className="text-sm text-slate-500 text-center py-4">No modules yet. Click + to add one.</p>
                    ) : (
                      <div className="space-y-2">
                        {course.modules.map((module) => (
                          <div key={module.id} className="bg-white rounded-lg border border-slate-200">
                            <div className="flex items-center justify-between p-3">
                              <div className="flex items-center gap-2">
                                <i className="bi bi-list-task text-slate-400"></i>
                                <span className="text-sm font-medium text-slate-800">{module.title}</span>
                                <span className="text-xs text-slate-400">({module.lessons?.length || 0} lessons)</span>
                              </div>
                              <div className="flex items-center gap-1">
                                <button
                                  onClick={() => setExpandedModule(expandedModule === module.id ? null : module.id)}
                                  title={expandedModule === module.id ? 'Hide lessons' : 'View lessons'}
                                  aria-label={expandedModule === module.id ? 'Hide lessons' : 'View lessons'}
                                  className="w-7 h-7 rounded-lg flex items-center justify-center text-slate-600 hover:bg-slate-100 transition-colors"
                                >
                                  <i className={`bi ${expandedModule === module.id ? 'bi-chevron-up' : 'bi-chevron-down'}`}></i>
                                </button>
                                <button
                                  onClick={() => handleAddLesson(course.id, module.id)}
                                  title="Add Lesson"
                                  aria-label="Add Lesson"
                                  className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                                >
                                  <i className="bi bi-plus-circle"></i>
                                </button>
                                <button
                                  onClick={() => startModuleEdit(course.id, module)}
                                  title="Edit"
                                  aria-label="Edit"
                                  className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                                >
                                  <i className="bi bi-pencil-square"></i>
                                </button>
                                <button
                                  onClick={() => handleDeleteModule(course.id, module)}
                                  title="Delete"
                                  aria-label="Delete"
                                  className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                                >
                                  <i className="bi bi-trash"></i>
                                </button>
                              </div>
                            </div>

                            {expandedModule === module.id && (
                              <div className="border-t border-slate-100 p-3">
                                {!(module.lessons || []).length ? (
                                  <p className="text-xs text-slate-500 text-center py-2">No lessons yet.</p>
                                ) : (
                                  <ul className="space-y-1">
                                    {module.lessons.map((lesson) => (
                                      <li key={lesson.id} className="flex items-center justify-between py-1.5 px-2 rounded hover:bg-slate-50">
                                        <div className="flex items-center gap-2 text-sm text-slate-700">
                                          <i className="bi bi-play-circle text-slate-400 text-xs"></i>
                                          {lesson.title}
                                          <span className="text-xs text-slate-400">{lesson.duration_minutes} min</span>
                                        </div>
                                        <div className="flex items-center gap-1">
                                          <button
                                            onClick={() => startLessonEdit(course.id, module.id, lesson)}
                                            title="Edit"
                                            aria-label="Edit"
                                            className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"
                                          >
                                            <i className="bi bi-pencil-square"></i>
                                          </button>
                                          <button
                                            onClick={() => handleDeleteLesson(course.id, module.id, lesson)}
                                            title="Delete"
                                            aria-label="Delete"
                                            className="w-7 h-7 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                                          >
                                            <i className="bi bi-trash"></i>
                                          </button>
                                        </div>
                                      </li>
                                    ))}
                                  </ul>
                                )}
                              </div>
                            )}
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                )}
              </div>
            ))
          )}
          {courses && (
            <Pagination
              currentPage={courses?.current_page || 1}
              lastPage={courses?.last_page || 1}
              total={courses?.total || 0}
              from={courses?.from || 0}
              to={courses?.to || 0}
              onPageChange={setPage}
            />
          )}
        </div>
      )}

      {/* Enrollments Tab */}
      {activeTab === 'enrollments' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4">Enrollments</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
                <tr>
                  <th className="pb-3 pr-4">Employee</th>
                  <th className="pb-3 pr-4">Course</th>
                  <th className="pb-3 pr-4">Status</th>
                  <th className="pb-3 pr-4">Enrolled At</th>
                  <th className="pb-3">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {coursesLoading ? (
                  <tr>
                    <td colSpan="5" className="py-6 text-center text-slate-500">Loading...</td>
                  </tr>
                ) : enrollmentsData.length === 0 ? (
                  <tr>
                    <td colSpan="5" className="py-6 text-center text-slate-500">No enrollments found.</td>
                  </tr>
                ) : (
                  enrollmentsData.map((enrollment) => (
                    <tr key={enrollment.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">
                        {enrollment.employee?.user?.name || `Employee #${enrollment.employee_id}`}
                      </td>
                      <td className="py-3 pr-4 text-slate-600">{enrollment.course?.title || '-'}</td>
                      <td className="py-3 pr-4">
                        <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${enrollmentStatusColors[enrollment.status] || 'bg-slate-100 text-slate-600'}`}>
                          {enrollment.status?.replace('_', ' ') || 'enrolled'}
                        </span>
                      </td>
                      <td className="py-3 pr-4 text-slate-500">
                        {enrollment.enrolled_at ? new Date(enrollment.enrolled_at).toLocaleDateString() : '-'}
                      </td>
                      <td className="py-3">
                        <button
                          onClick={() => handleDeleteEnrollment(enrollment)}
                          title="Remove"
                          aria-label="Remove enrollment"
                          className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"
                        >
                          <i className="bi bi-trash"></i>
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <ConfirmDialog
        isOpen={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleConfirmDelete}
        variant="danger"
        {...deleteDialogProps()}
      />
    </MainLayout>
  )
}
