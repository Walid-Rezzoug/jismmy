import { Moon, Sun } from 'lucide-react';
import { useTheme } from '../hooks/useTheme';
import { useLanguage } from '../hooks/useLanguage';

export default function ThemeToggle({ className = '' }) {
  const { isDark, toggleTheme } = useTheme();
  const { t } = useLanguage();

  const label = isDark ? (t.theme?.light || 'Mode clair') : (t.theme?.dark || 'Mode sombre');

  return (
    <button
      type="button"
      onClick={toggleTheme}
      aria-label={label}
      title={label}
      className={`inline-flex items-center justify-center rounded-xl border border-jismy-border bg-jismy-surface p-2 text-jismy-blue-light shadow-sm hover:bg-jismy-elevated hover:border-jismy-blue hover:text-jismy-text transition-colors ${className}`}
    >
      {isDark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
    </button>
  );
}
