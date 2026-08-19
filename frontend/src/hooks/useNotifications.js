import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../lib/api'

const COUNT_INTERVAL = 30 * 1000

function parseListResponse(data) {
  if (!data) return { items: [], pagination: null }
  if (Array.isArray(data.data)) {
    return { items: data.data, pagination: data }
  }
  if (Array.isArray(data)) {
    return { items: data, pagination: null }
  }
  return { items: [], pagination: null }
}

export function useNotifications(enabled = true) {
  const queryClient = useQueryClient()
  const countKey = ['notifications', 'unread-count']
  const listKey = ['notifications', 'list']

  const countQuery = useQuery({
    queryKey: countKey,
    queryFn: async () => (await api.get('/notifications/unread-count')).data.count ?? 0,
    refetchInterval: COUNT_INTERVAL,
    refetchIntervalInBackground: false,
    enabled,
  })

  const listQuery = useQuery({
    queryKey: listKey,
    queryFn: async () => {
      const response = await api.get('/notifications?per_page=10')
      return parseListResponse(response.data)
    },
    enabled,
    staleTime: 5 * 1000,
  })

  const markAsRead = useMutation({
    mutationFn: (id) => api.patch(`/notifications/${id}/read`),
    onSuccess: (response) => {
      const updated = response.data
      let wasUnread = false

      queryClient.setQueryData(listKey, (old) => {
        if (!old) return old
        wasUnread = old.items.some((n) => n.id === updated.id && !n.is_read)
        return {
          ...old,
          items: old.items.map((n) => (n.id === updated.id ? updated : n)),
        }
      })

      if (wasUnread) {
        queryClient.setQueryData(countKey, (old) => Math.max(0, (old ?? 0) - 1))
      }

      queryClient.invalidateQueries({ queryKey: countKey })
    },
  })

  const markAllAsRead = useMutation({
    mutationFn: () => api.patch('/notifications/mark-all-as-read'),
    onSuccess: () => {
      queryClient.setQueryData(listKey, (old) => {
        if (!old) return old
        return {
          ...old,
          items: old.items.map((n) => ({ ...n, is_read: true, read_at: new Date().toISOString() })),
        }
      })
      queryClient.setQueryData(countKey, 0)
    },
  })

  const remove = useMutation({
    mutationFn: (id) => api.delete(`/notifications/${id}`),
    onSuccess: (_, id) => {
      let wasUnread = false

      queryClient.setQueryData(listKey, (old) => {
        if (!old) return old
        wasUnread = old.items.some((n) => n.id === id && !n.is_read)
        return {
          ...old,
          items: old.items.filter((n) => n.id !== id),
          pagination: old.pagination ? { ...old.pagination, total: Math.max(0, (old.pagination.total ?? 0) - 1) } : null,
        }
      })

      if (wasUnread) {
        queryClient.setQueryData(countKey, (old) => Math.max(0, (old ?? 0) - 1))
      }

      queryClient.invalidateQueries({ queryKey: countKey })
      queryClient.invalidateQueries({ queryKey: listKey })
    },
  })

  return {
    unreadCount: countQuery.data ?? 0,
    isCountLoading: countQuery.isLoading,
    notifications: listQuery.data?.items ?? [],
    listPagination: listQuery.data?.pagination,
    isListLoading: listQuery.isLoading,
    refetch: () => {
      countQuery.refetch()
      listQuery.refetch()
    },
    markAsRead,
    markAllAsRead,
    remove,
  }
}
