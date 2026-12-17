import { Globe } from 'lucide-react';
import { useLanguage } from '../hooks/useLanguage';

export default function LanguageSwitcher({ compact = false }) {
  const { lang, setLang } = useLanguage();

  const options = [
    { code: 'fr', label: 'FR' },
    { code: 'en', label: 'EN' },
    { code: 'ar', label: 'AR' },
  ];

  return (
    <div className="inline-flex items-center gap-1 rounded-xl border border-jismy-border bg-jismy-surface p-1 shadow-sm">
      {!compact && <Globe className="h-3.5 w-3.5 text-jismy-blue ms-1.5" />}
      {options.map((opt) => (
        <button
          key={opt.code}
          type="button"
          onClick={() => setLang(opt.code)}
          className={`rounded-lg px-2.5 py-1 text-xs font-bold transition-all ${
            lang === opt.code
              ? 'jismy-selected-gradient text-white'
              : 'text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-blue-light'
          }`}
        >
          {opt.label}
        </button>
      ))}
    </div>
  );
}
