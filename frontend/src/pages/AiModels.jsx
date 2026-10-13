import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import {
  Chart as ChartJS,
  BarElement,
  CategoryScale,
  LinearScale,
  Tooltip,
} from 'chart.js'
import { Bar } from 'react-chartjs-2'
import MainLayout from '../components/layout/MainLayout'
import Pagination from '../components/ui/Pagination'
import { api } from '../lib/api'
import {
  apiError,
  asList,
  decidedPredictionCount,
  fmtPct,
  followedState,
  humanize,
  modelLabel,
  modelTone,
  paginatorOf,
  predictionEmployeeName,
  predictionLabel,
  predictionTone,
  sortModels,
} from '../lib/aiModels'

ChartJS.register(BarElement, CategoryScale, LinearScale, Tooltip)

// Horizontal bars: the feature names sit on the category axis, the
// importance value on the linear axis.
const importanceOptions = {
  indexAxis: 'y',
  responsive: true,
  maintainAspectRatio: false,
  plugins: { legend: { display: false } },
  scales: {
    x: { beginAtZero: true, ticks: { font: { size: 11 } }, grid: { color: '#f1f5f9' } },
    y: { ticks: { font: { size: 11 } }, grid: { display: false } },
  },
}

function RulesBanner({ notice }) {
  return (
    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
      <i className="fa-solid fa-triangle-exclamation mt-0.5 text-amber-600" aria-hidden="true" />
      <p className="text-sm font-medium text-amber-800">
        {notice || 'AI driver is "rules" — rule-based suggestions are active until a trained model is deployed.'}
      </p>
    </div>
  )
}

function Chip({ icon, children }) {
  return (
    <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
      {icon && <i className={`fa-solid ${icon} text-slate-400`} aria-hidden="true" />}
      {children}
    </span>
  )
}

function MetricCard({ label, value, hero = false }) {
  return (
    <div className={`rounded-lg border p-4 ${hero ? 'border-blue-200 bg-blue-50/50' : 'border-slate-200 bg-slate-50/60'}`}>
      <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>
      <p className={`mt-1 font-bold tabular-nums ${hero ? 'text-3xl text-brand-blue' : 'text-2xl text-slate-900'}`}>{value}</p>
    </div>
  )
}

