export default function MacroProgressBar({
  label,
  consumed = 0,
  target = 100,
  unit = 'g',
  colorClass = 'bg-jismy-blue',
}) {
  const safeTarget = Math.max(1, Number(target) || 1);
  const pct = Math.min(100, Math.round((Number(consumed) / safeTarget) * 100));
  const over = Number(consumed) > safeTarget;

  return (
    <div className="space-y-1.5">
      <div className="flex items-center justify-between text-xs font-semibold">
        <span className="text-jismy-text">{label}</span>
        <span className={over ? 'text-jismy-blue-light' : 'text-jismy-muted'}>
          {Math.round(consumed)} / {Math.round(target)} {unit} ({pct}%)
        </span>
      </div>
      <div className="h-2.5 w-full overflow-hidden rounded-full bg-jismy-bg border border-jismy-border/60">
        <div
          className={`h-full rounded-full transition-all duration-500 ${over ? 'jismy-selected-gradient' : colorClass}`}
          style={{ width: `${pct}%` }}
        />
      </div>
    </div>
  );
}
