import { useEffect, useRef, useState } from 'react';
import { Bot, MessageCircle, Send, Sparkles, X } from 'lucide-react';
import { getChatHistory, sendChatMessage } from '../services/chatbotService';
import { useLanguage } from '../hooks/useLanguage';

const QUICK_PROMPTS = {
  fr: [
    'Combien de calories dois-je manger aujourd\'hui ?',
    'Combien de protéines me reste-t-il ?',
    'Puis-je remplacer le riz par des pommes de terre ?',
    'Que manger avant l\'entraînement ?',
  ],
  en: [
    'How many calories should I eat today?',
    'How much protein do I have left?',
    'Can I replace rice with potatoes?',
    'What should I eat before training?',
  ],
  ar: [
    'كم سعرة حرارية يجب أن أتناول اليوم؟',
    'كم تبقى لي من البروتين اليوم؟',
    'هل يمكنني استبدال الأرز بالبطاطا؟',
    'ماذا أتناول قبل التمرين؟',
  ],
};

export default function ChatbotWidget() {
  const { lang } = useLanguage();
  const [open, setOpen] = useState(false);
  const [conversationId, setConversationId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [input, setInput] = useState('');
  const [sending, setSending] = useState(false);
  const [loadedHistory, setLoadedHistory] = useState(false);
  const bottomRef = useRef(null);

  useEffect(() => {
    if (open && !loadedHistory) {
      getChatHistory()
        .then((data) => {
          if (data?.conversation_id) setConversationId(data.conversation_id);
          if (Array.isArray(data?.messages)) setMessages(data.messages);
          setLoadedHistory(true);
        })
        .catch(() => setLoadedHistory(true));
    }
  }, [open, loadedHistory]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages, open]);

  const handleSend = async (textToSend = null) => {
    const msg = (textToSend ?? input).trim();
    if (!msg || sending) return;

    setInput('');
    setMessages((prev) => [...prev, { id: Date.now(), role: 'user', content: msg }]);
    setSending(true);

    try {
      const res = await sendChatMessage(msg, conversationId, lang);
      if (res?.conversation_id) setConversationId(res.conversation_id);
      setMessages((prev) => [
        ...prev,
        {
          id: Date.now() + 1,
          role: 'assistant',
          content: res.reply,
          fallback: res.fallback,
        },
      ]);
    } catch (err) {
      setMessages((prev) => [
        ...prev,
        {
          id: Date.now() + 1,
          role: 'assistant',
          content: err.friendlyMessage || 'Service temporairement indisponible.',
          fallback: true,
        },
      ]);
    } finally {
      setSending(false);
    }
  };

  const prompts = QUICK_PROMPTS[lang] || QUICK_PROMPTS.fr;

  return (
    <div className="fixed bottom-5 end-5 z-50">
      {open && (
        <div className="mb-3 flex h-[500px] w-[350px] max-w-[92vw] flex-col overflow-hidden rounded-2xl border border-jismy-border bg-jismy-surface shadow-2xl">
          <div className="flex items-center justify-between bg-jismy-bg px-4 py-3 text-jismy-text border-b border-jismy-border">
            <div className="flex items-center gap-2.5">
              <div className="flex h-8 w-8 items-center justify-center rounded-xl bg-jismy-blue/15 text-jismy-blue">
                <Bot className="h-5 w-5" />
              </div>
              <div>
                <p className="text-sm font-bold text-jismy-text">Jismy Coach IA</p>
                <p className="text-[11px] text-jismy-blue-light">Gemini Nutrition Assistant</p>
              </div>
            </div>
            <button
              type="button"
              onClick={() => setOpen(false)}
              className="rounded-lg p-1 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text transition-colors"
            >
              <X className="h-4 w-4" />
            </button>
          </div>

          <div className="flex-1 space-y-3 overflow-y-auto bg-jismy-bg p-3.5">
            {messages.length === 0 && (
              <div className="space-y-3">
                <div className="rounded-2xl bg-jismy-surface p-3 text-xs text-jismy-muted shadow-sm border border-jismy-border">
                  <div className="mb-1 flex items-center gap-1.5 font-semibold text-jismy-text">
                    <Sparkles className="h-3.5 w-3.5 text-jismy-blue" />
                    <span>
                      {lang === 'ar'
                        ? 'اسألني عن أهدافك أو وجباتك'
                        : lang === 'en'
                          ? 'Ask about your targets, swaps, or daily progress'
                          : 'Posez vos questions sur vos calories, repas ou substitutions'}
                    </span>
                  </div>
                </div>
                <div className="flex flex-wrap gap-1.5">
                  {prompts.map((p) => (
                    <button
                      key={p}
                      type="button"
                      onClick={() => handleSend(p)}
                      className="rounded-xl border border-jismy-blue/30 bg-jismy-blue/10 px-2.5 py-1.5 text-start text-[11px] font-medium text-jismy-blue-light hover:bg-jismy-blue/20 hover:border-jismy-blue transition-colors"
                    >
                      {p}
                    </button>
                  ))}
                </div>
              </div>
            )}

            {messages.map((m) => (
              <div
                key={m.id}
                className={`flex ${m.role === 'user' ? 'justify-end' : 'justify-start'}`}
              >
                <div
                  className={`max-w-[85%] whitespace-pre-wrap rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed shadow-sm ${
                    m.role === 'user'
                      ? 'jismy-selected-gradient text-white'
                      : 'bg-jismy-surface text-jismy-text border border-jismy-border'
                  }`}
                >
                  {m.content}
                </div>
              </div>
            ))}

            {sending && (
              <div className="flex justify-start">
                <div className="rounded-2xl bg-jismy-surface px-3.5 py-2 text-xs text-jismy-muted border border-jismy-border">
                  ...
                </div>
              </div>
            )}
            <div ref={bottomRef} />
          </div>

          <form
            onSubmit={(e) => {
              e.preventDefault();
              handleSend();
            }}
            className="flex items-center gap-2 border-t border-jismy-border bg-jismy-surface p-2.5"
          >
            <input
              type="text"
              value={input}
              onChange={(e) => setInput(e.target.value)}
              placeholder={
                lang === 'ar'
                  ? 'اكتب سؤالك هنا...'
                  : lang === 'en'
                    ? 'Ask a nutrition question...'
                    : 'Votre question nutrition...'
              }
              className="jismy-input py-2 text-xs"
            />
            <button
              type="submit"
              disabled={sending || !input.trim()}
              className="jismy-btn-primary px-3 py-2"
            >
              <Send className="h-4 w-4" />
            </button>
          </form>
        </div>
      )}

      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-label="Open Jismy AI Nutrition Chatbot"
        className="flex h-14 w-14 items-center justify-center rounded-full bg-jismy-blue text-white shadow-jismy-glow hover:bg-jismy-blue-light hover:shadow-jismy-glow-hover hover:scale-105 transition-all"
      >
        {open ? <X className="h-6 w-6" /> : <MessageCircle className="h-6 w-6" />}
      </button>
    </div>
  );
}