function ConfusionMatrix({ model }) {
  const labels = asList(model?.labels)
  const matrix = asList(model?.confusion)
  if (matrix.length === 0) {
    return <p className="py-6 text-center text-sm text-slate-400">No confusion matrix reported.</p>
  }
  const columns = asList(matrix[0])

  return (
    <div>
      <div className="overflow-x-auto">
        <table className="w-full border-collapse text-sm">
          <thead>
            <tr className="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
              <th className="px-3 py-2 text-left font-medium normal-case tracking-normal text-slate-400">
                Actual \ Predicted
              </th>
              {columns.map((_, columnIndex) => (
                <th key={columnIndex} className="px-3 py-2 text-right">
                  {predictionLabel(labels[columnIndex])}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {matrix.map((row, rowIndex) => (
              <tr key={rowIndex} className="border-b border-slate-100 last:border-0">
                <th className="px-3 py-2 text-left text-xs font-semibold text-slate-600">
                  {predictionLabel(labels[rowIndex])}
                </th>
                {asList(row).map((count, columnIndex) => (
                  <td
                    key={columnIndex}
                    className={`px-3 py-2 text-right tabular-nums ${
                      rowIndex === columnIndex
                        ? 'bg-emerald-50 font-semibold text-emerald-700'
                        : 'text-slate-600'
                    }`}
                  >
                    {count}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="mt-2 text-xs text-slate-400">
        Rows are the actual class, columns are the predicted class — the diagonal holds the correct calls.
      </p>
    </div>
  )
}

function PerClassReport({ model }) {
  const rows = asList(model?.per_class)
  if (rows.length === 0) {
    return <p className="py-6 text-center text-sm text-slate-400">No per-class report.</p>
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b border-slate-200 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
            <th className="pb-3 pr-4">Class</th>
            <th className="pb-3 pr-4 text-right">Precision</th>
            <th className="pb-3 pr-4 text-right">Recall</th>
            <th className="pb-3 pr-4 text-right">F1</th>
            <th className="pb-3 text-right">Support</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {rows.map((row, index) => (
            <tr key={row?.class ?? index}>
              <td className="py-3 pr-4">
                <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${predictionTone(row?.class)}`}>
                  {predictionLabel(row?.class)}
                </span>
              </td>
              <td className="py-3 pr-4 text-right tabular-nums text-slate-600">{fmtPct(row?.precision)}</td>
              <td className="py-3 pr-4 text-right tabular-nums text-slate-600">{fmtPct(row?.recall)}</td>
              <td className="py-3 pr-4 text-right tabular-nums text-slate-600">{fmtPct(row?.f1)}</td>
              <td className="py-3 text-right tabular-nums text-slate-500">{row?.support ?? '—'}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function FeatureImportances({ model }) {
  const items = asList(model?.feature_importances)
  if (items.length === 0) {
    return <p className="py-6 text-center text-sm text-slate-400">No feature importances reported.</p>
  }

  const data = {
    labels: items.map((item) => humanize(item?.feature)),
    datasets: [{
      data: items.map((item) => item?.importance ?? 0),
      backgroundColor: '#1e3a8a',
      borderRadius: 6,
      maxBarThickness: 18,
    }],
  }

  return (
    <div style={{ height: Math.max(160, items.length * 30) }}>
      <Bar data={data} options={importanceOptions} />
    </div>
  )
}

function ModelCard({ model }) {
  const dataset = model?.dataset || {}
  const macro = model?.macro || {}

  return (
    <article className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
      <div className="p-5">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="text-base font-semibold text-slate-900">{model?.name || modelLabel(model?.key)}</h3>
          {model?.version && (
            <span className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700">
              {model.version}
            </span>
          )}
        </div>
        <p className="mt-1 text-xs text-slate-500">
          Trained {model?.trained_at ? new Date(model.trained_at).toLocaleString() : '—'}
          {model?.algorithm ? ` · ${model.algorithm}` : ''}
        </p>
        <div className="mt-3 flex flex-wrap items-center gap-1.5">
          {(dataset.name || (dataset.rows !== null && dataset.rows !== undefined)) && (
            <Chip icon="fa-database">
              {dataset.name || 'Dataset'}
              {dataset.rows !== null && dataset.rows !== undefined ? ` · ${Number(dataset.rows).toLocaleString()} rows` : ''}
            </Chip>
          )}
          {model?.split && <Chip icon="fa-code-branch">Split {model.split}</Chip>}
          {model?.cv && <Chip icon="fa-layer-group">CV {model.cv}</Chip>}
          {model?.seed !== null && model?.seed !== undefined && <Chip icon="fa-seedling">Seed {model.seed}</Chip>}
          {model?.rubix_version && <Chip icon="fa-gem">Rubix ML {model.rubix_version}</Chip>}
        </div>
        <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <MetricCard label="Held-out accuracy" value={fmtPct(model?.accuracy)} hero />
          <MetricCard label="Macro precision" value={fmtPct(macro.precision)} />
          <MetricCard label="Macro recall" value={fmtPct(macro.recall)} />
          <MetricCard label="Macro F1" value={fmtPct(macro.f1)} />
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 border-t border-slate-100 p-5 lg:grid-cols-2">
        <div>
          <h4 className="mb-3 text-sm font-semibold text-slate-800">Confusion matrix</h4>
          <ConfusionMatrix model={model} />
        </div>
        <div>
          <h4 className="mb-3 text-sm font-semibold text-slate-800">Per-class report</h4>
          <PerClassReport model={model} />
        </div>
      </div>

      <div className="border-t border-slate-100 p-5">
        <h4 className="mb-3 text-sm font-semibold text-slate-800">Feature importances</h4>
        <FeatureImportances model={model} />
      </div>

      <div className="border-t border-slate-100 bg-slate-50/60 p-5">
        <h4 className="text-sm font-semibold text-slate-800">How this model is used</h4>
        <p className="mt-1.5 text-sm text-slate-600">{model?.usage || '—'}</p>
        <p className="mt-3 flex items-start gap-2 text-xs text-slate-500">
          <i className="fa-solid fa-shield-halved mt-0.5 text-slate-400" aria-hidden="true" />
          Suggestions only — the Admin's stored decision is the record of truth.
        </p>
      </div>
    </article>
  )
}

function FollowedCell({ followed }) {
  const state = followedState(followed)
  if (state === 'yes') {
    return (
      <span className="inline-flex items-center justify-center text-emerald-600" title="Followed" aria-label="Followed">
        <i className="fa-solid fa-check" aria-hidden="true" />
      </span>
    )
  }
  if (state === 'no') {
    return (
      <span className="inline-flex items-center justify-center text-red-500" title="Not followed" aria-label="Not followed">
        <i className="fa-solid fa-xmark" aria-hidden="true" />
      </span>
    )
  }
  return <span className="text-slate-300" title="No decision yet" aria-label="No decision yet">—</span>
}

function PredictionLog() {
  const [page, setPage] = useState(1)
  const { data, isLoading, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['ai-model-predictions', page],
    queryFn: async () => (await api.get(`/ai-models/predictions?page=${page}`)).data,
  })

  const rows = asList(data)
  const pager = paginatorOf(data)
  const followedRate = data?.followed_rate ?? pager?.followed_rate ?? null
  const decided = decidedPredictionCount(data)
  const meta = {
    currentPage: Number(pager?.current_page) || page,
    lastPage: Number(pager?.last_page) || 1,
    total: pager?.total ?? rows.length,
    from: pager?.from ?? (rows.length ? 1 : 0),
    to: pager?.to ?? rows.length,
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="prediction-log-heading">
      <div className="flex flex-wrap items-center justify-between gap-2 p-5">
        <div>
          <h2 id="prediction-log-heading" className="text-base font-semibold text-slate-900">Prediction log</h2>
          <p className="mt-0.5 text-xs text-slate-500">
            Every suggestion the models made, and whether the Admin's stored decision followed it.
          </p>
        </div>
        {isFetching && !isLoading && <p className="text-xs font-medium text-slate-400">Refreshing...</p>}
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead>
            <tr className="border-y border-slate-200 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
              <th className="px-4 py-3">Date</th>
              <th className="px-4 py-3">Employee</th>
              <th className="px-4 py-3">Model</th>
              <th className="px-4 py-3">Suggestion</th>
              <th className="px-4 py-3 text-center">Followed</th>
              <th className="px-4 py-3">Version</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {isLoading ? (
              <tr>
                <td colSpan="6" className="py-8 text-center text-slate-500">Loading predictions...</td>
              </tr>
            ) : isError ? (
              <tr>
                <td colSpan="6" className="py-8 text-center text-red-600">
                  {apiError(error, 'Failed to load the prediction log.')}
                  <button type="button" onClick={() => refetch()} className="ml-2 font-semibold text-brand-blue hover:underline">
                    Try again
                  </button>
                </td>
              </tr>
            ) : rows.length === 0 ? (
              <tr>
                <td colSpan="6" className="py-8 text-center text-slate-500">No predictions logged yet.</td>
              </tr>
            ) : (
              rows.map((row, index) => (
                <tr key={row?.id ?? index} className="hover:bg-slate-50">
                  <td className="whitespace-nowrap px-4 py-3 text-slate-500">
                    {row?.created_at ? new Date(row.created_at).toLocaleString() : '—'}
                  </td>
                  <td className="px-4 py-3 text-slate-700">{predictionEmployeeName(row)}</td>
                  <td className="px-4 py-3">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${modelTone(row?.model)}`}>
                      {modelLabel(row?.model)}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${predictionTone(row?.predicted_label)}`}>
                      {predictionLabel(row?.predicted_label)}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-center">
                    <FollowedCell followed={row?.followed} />
                  </td>
                  <td className="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{row?.model_version || '—'}</td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      <div className="border-t border-slate-200 px-4 py-3">
        {followedRate !== null && followedRate !== undefined ? (
          <p className="text-sm text-slate-600">
            Suggestion followed <span className="font-semibold text-slate-900">{fmtPct(followedRate, 0)}</span> of the time
            {decided !== null && <span className="text-slate-500"> ({decided} decided)</span>}
          </p>
        ) : (
          <p className="text-sm text-slate-400">No decided suggestions yet — the followed rate appears once Admins act on them.</p>
        )}
      </div>

      <Pagination
        currentPage={meta.currentPage}
        lastPage={meta.lastPage}
        total={meta.total}
        from={meta.from}
        to={meta.to}
        onPageChange={setPage}
      />
    </section>
  )
}

export default function AiModels() {
  const { data, isLoading, isError, error, refetch } = useQuery({
    queryKey: ['ai-models'],
    queryFn: async () => (await api.get('/ai-models')).data,
  })

  const models = sortModels(data?.models)

  return (
    <MainLayout>
      <div className="space-y-6">
        <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.18em] text-brand-blue">Machine learning</p>
            <h1 className="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">AI Models</h1>
            <p className="mt-1 text-sm text-slate-500">
              The committed models behind the system's suggestions — and the accuracy basis for each.
            </p>
          </div>
          <button
            type="button"
            onClick={() => refetch()}
            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
          >
            <i className="fa-solid fa-rotate" aria-hidden="true" />
            Refresh
          </button>
        </header>

        {data?.driver === 'rules' && <RulesBanner notice={data?.notice} />}

        {isError ? (
          <div className="rounded-xl border border-red-200 bg-white p-10 text-center">
            <i className="fa-solid fa-triangle-exclamation text-2xl text-red-500" aria-hidden="true" />
            <h3 className="mt-3 font-semibold text-slate-900">Could not load AI models</h3>
            <p className="mt-1 text-sm text-slate-500">{apiError(error, 'Please try again.')}</p>
            <button type="button" onClick={() => refetch()} className="mt-4 rounded-lg bg-brand-dark px-4 py-2 text-sm font-semibold text-white">
              Try again
            </button>
          </div>
        ) : isLoading ? (
          <div className="grid grid-cols-1 gap-4" aria-label="Loading AI models">
            {Array.from({ length: 2 }, (_, index) => (
              <div key={index} className="h-64 animate-pulse rounded-xl border border-slate-200 bg-white" />
            ))}
          </div>
        ) : models.length === 0 ? (
          <div className="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center">
            <i className="fa-solid fa-brain text-3xl text-slate-300" aria-hidden="true" />
            <h3 className="mt-3 font-semibold text-slate-800">No trained models yet</h3>
            <p className="mt-1 text-sm text-slate-500">
              No trained models committed yet — see docs/MACHINE-LEARNING.md for the training workflow.
            </p>
          </div>
        ) : (
          <section aria-label="Committed models" className="space-y-6">
            {models.map((model, index) => (
              <ModelCard key={model?.key ?? index} model={model} />
            ))}
          </section>
        )}

        <PredictionLog />
      </div>
    </MainLayout>
  )
}
