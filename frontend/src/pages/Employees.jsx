import { useState } from 'react'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import MainLayout from '../components/layout/MainLayout'
import EmployeeForm from '../components/employees/EmployeeForm'
import EmployeeRow from '../components/employees/EmployeeRow'
import Modal from '../components/ui/Modal'
import ConfirmDialog from '../components/ui/ConfirmDialog'
import Pagination from '../components/ui/Pagination'
import { api } from '../lib/api'

const initialForm = {
  name: '',
  email: '',
  password: '',
  role: 'Employee',
  employee_code: '',
  department_id: '',
  job_position_id: '',
  hire_date: '',
  status: 'active',
}

export default function Employees() {
  const queryClient = useQueryClient()
  const [showForm, setShowForm] = useState(false)
  const [editingId, setEditingId] = useState(null)
  const [form, setForm] = useState(initialForm)
  const [formError, setFormError] = useState('')
  const [deleteTarget, setDeleteTarget] = useState(null)
  const [page, setPage] = useState(1)

  const { data: employees, isLoading: employeesLoading } = useQuery({
    queryKey: ['employees', page],
    queryFn: async () => {
      const { data } = await api.get(`/employees?page=${page}`)
      return data
    },
    placeholderData: keepPreviousData,
  })

  const { data: departments } = useQuery({
    queryKey: ['departments-select'],
    queryFn: async () => {
      const { data } = await api.get('/departments?per_page=100')
      return data.data
    },
  })

  const { data: positions } = useQuery({
    queryKey: ['job-positions-select'],
    queryFn: async () => {
      const { data } = await api.get('/job-positions?per_page=100')
      return data.data
    },
  })

  const createEmployee = useMutation({
    mutationFn: (payload) => api.post('/employees', payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['employees'] })
      resetForm()
    },
    onError: (err) => setFormError(err?.response?.data?.message || 'Failed to create employee.'),
  })

  const updateEmployee = useMutation({
    mutationFn: ({ id, payload }) => api.put(`/employees/${id}`, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['employees'] })
      resetForm()
    },
    onError: (err) => setFormError(err?.response?.data?.message || 'Failed to update employee.'),
  })

  const deleteEmployee = useMutation({
    mutationFn: (id) => api.delete(`/employees/${id}`),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['employees'] }),
  })

  const resetForm = () => {
    setForm(initialForm)
    setFormError('')
    setEditingId(null)
    setShowForm(false)
  }

  const startEdit = (emp) => {
    setForm({
      name: emp.user?.name || '',
      email: emp.user?.email || '',
      password: '',
      role: emp.user?.roles?.[0] || 'Employee',
      employee_code: emp.employee_code || '',
      department_id: emp.department_id || '',
      job_position_id: emp.job_position_id || '',
      hire_date: emp.hire_date || '',
      status: emp.status || 'active',
    })
    setEditingId(emp.id)
    setFormError('')
    setShowForm(true)
  }

  const handleSubmit = (e) => {
    e.preventDefault()
    setFormError('')

    const payload = { ...form }
    if (!editingId) {
      payload.password = form.password
    } else if (!form.password) {
      delete payload.password
    }

    if (editingId) {
      updateEmployee.mutate({ id: editingId, payload })
    } else {
      createEmployee.mutate(payload)
    }
  }

  const handleDelete = (emp) => {
    setDeleteTarget(emp)
  }

  const employeesList = employees?.data || []

  return (
    <MainLayout>
      <div className="flex justify-between items-center mb-6">
        <div>
          <h1 className="text-2xl font-bold text-slate-800">Employees</h1>
          <p className="text-sm text-slate-500 mt-1">Manage employee records and assignments.</p>
        </div>
        <button
          onClick={() => (showForm ? resetForm() : setShowForm(true))}
          className="bg-brand-dark hover:bg-slate-800 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center gap-2"
        >
          <i className="fa-solid fa-plus text-xs"></i>
          {showForm ? 'Cancel' : 'Add Employee'}
        </button>
      </div>

      <Modal
        isOpen={showForm}
        onClose={resetForm}
        title={editingId ? 'Edit Employee' : 'Add Employee'}
      >
        <EmployeeForm
          form={form}
          setForm={setForm}
          formError={formError}
          editingId={editingId}
          departments={departments}
          positions={positions}
          isPending={createEmployee.isPending || updateEmployee.isPending}
          onSubmit={handleSubmit}
          onCancel={resetForm}
        />
      </Modal>

      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
        <h2 className="text-base font-semibold text-slate-800 mb-4">Employee List</h2>
        <div className="overflow-x-auto">
          <table className="w-full text-sm text-left">
            <thead className="border-b border-slate-200 text-xs font-medium text-slate-500 uppercase">
              <tr>
                <th className="pb-3 pr-4">Employee</th>
                <th className="pb-3 pr-4">Code</th>
                <th className="pb-3 pr-4">Department</th>
                <th className="pb-3 pr-4">Position</th>
                <th className="pb-3 pr-4">Hire Date</th>
                <th className="pb-3 pr-4">Status</th>
                <th className="pb-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {employeesLoading ? (
                <tr>
                  <td colSpan="7" className="py-6 text-center text-slate-500">Loading...</td>
                </tr>
              ) : employeesList.length === 0 ? (
                <tr>
                  <td colSpan="7" className="py-6 text-center text-slate-500">No employees found.</td>
                </tr>
              ) : (
                employeesList.map((emp) => (
                  <EmployeeRow key={emp.id} emp={emp} onEdit={startEdit} onDelete={handleDelete} />
                ))
              )}
            </tbody>
          </table>
        </div>
        <Pagination
          currentPage={employees?.current_page || 1}
          lastPage={employees?.last_page || 1}
          total={employees?.total || 0}
          from={employees?.from || 0}
          to={employees?.to || 0}
          onPageChange={setPage}
        />
      </div>

      <ConfirmDialog
        isOpen={deleteTarget !== null}
        onClose={() => setDeleteTarget(null)}
        onConfirm={() => {
          deleteEmployee.mutate(deleteTarget.id)
          setDeleteTarget(null)
        }}
        title="Delete Employee"
        message={`Delete employee ${deleteTarget?.user?.name || deleteTarget?.employee_code}?`}
        confirmLabel="Delete"
        variant="danger"
      />
    </MainLayout>
  )
}
