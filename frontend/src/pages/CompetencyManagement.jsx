import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import Modal from '../components/ui/Modal'
import CompetencyForm from '../components/competency/CompetencyForm'
import CompetencyCategoryForm from '../components/competency/CompetencyCategoryForm'
import CompetencyProfileForm from '../components/competency/CompetencyProfileForm'
import { api } from '../lib/api'
import ConfirmDialog from '../components/ui/ConfirmDialog'

const initialCompetencyForm = {
  competency_category_id: '',
  name: '',
  description: '',
  proficiency_levels: [],
  is_active: true,
}

const initialCategoryForm = {
  name: '',
  description: '',
}

const initialProfileForm = {
  employee_id: '',
  competency_id: '',
  proficiency_level: '',
  assessed_at: '',
  notes: '',
}

export default function CompetencyManagement() {
  const queryClient = useQueryClient()
  const [activeTab, setActiveTab] = useState('competencies')
  const [competencyModal, setCompetencyModal] = useState(false)
  const [categoryModal, setCategoryModal] = useState(false)
  const [profileModal, setProfileModal] = useState(false)
  const [editingCompetencyId, setEditingCompetencyId] = useState(null)
  const [editingCategoryId, setEditingCategoryId] = useState(null)
  const [editingProfileId, setEditingProfileId] = useState(null)
  const [competencyForm, setCompetencyForm] = useState(initialCompetencyForm)
  const [categoryForm, setCategoryForm] = useState(initialCategoryForm)
  const [profileForm, setProfileForm] = useState(initialProfileForm)
  const [competencyError, setCompetencyError] = useState('')
  const [categoryError, setCategoryError] = useState('')
  const [profileError, setProfileError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)

  const { data: competencies, isLoading: competenciesLoading } = useQuery({
    queryKey: ['competencies'],
    queryFn: async () => {
      const { data } = await api.get('/competencies?per_page=100')
      return data
    },
  })

  const { data: categories, isLoading: categoriesLoading } = useQuery({
    queryKey: ['competency-categories'],
    queryFn: async () => {
      const { data } = await api.get('/competency-categories?per_page=100')
      return data
    },
  })

  const { data: profiles, isLoading: profilesLoading } = useQuery({
    queryKey: ['competency-profiles'],
    queryFn: async () => {
      const { data } = await api.get('/competency-profiles?per_page=100')
      return data
    },
  })

  const { data: employees } = useQuery({
    queryKey: ['employees-select'],
    queryFn: async () => {
      const { data } = await api.get('/employees?per_page=100')
      return data.data
    },
  })

  // Competency mutations
  const createCompetency = useMutation({
    mutationFn: (payload) => api.post('/competencies', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competencies'] })
      queryClient.invalidateQueries({ queryKey: ['competency-categories'] })
      resetCompetencyForm()
    },
    onError: (err) => setCompetencyError(err?.response?.data?.message || 'Failed to create competency.'),
  })

  const updateCompetency = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/competencies/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competencies'] })
      queryClient.invalidateQueries({ queryKey: ['competency-categories'] })
      resetCompetencyForm()
    },
    onError: (err) => setCompetencyError(err?.response?.data?.message || 'Failed to update competency.'),
  })

  const deleteCompetency = useMutation({
    mutationFn: (id) => api.delete(`/competencies/${id}`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competencies'] })
      queryClient.invalidateQueries({ queryKey: ['competency-categories'] })
    },
  })

  // Category mutations
  const createCategory = useMutation({
    mutationFn: (payload) => api.post('/competency-categories', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competency-categories'] })
      resetCategoryForm()
    },
    onError: (err) => setCategoryError(err?.response?.data?.message || 'Failed to create category.'),
  })

  const updateCategory = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/competency-categories/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competency-categories'] })
      resetCategoryForm()
    },
    onError: (err) => setCategoryError(err?.response?.data?.message || 'Failed to update category.'),
  })

  const deleteCategory = useMutation({
    mutationFn: (id) => api.delete(`/competency-categories/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['competency-categories'] }),
  })

  // Profile mutations
  const createProfile = useMutation({
    mutationFn: (payload) => api.post('/competency-profiles', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competency-profiles'] })
      resetProfileForm()
    },
    onError: (err) => setProfileError(err?.response?.data?.message || 'Failed to create assessment.'),
  })

  const updateProfile = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/competency-profiles/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['competency-profiles'] })
      resetProfileForm()
    },
    onError: (err) => setProfileError(err?.response?.data?.message || 'Failed to update assessment.'),
  })

  const deleteProfile = useMutation({
    mutationFn: (id) => api.delete(`/competency-profiles/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['competency-profiles'] }),
  })

  const resetCompetencyForm = () => {
    setCompetencyForm(initialCompetencyForm)
    setCompetencyError('')
    setEditingCompetencyId(null)
    setCompetencyModal(false)
  }

  const resetCategoryForm = () => {
    setCategoryForm(initialCategoryForm)
    setCategoryError('')
    setEditingCategoryId(null)
    setCategoryModal(false)
  }

  const resetProfileForm = () => {
    setProfileForm(initialProfileForm)
    setProfileError('')
    setEditingProfileId(null)
    setProfileModal(false)
  }

  const startCompetencyEdit = (comp) => {
    setCompetencyForm({
      competency_category_id: comp.competency_category_id,
      name: comp.name,
      description: comp.description || '',
      proficiency_levels: comp.proficiency_levels || [],
      is_active: comp.is_active,
    })
    setEditingCompetencyId(comp.id)
    setCompetencyError('')
    setCompetencyModal(true)
  }

  const startCategoryEdit = (cat) => {
    setCategoryForm({
      name: cat.name,
      description: cat.description || '',
    })
    setEditingCategoryId(cat.id)
    setCategoryError('')
    setCategoryModal(true)
  }

  const startProfileEdit = (profile) => {
    setProfileForm({
      employee_id: profile.employee_id,
      competency_id: profile.competency_id,
      proficiency_level: profile.proficiency_level?.toString() || '',
      assessed_at: profile.assessed_at ? profile.assessed_at.split('T')[0] : '',
      notes: profile.notes || '',
    })
    setEditingProfileId(profile.id)
    setProfileError('')
    setProfileModal(true)
  }

  const handleCompetencySubmit = (e) => {
    e.preventDefault()
    setCompetencyError('')
    const payload = {
      ...competencyForm,
      competency_category_id: Number(competencyForm.competency_category_id),
    }
    if (editingCompetencyId) {
      updateCompetency.mutate({ id: editingCompetencyId, payload })
    } else {
      createCompetency.mutate(payload)
    }
  }

  const handleCategorySubmit = (e) => {
    e.preventDefault()
    setCategoryError('')
    if (editingCategoryId) {
      updateCategory.mutate({ id: editingCategoryId, payload: categoryForm })
    } else {
      createCategory.mutate(categoryForm)
    }
  }

  const handleProfileSubmit = (e) => {
    e.preventDefault()
    setProfileError('')
    const payload = {
      ...profileForm,
      employee_id: Number(profileForm.employee_id),
      competency_id: Number(profileForm.competency_id),
      proficiency_level: Number(profileForm.proficiency_level),
    }
    if (editingProfileId) {
      updateProfile.mutate({ id: editingProfileId, payload })
    } else {
      createProfile.mutate(payload)
    }
  }

  const handleDeleteCompetency = (comp) => {
    setDeleteTarget({ type: 'competency', id: comp.id, name: comp.name })
  }

  const handleDeleteCategory = (cat) => {
    setDeleteTarget({
      type: 'category',
      id: cat.id,
      name: cat.name,
      extraMessage: 'This will also delete its competencies.',
    })
  }

  const handleDeleteProfile = (profile) => {
    const name = profile.employee?.user?.name || 'this employee'
    setDeleteTarget({ type: 'profile', id: profile.id, name })
  }

  const handleConfirmDelete = () => {
    if (!deleteTarget) return
    if (deleteTarget.type === 'competency') {
      deleteCompetency.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'category') {
      deleteCategory.mutate(deleteTarget.id)
    } else if (deleteTarget.type === 'profile') {
      deleteProfile.mutate(deleteTarget.id)
    }
    setDeleteTarget(null)
  }

  const addButtonLabel = {
    competencies: 'Add Competency',
    categories: 'Add Category',
    profiles: 'Add Assessment',
  }

  const handleAddClick = () => {
    if (activeTab === 'competencies') {
      resetCompetencyForm()
      setCompetencyModal(true)
    } else if (activeTab === 'categories') {
      resetCategoryForm()
      setCategoryModal(true)
    } else {
      resetProfileForm()
      setProfileModal(true)
    }
  }

  return (
    <MainLayout>
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-end mb-6 gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Competency Management</h1>
          <p className="text-sm text-slate-500 mt-1">
            Define competency frameworks, categories, and employee proficiency assessments.
          </p>
        </div>
        <button
          onClick={handleAddClick}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          {addButtonLabel[activeTab]}
        </button>
      </div>

      <div className="flex items-center gap-4 border-b border-slate-200 mb-6">
        {['competencies', 'categories', 'profiles'].map((tab) => (
          <button
            key={tab}
            onClick={() => setActiveTab(tab)}
            className={`pb-2 text-sm font-medium transition-colors capitalize ${
              activeTab === tab
                ? 'text-brand-blue border-b-2 border-brand-blue'
                : 'text-slate-500 hover:text-slate-700'
            }`}
          >
            {tab === 'profiles' ? 'Assessments' : tab}
          </button>
        ))}
      </div>

      <Modal
        isOpen={competencyModal}
        onClose={resetCompetencyForm}
        title={editingCompetencyId ? 'Edit Competency' : 'Add Competency'}
      >
        <CompetencyForm
          form={competencyForm}
          setForm={setCompetencyForm}
          formError={competencyError}
          editingId={editingCompetencyId}
          categories={categories?.data || []}
          isPending={createCompetency.isPending || updateCompetency.isPending}
          onSubmit={handleCompetencySubmit}
          onCancel={resetCompetencyForm}
        />
      </Modal>

      <Modal
        isOpen={categoryModal}
        onClose={resetCategoryForm}
        title={editingCategoryId ? 'Edit Category' : 'Add Category'}
      >
        <CompetencyCategoryForm
          form={categoryForm}
          setForm={setCategoryForm}
          formError={categoryError}
          editingId={editingCategoryId}
          isPending={createCategory.isPending || updateCategory.isPending}
          onSubmit={handleCategorySubmit}
          onCancel={resetCategoryForm}
        />
      </Modal>

      <Modal
        isOpen={profileModal}
        onClose={resetProfileForm}
        title={editingProfileId ? 'Edit Assessment' : 'Add Assessment'}
      >
        <CompetencyProfileForm
          form={profileForm}
          setForm={setProfileForm}
          formError={profileError}
          editingId={editingProfileId}
          employees={employees}
          competencies={competencies?.data || []}
          isPending={createProfile.isPending || updateProfile.isPending}
          onSubmit={handleProfileSubmit}
          onCancel={resetProfileForm}
        />
      </Modal>

      {activeTab === 'competencies' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4">Competency List</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
                <tr>
                  <th className="pb-3 pr-4">Competency</th>
                  <th className="pb-3 pr-4">Category</th>
                  <th className="pb-3 pr-4">Description</th>
                  <th className="pb-3 pr-4">Levels</th>
                  <th className="pb-3 pr-4">Status</th>
                  <th className="pb-3">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {competenciesLoading ? (
                  <tr>
                    <td colSpan="6" className="py-6 text-center text-slate-500">Loading...</td>
                  </tr>
                ) : competencies?.data?.length === 0 ? (
                  <tr>
                    <td colSpan="6" className="py-6 text-center text-slate-500">No competencies found.</td>
                  </tr>
                ) : (
                  competencies?.data?.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">{item.name}</td>
                      <td className="py-3 pr-4 text-slate-600">{item.category?.name || '-'}</td>
                      <td className="py-3 pr-4 text-slate-600 truncate max-w-xs">{item.description || '-'}</td>
                      <td className="py-3 pr-4 text-slate-600 text-xs">
                        {item.proficiency_levels?.join(' / ') || '-'}
                      </td>
                      <td className="py-3 pr-4">
                        <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ${item.is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-600'}`}>
                          {item.is_active ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td className="py-3">
                        <div className="flex items-center gap-1">
                          <button onClick={() => startCompetencyEdit(item)} title="Edit" aria-label="Edit" className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"><i className="bi bi-pencil-square"></i></button>
                          <button onClick={() => handleDeleteCompetency(item)} title="Delete" aria-label="Delete" className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"><i className="bi bi-trash"></i></button>
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {activeTab === 'categories' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4">Category List</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
                <tr>
                  <th className="pb-3 pr-4">Name</th>
                  <th className="pb-3 pr-4">Description</th>
                  <th className="pb-3 pr-4">Competencies</th>
                  <th className="pb-3">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {categoriesLoading ? (
                  <tr>
                    <td colSpan="4" className="py-6 text-center text-slate-500">Loading...</td>
                  </tr>
                ) : categories?.data?.length === 0 ? (
                  <tr>
                    <td colSpan="4" className="py-6 text-center text-slate-500">No categories found.</td>
                  </tr>
                ) : (
                  categories?.data?.map((cat) => (
                    <tr key={cat.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">{cat.name}</td>
                      <td className="py-3 pr-4 text-slate-600 truncate max-w-xs">{cat.description || '-'}</td>
                      <td className="py-3 pr-4 text-slate-600">{cat.competencies?.length || 0}</td>
                      <td className="py-3">
                        <div className="flex items-center gap-1">
                          <button onClick={() => startCategoryEdit(cat)} title="Edit" aria-label="Edit" className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"><i className="bi bi-pencil-square"></i></button>
                          <button onClick={() => handleDeleteCategory(cat)} title="Delete" aria-label="Delete" className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"><i className="bi bi-trash"></i></button>
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {activeTab === 'profiles' && (
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
          <h2 className="text-base font-semibold text-slate-800 mb-4">Employee Competency Assessments</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-sm text-left">
              <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
                <tr>
                  <th className="pb-3 pr-4">Employee</th>
                  <th className="pb-3 pr-4">Competency</th>
                  <th className="pb-3 pr-4">Category</th>
                  <th className="pb-3 pr-4">Level</th>
                  <th className="pb-3 pr-4">Assessed By</th>
                  <th className="pb-3">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {profilesLoading ? (
                  <tr>
                    <td colSpan="6" className="py-6 text-center text-slate-500">Loading...</td>
                  </tr>
                ) : profiles?.data?.length === 0 ? (
                  <tr>
                    <td colSpan="6" className="py-6 text-center text-slate-500">No assessments found.</td>
                  </tr>
                ) : (
                  profiles?.data?.map((profile) => (
                    <tr key={profile.id} className="hover:bg-slate-50">
                      <td className="py-3 pr-4 font-medium text-slate-800">{profile.employee?.user?.name || `Employee #${profile.employee_id}`}</td>
                      <td className="py-3 pr-4 text-slate-600">{profile.competency?.name || '-'}</td>
                      <td className="py-3 pr-4 text-slate-600">{profile.competency?.category?.name || '-'}</td>
                      <td className="py-3 pr-4">
                        <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-brand-blue">
                          Level {profile.proficiency_level}
                        </span>
                      </td>
                      <td className="py-3 pr-4 text-slate-600">{profile.assessor?.name || '-'}</td>
                      <td className="py-3">
                        <div className="flex items-center gap-1">
                          <button onClick={() => startProfileEdit(profile)} title="Edit" aria-label="Edit" className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-blue hover:bg-brand-light-blue transition-colors"><i className="bi bi-pencil-square"></i></button>
                          <button onClick={() => handleDeleteProfile(profile)} title="Delete" aria-label="Delete" className="w-8 h-8 rounded-lg flex items-center justify-center text-brand-red hover:bg-red-50 transition-colors"><i className="bi bi-trash"></i></button>
                        </div>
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
        title="Confirm Delete"
        message={
          deleteTarget?.type === 'competency'
            ? `Delete competency "${deleteTarget.name}"?`
            : deleteTarget?.type === 'category'
            ? `Delete category "${deleteTarget.name}"?${deleteTarget.extraMessage ? ` ${deleteTarget.extraMessage}` : ''}`
            : deleteTarget?.type === 'profile'
            ? `Delete competency assessment for ${deleteTarget.name}?`
            : ''
        }
        confirmLabel="Delete"
        variant="danger"
      />
    </MainLayout>
  )
}
