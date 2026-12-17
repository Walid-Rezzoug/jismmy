import { useEffect, useState } from 'react';
import { Line, LineChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Scale, TrendingUp } from 'lucide-react';
import { getProgressHistory, getProgressReports, recordWaistEntry, recordWeightEntry } from '../services/progressService';
import { useLanguage } from '../hooks/useLanguage';
import { getLocalIsoDate } from '../utils/formatters';

export default function ProgressPage() {
  const { t } = useLanguage();
  const [history, setHistory] = useState(null);
  const [reports, setReports] = useState([]);
  const [form, setForm] = useState({
    recorded_date: getLocalIsoDate(),
    weight_kg: '',
    waist_cm: '',
    energy_level: 4,
    hunger_level: 3,
    training_performance: 4,
    adherence_score: 85,
    notes: '',
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [savedMsg, setSavedMsg] = useState('');

  const loadAll = async () => {
    const [h, r] = await Promise.all([
      getProgressHistory().catch(() => null),
      getProgressReports().catch(() => []),
    ]);
    if (h) setHistory(h);
    if (Array.isArray(r)) setReports(r);
  };

  useEffect(() => {
    loadAll();
  }, []);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    setSavedMsg('');
    if (form.weight_kg === '' && form.waist_cm === '') {
      setError('Veuillez saisir au moins un poids ou un tour de taille.');
      return;
    }
    setSaving(true);
    try {
      let updated;
      if (form.weight_kg !== '') {
        updated = await recordWeightEntry(form);
      } else if (form.waist_cm !== '') {
        updated = await recordWaistEntry({
          recorded_date: form.recorded_date,
          waist_cm: form.waist_cm,
          notes: form.notes,
        });
      }
      if (updated) setHistory(updated);
      const r = await getProgressReports().catch(() => []);
      setReports(r);
      setForm((prev) => ({ ...prev, weight_kg: '', waist_cm: '', notes: '' }));
      setSavedMsg('Mesure enregistrée.');
    } catch (err) {
      setError(err.friendlyMessage || 'Erreur lors de l’enregistrement.');
    } finally {
      setSaving(false);
    }
  };

  const adj = history?.adjustment_evaluation;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.progress}</h1>
        <p className="text-sm text-jismy-muted">
          Suivi pondéral, tour de taille et analyse multi-semaines (jamais d&apos;ajustement sur une seule pesée).
        </p>
      </div>

      {adj && (
        <div className="jismy-card-featured p-5 flex items-start gap-3">
          <TrendingUp className="h-5 w-5 text-jismy-blue shrink-0 mt-0.5" />
          <div className="text-xs space-y-1">
            <p className="font-bold text-jismy-text">Évaluation d&apos;ajustement nutritionnel</p>
            <p className="text-jismy-muted">{adj.message}</p>
            {adj.recommended_calorie_delta !== 0 && (
              <p className="font-bold text-jismy-blue-light">
                Suggestion : {adj.recommended_calorie_delta > 0 ? '+' : ''}
                {adj.recommended_calorie_delta} kcal/jour (nouvelle cible suggérée : {adj.suggested_calorie_target} kcal)
              </p>
            )}
          </div>
        </div>
      )}

      <div className="grid gap-6 lg:grid-cols-12">
        <form onSubmit={handleSubmit} className="jismy-card p-6 lg:col-span-4 space-y-4">
          <div className="flex items-center gap-2 font-bold text-jismy-text">
            <Scale className="h-5 w-5 text-jismy-blue" />
            <h2>Nouvelle mesure</h2>
          </div>
          {error && <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs text-red-400">{error}</div>}
          {savedMsg && <div className="rounded-xl jismy-badge p-3 text-xs font-semibold">{savedMsg}</div>}
          <div>
            <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Date</label>
            <input
              type="date"
              required
              value={form.recorded_date}
              onChange={(e) => setForm({ ...form, recorded_date: e.target.value })}
              className="jismy-input"
            />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Poids (kg)</label>
              <input
                type="number"
                step="0.1"
                required={!form.waist_cm}
                value={form.weight_kg}
                onChange={(e) => setForm({ ...form, weight_kg: e.target.value })}
                className="jismy-input"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Tour de taille (cm)</label>
              <input
                type="number"
                step="0.5"
                value={form.waist_cm}
                onChange={(e) => setForm({ ...form, waist_cm: e.target.value })}
                className="jismy-input"
              />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Énergie (1–5)</label>
              <input
                type="number"
                min={1}
                max={5}
                value={form.energy_level}
                onChange={(e) => setForm({ ...form, energy_level: Number(e.target.value) })}
                className="jismy-input"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Faim (1–5)</label>
              <input
                type="number"
                min={1}
                max={5}
                value={form.hunger_level}
                onChange={(e) => setForm({ ...form, hunger_level: Number(e.target.value) })}
                className="jismy-input"
              />
            </div>
          </div>
          <div>
            <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Adhérence au plan (%)</label>
            <input
              type="number"
              min={0}
              max={100}
              value={form.adherence_score}
              onChange={(e) => setForm({ ...form, adherence_score: Number(e.target.value) })}
              className="jismy-input"
            />
          </div>
          <button type="submit" disabled={saving} className="jismy-btn-primary w-full">
            {saving ? 'Enregistrement...' : 'Enregistrer la mesure'}
          </button>
        </form>

        <div className="lg:col-span-8 space-y-6">
          <div className="jismy-card p-6">
            <h2 className="text-base font-bold text-jismy-text mb-4">Évolution du poids (kg)</h2>
            <div className="h-60">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart data={history?.weight_history || []}>
                  <CartesianGrid strokeDasharray="3 3" stroke="var(--jismy-border)" />
                  <XAxis dataKey="recorded_date" tick={{ fontSize: 11, fill: 'var(--jismy-text-secondary)' }} />
                  <YAxis domain={['auto', 'auto']} tick={{ fontSize: 11, fill: 'var(--jismy-text-secondary)' }} />
                  <Tooltip
                    contentStyle={{
                      backgroundColor: 'var(--jismy-surface)',
                      borderColor: 'var(--jismy-border)',
                      color: 'var(--jismy-text-primary)',
                      borderRadius: '12px',
                    }}
                  />
                  <Line type="monotone" dataKey="weight_kg" stroke="var(--jismy-blue-primary)" strokeWidth={3} dot={{ r: 4, fill: 'var(--jismy-blue-primary)' }} />
                </LineChart>
              </ResponsiveContainer>
            </div>
          </div>

          <div className="jismy-card p-6">
            <h2 className="text-base font-bold text-jismy-text mb-4">Évolution du tour de taille (cm)</h2>
            <div className="h-52">
              <ResponsiveContainer width="100%" height="100%">
                <LineChart data={history?.waist_history || []}>
                  <CartesianGrid strokeDasharray="3 3" stroke="var(--jismy-border)" />
                  <XAxis dataKey="recorded_date" tick={{ fontSize: 11, fill: 'var(--jismy-text-secondary)' }} />
                  <YAxis domain={['auto', 'auto']} tick={{ fontSize: 11, fill: 'var(--jismy-text-secondary)' }} />
                  <Tooltip
                    contentStyle={{
                      backgroundColor: 'var(--jismy-surface)',
                      borderColor: 'var(--jismy-border)',
                      color: 'var(--jismy-text-primary)',
                      borderRadius: '12px',
                    }}
                  />
                  <Line type="monotone" dataKey="waist_cm" stroke="var(--jismy-blue-light)" strokeWidth={3} dot={{ r: 4, fill: 'var(--jismy-blue-light)' }} />
                </LineChart>
              </ResponsiveContainer>
            </div>
          </div>
        </div>
      </div>

      {/* Weekly Reports */}
      {reports.length > 0 && (
        <div className="jismy-card p-6 space-y-3">
          <h2 className="text-base font-bold text-jismy-text">Rapports hebdomadaires</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-xs text-start">
              <thead>
                <tr className="border-b border-jismy-border text-jismy-blue-light">
                  <th className="py-2 text-start">Semaine</th>
                  <th className="py-2 text-start">Poids moyen</th>
                  <th className="py-2 text-start">Tour de taille</th>
                  <th className="py-2 text-start">Calories/j</th>
                  <th className="py-2 text-start">Adhérence</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-jismy-border">
                {reports.map((r) => (
                  <tr key={r.yw}>
                    <td className="py-2.5 text-jismy-text font-semibold">{r.week_start} → {r.week_end}</td>
                    <td className="py-2.5 text-jismy-text">{r.avg_weight_kg} kg</td>
                    <td className="py-2.5 text-jismy-muted">{r.avg_waist_cm ? `${r.avg_waist_cm} cm` : '—'}</td>
                    <td className="py-2.5 text-jismy-muted">{r.avg_daily_calories ? `${r.avg_daily_calories} kcal` : '—'}</td>
                    <td className="py-2.5 text-jismy-blue-light font-semibold">{r.avg_adherence ? `${r.avg_adherence}%` : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  );
}
