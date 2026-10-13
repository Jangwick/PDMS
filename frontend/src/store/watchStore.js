import { create } from 'zustand'

// Videos finished this session, keyed by lesson/material. Kept outside the
// components so collapsing a module or closing an accordion — which unmounts
// the player — doesn't make a completed watch look lost. Not persisted:
// durable progress is only recorded server-side via "Mark complete".
export const useWatchStore = create((set, get) => ({
  watched: new Set(),
  markWatched: (key) => set((state) => (state.watched.has(key) ? state : { watched: new Set(state.watched).add(key) })),
  isWatched: (key) => get().watched.has(key),
}))
