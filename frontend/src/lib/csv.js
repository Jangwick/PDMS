import { api } from './api'

// Downloads rows (arrays of cells, header row first) as a CSV file that opens cleanly in a spreadsheet.
export function downloadCsv(filename, rows) {
  const cell = (value) => {
    let text = value === null || value === undefined ? '' : String(value)
    // A spreadsheet runs a cell starting with = + - @ as a formula, and names are typed in by users.
    if (/^[=+\-@]/.test(text)) text = `'${text}`
    return /[",\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text
  }
  const csv = rows.map((row) => row.map(cell).join(',')).join('\r\n')
  // The byte order mark makes Excel read accented names as UTF-8.
  const url = URL.createObjectURL(new Blob(['﻿', csv], { type: 'text/csv;charset=utf-8' }))
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

// When the server itself produces the CSV (e.g. ?format=csv): fetch it with the
// API client — a plain link cannot send the bearer token — and hand it to the
// browser as a download, the same pattern as downloadMaterial().
export async function downloadApiCsv(path, filename) {
  const response = await api.get(path, { responseType: 'blob' })
  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}
