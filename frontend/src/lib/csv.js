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
