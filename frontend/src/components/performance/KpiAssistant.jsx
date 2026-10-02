import { useEffect, useRef, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { api } from '../../lib/api'

const starters = [
  'Which KPIs are furthest from their target?',
  'Who is at risk of missing a target on the current trend?',
  'Summarise this period in a few sentences.',
]

// The Admin's question box on the KPIs. The server answers from the current KPI values and keeps nothing,
// so the conversation lives in the parent's state and the last few turns travel with each question.
export default function KpiAssistant({ messages, setMessages }) {
  const [question, setQuestion] = useState('')
  const endRef = useRef(null)
  const ask = useMutation({
    mutationFn: async (payload) => (await api.post('/kpis/ask', payload)).data,
    onSuccess: (data) => setMessages((current) => [...current, { role: 'assistant', content: data.answer }]),
  })

  useEffect(() => { endRef.current?.scrollIntoView({ block: 'nearest' }) }, [messages, ask.isPending])

  const send = (text) => {
    const trimmed = text.trim()
    if (!trimmed || ask.isPending) return
    ask.mutate({ question: trimmed, history: messages.slice(-8) })
    setMessages([...messages, { role: 'user', content: trimmed }])
    setQuestion('')
  }

  return (
    <div className="space-y-4">
      <div className="max-h-96 min-h-40 space-y-3 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 p-3" aria-live="polite">
        {messages.length === 0 && (
          <div className="space-y-2 p-2">
            <p className="text-sm text-slate-500">Ask about targets, who is ahead or behind, or where a KPI is heading. Try:</p>
            {starters.map((starter) => (
              <button key={starter} type="button" onClick={() => send(starter)} className="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-left text-sm font-medium text-slate-700 hover:border-violet-200 hover:bg-violet-50">{starter}</button>
            ))}
          </div>
        )}
        {messages.map((message, index) => (
          <div key={index} className={`flex ${message.role === 'user' ? 'justify-end' : 'justify-start'}`}>
            <p className={`max-w-[85%] whitespace-pre-line rounded-xl px-3 py-2 text-sm leading-6 ${message.role === 'user' ? 'bg-brand-blue text-white' : 'border border-violet-100 bg-white text-slate-700'}`}>
              {message.role === 'assistant' && <span className="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-violet-700"><i className="fa-solid fa-wand-magic-sparkles mr-1.5" aria-hidden="true" />AI-generated</span>}
              {message.content}
            </p>
          </div>
        ))}
        {ask.isPending && <p className="text-xs font-medium text-slate-500"><i className="fa-solid fa-circle-notch mr-1.5 animate-spin" aria-hidden="true" />Reading the KPIs...</p>}
        {ask.isError && <p role="alert" className="text-xs font-medium text-red-600"><i className="fa-solid fa-circle-exclamation mr-1.5" aria-hidden="true" />{ask.error.response?.data?.message || 'Could not get an answer. Try again.'}</p>}
        <div ref={endRef} />
      </div>

      <form onSubmit={(event) => { event.preventDefault(); send(question) }} className="flex gap-2">
        <label htmlFor="kpi-question" className="sr-only">Your question</label>
        <input id="kpi-question" value={question} onChange={(event) => setQuestion(event.target.value)} maxLength={500} placeholder="Ask about your KPIs" autoComplete="off" className="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2.5 text-sm outline-none focus:border-brand-blue focus:ring-2 focus:ring-blue-100" />
        <button type="submit" disabled={!question.trim() || ask.isPending} className="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-700 disabled:opacity-60">
          <i className="fa-solid fa-paper-plane" aria-hidden="true" />Ask
        </button>
      </form>

      <div className="flex items-start justify-between gap-3 text-xs text-slate-500">
        <p>Answers come from the current KPI values and can be wrong: check the numbers before acting. Employee names stay on this server, and the assistant can only read.</p>
        {messages.length > 0 && <button type="button" onClick={() => { setMessages([]); ask.reset() }} className="shrink-0 font-semibold text-slate-600 hover:text-slate-900">Clear</button>}
      </div>
    </div>
  )
}
