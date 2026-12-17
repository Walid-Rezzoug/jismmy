import { useEffect, useState } from 'react';
import { Calculator, CheckCircle2, Info } from 'lucide-react';
import { calculateNutrition, getNutritionTargets } from '../services/nutritionService';
import { useAuth } from '../hooks/useAuth';
import { useLanguage } from '../hooks/useLanguage';

export default function NutritionPage() {
  const { profile } = useAuth();
  const { t } = useLanguage();

  const [form, setForm] = useState({
    age: 26,
    biological_sex: 'male',
    height_cm: 175,
    weight_kg: 76,
    activity_level: 'moderately_active',
    goal: 'recomposition',
    body_type_self_desc: 'average',
  });
  const [result, setResult] = useState(null);
  const [savedBanner, setSavedBanner] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    getNutritionTargets()
      .then((target) => {
        if (target) setResult(target);
      })
      .catch(() => {});

    if (profile) {
      setForm({
        age: profile.age || 26,
        biological_sex: profile.biological_sex || 'male',
        height_cm: Number(profile.height_cm) || 175,
        weight_kg: Number(profile.current_weight_kg) || 76,
        activity_level: profile.activity_level || 'moderately_active',
        goal: profile.goal || 'recomposition',
        body_type_self_desc: profile.body_type_self_desc || 'average',
      });
    }
  }, [profile]);

  const handleCalculate = async (save = false) => {
    setLoading(true);
    setSavedBanner(false);
    setError('');
    try {
      const data = await calculateNutrition({ ...form, save });
      setResult(data);
      if (save) setSavedBanner(true);
    } catch (err) {
      setError(err.friendlyMessage || 'Erreur lors du calcul');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.nutrition}</h1>
        <p className="text-sm text-jismy-muted">
          Tous les calculs (IMC, BMR Mifflin-St Jeor, TDEE, Macros) sont exécutés exclusivement par le moteur PHP.
        </p>
      </div>

      <div className="grid gap-6 lg:grid-cols-12">
        <div className="jismy-card p-6 lg:col-span-5 space-y-4">
          <div className="flex items-center gap-2 font-bold text-jismy-text">
            <Calculator className="h-5 w-5 text-jismy-blue" />
            <h2>Paramètres métaboliques</h2>
          </div>

          {error && (
            <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs text-red-400">{error}</div>
          )}

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Âge</label>
              <input
                type="number"
                className="jismy-input"
                value={form.age}
                onChange={(e) => setForm({ ...form, age: Number(e.target.value) })}
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Sexe</label>
              <select
                className="jismy-input"
                value={form.biological_sex}
                onChange={(e) => setForm({ ...form, biological_sex: e.target.value })}
              >
                <option value="male">Homme</option>
                <option value="female">Femme</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Taille (cm)</label>
              <input
                type="number"
                className="jismy-input"
                value={form.height_cm}
                onChange={(e) => setForm({ ...form, height_cm: Number(e.target.value) })}
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Poids (kg)</label>
              <input
                type="number"
                step="0.1"
                className="jismy-input"
                value={form.weight_kg}
                onChange={(e) => setForm({ ...form, weight_kg: Number(e.target.value) })}
              />
            </div>
          </div>

          <div>
            <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Niveau d&apos;activité</label>
            <select
              className="jismy-input"
              value={form.activity_level}
              onChange={(e) => setForm({ ...form, activity_level: e.target.value })}
            >
              {Object.entries(t.activity).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Objectif</label>
            <select
              className="jismy-input"
              value={form.goal}
              onChange={(e) => setForm({ ...form, goal: e.target.value })}
            >
              {Object.entries(t.goals).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </div>

          <div className="flex flex-wrap gap-2.5 pt-2">
            <button type="button" disabled={loading} onClick={() => handleCalculate(false)} className="jismy-btn-secondary flex-1">
              Simuler
            </button>
            <button type="button" disabled={loading} onClick={() => handleCalculate(true)} className="jismy-btn-primary flex-1">
              Calculer & Appliquer
            </button>
          </div>

          {savedBanner && (
            <div className="flex items-center gap-2 rounded-xl jismy-badge p-3 text-xs font-semibold">
              <CheckCircle2 className="h-4 w-4 text-jismy-blue" />
              <span>Nouvelles cibles enregistrées en base de données.</span>
            </div>
          )}
        </div>

        <div className="jismy-card p-6 lg:col-span-7 space-y-5">
          <h2 className="text-base font-bold text-jismy-text">Résultats calculés par le backend</h2>
          {result ? (
            <>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="jismy-card-featured p-4">
                  <p className="text-xs text-jismy-blue-light font-semibold">Cible calorique</p>
                  <p className="text-2xl font-extrabold text-jismy-text mt-1">{result.calorie_target} kcal</p>
                  <p className="text-[11px] text-jismy-blue-light mt-1">
                    {result.deficit_or_surplus_kcal >= 0 ? '+' : ''}
                    {result.deficit_or_surplus_kcal} kcal vs TDEE
                  </p>
                </div>
                <div className="rounded-2xl bg-jismy-bg/60 border border-jismy-border p-4">
                  <p className="text-xs text-jismy-muted">BMR (Mifflin-St Jeor)</p>
                  <p className="text-2xl font-extrabold text-jismy-text mt-1">{Math.round(result.bmr)} kcal</p>
                  <p className="text-[11px] text-jismy-muted mt-1">Facteur: x{result.activity_factor}</p>
                </div>
                <div className="rounded-2xl bg-jismy-bg/60 border border-jismy-border p-4">
                  <p className="text-xs text-jismy-muted">TDEE estimé</p>
                  <p className="text-2xl font-extrabold text-jismy-text mt-1">{Math.round(result.tdee)} kcal</p>
                  <p className="text-[11px] text-jismy-muted mt-1">IMC: {result.bmi} ({result.bmi_category})</p>
                </div>
              </div>

              <div className="grid gap-3 sm:grid-cols-4">
                <div className="rounded-xl border border-jismy-blue/30 bg-jismy-blue/10 p-3.5">
                  <p className="text-xs text-jismy-blue-light font-semibold">Protéines</p>
                  <p className="text-xl font-extrabold text-jismy-text">{result.protein_g} g</p>
                  <p className="text-[11px] text-jismy-blue-light">{result.protein_g * 4} kcal</p>
                </div>
                <div className="rounded-xl border border-jismy-border bg-jismy-bg/60 p-3.5">
                  <p className="text-xs text-jismy-blue-light font-semibold">Glucides</p>
                  <p className="text-xl font-extrabold text-jismy-text">{result.carbs_g} g</p>
                  <p className="text-[11px] text-jismy-muted">{result.carbs_g * 4} kcal</p>
                </div>
                <div className="rounded-xl border border-jismy-border bg-jismy-bg/60 p-3.5">
                  <p className="text-xs text-jismy-blue-light font-semibold">Lipides</p>
                  <p className="text-xl font-extrabold text-jismy-text">{result.fat_g} g</p>
                  <p className="text-[11px] text-jismy-muted">{result.fat_g * 9} kcal</p>
                </div>
                <div className="rounded-xl border border-jismy-border bg-jismy-bg/60 p-3.5">
                  <p className="text-xs text-jismy-muted font-semibold">Fibres</p>
                  <p className="text-xl font-extrabold text-jismy-text">{result.fiber_g} g</p>
                  <p className="text-[11px] text-jismy-muted">Recommandé</p>
                </div>
              </div>

              {result.explanation && (
                <div className="rounded-xl border border-jismy-blue/30 bg-jismy-blue/10 p-3.5 text-xs text-jismy-text">
                  {result.explanation}
                </div>
              )}

              <div className="flex items-start gap-2.5 rounded-xl bg-jismy-bg/60 border border-jismy-border p-3.5 text-xs text-jismy-muted">
                <Info className="h-4 w-4 shrink-0 text-jismy-blue mt-0.5" />
                <p>{result.bmi_disclaimer}</p>
              </div>
            </>
          ) : (
            <p className="text-sm text-jismy-muted">Lancez un calcul pour afficher vos besoins estimés.</p>
          )}
        </div>
      </div>
    </div>
  );
}
