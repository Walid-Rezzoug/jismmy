import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, CalendarDays, Clock, Flame, Scale, Sparkles, Target, UtensilsCrossed } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { getDashboardData } from '../services/nutritionService';
import { generateMealPlan } from '../services/mealService';
import { useLanguage } from '../hooks/useLanguage';
import { getLocalizedMealName, getLocalizedName } from '../utils/formatters';
import MacroProgressBar from '../components/MacroProgressBar';

export default function DashboardPage() {
  const { t, lang } = useLanguage();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [generating, setGenerating] = useState(false);
  const [error, setError] = useState('');

  const loadDashboard = async () => {
    setLoading(true);
    setError('');
    try {
      const res = await getDashboardData();
      setData(res);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de charger le tableau de bord.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadDashboard();
  }, []);

  const handleGeneratePlan = async () => {
    setGenerating(true);
    setError('');
    try {
      await generateMealPlan();
      await loadDashboard();
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de générer le plan.');
    } finally {
      setGenerating(false);
    }
  };

  if (loading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <div className="h-9 w-9 animate-spin rounded-full border-4 border-jismy-blue border-t-transparent" />
      </div>
    );
  }

  const targets = data?.targets;
  const consumed = data?.today_consumed || { calories: 0, protein_g: 0, carbs_g: 0, fat_g: 0 };
  const remaining = data?.today_remaining;
  const profile = data?.profile;
  const nextMeal = data?.next_meal;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-jismy-text">
            Bonjour, <span className="text-jismy-blue">{data?.user?.first_name}</span>
          </h1>
          <p className="text-sm text-jismy-muted">
            {profile?.goal ? t.goals[profile.goal] : 'Complétez votre questionnaire pour démarrer'} · {data?.today}
          </p>
        </div>

        <div className="flex flex-wrap gap-2.5">
          {!profile?.onboarding_completed && (
            <Link to="/onboarding" className="jismy-btn-primary">
              Compléter le quiz
            </Link>
          )}
          <Link to="/tracking" className="jismy-btn-secondary">
            + Ajouter un aliment
          </Link>
          <button
            type="button"
            onClick={handleGeneratePlan}
            disabled={generating || !targets}
            className="jismy-btn-navy"
          >
            <Sparkles className="h-4 w-4 text-jismy-blue" />
            <span>{generating ? 'Génération...' : data?.has_active_meal_plan ? 'Régénérer le plan' : 'Générer plan 7j'}</span>
          </button>
        </div>
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-xs text-red-400">
          {error}
        </div>
      )}

      {profile?.clinical_care_flag && (
        <div className="flex items-start gap-3 rounded-2xl border border-jismy-blue/30 bg-jismy-blue/10 p-4 text-xs text-jismy-text">
          <AlertTriangle className="h-5 w-5 shrink-0 text-jismy-blue-light" />
          <p>
            Votre profil comporte un indicateur de suivi clinique. Jismy maintient vos besoins estimés sans restriction agressive ; validez votre alimentation avec un professionnel de santé.
          </p>
        </div>
      )}

      {/* Overview Cards */}
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div className="jismy-card-featured p-5">
          <div className="flex items-center justify-between text-xs text-jismy-blue-light font-semibold">
            <span>{t.common.target}</span>
            <Flame className="h-4 w-4 text-jismy-blue" />
          </div>
          <p className="mt-2 text-3xl font-extrabold text-jismy-text">{targets ? `${targets.calorie_target} kcal` : '—'}</p>
          <p className="mt-1 text-xs text-jismy-blue-light">
            {remaining ? `${Math.round(remaining.calories)} kcal restantes` : 'Quiz requis'}
          </p>
        </div>

        <div className="jismy-card p-5">
          <div className="flex items-center justify-between text-xs text-jismy-muted">
            <span>{t.common.consumed} aujourd&apos;hui</span>
            <UtensilsCrossed className="h-4 w-4 text-jismy-blue" />
          </div>
          <p className="mt-2 text-3xl font-extrabold text-jismy-text">{Math.round(consumed.calories)} kcal</p>
          <p className="mt-1 text-xs text-jismy-muted">
            Protéines: {Math.round(consumed.protein_g)}g / {targets?.protein_g || 0}g
          </p>
        </div>

        <div className="jismy-card p-5">
          <div className="flex items-center justify-between text-xs text-jismy-muted">
            <span>Poids actuel</span>
            <Scale className="h-4 w-4 text-jismy-blue" />
          </div>
          <p className="mt-2 text-3xl font-extrabold text-jismy-text">
            {profile?.current_weight_kg ? `${profile.current_weight_kg} kg` : '—'}
          </p>
          <p className="mt-1 text-xs text-jismy-muted">
            {profile?.target_weight_kg ? `Cible: ${profile.target_weight_kg} kg` : 'Aucun poids cible fixé'}
          </p>
        </div>

        <div className="jismy-card p-5">
          <div className="flex items-center justify-between text-xs text-jismy-muted">
            <span>TDEE estimé</span>
            <Target className="h-4 w-4 text-jismy-blue" />
          </div>
          <p className="mt-2 text-3xl font-extrabold text-jismy-text">
            {targets ? `${Math.round(targets.tdee)} kcal` : '—'}
          </p>
          <p className="mt-1 text-xs text-jismy-muted">
            BMR: {targets ? `${Math.round(targets.bmr)} kcal` : '—'}
          </p>
        </div>
      </div>

      {/* Macro Progress + Weekly Calorie Chart */}
      <div className="grid gap-6 lg:grid-cols-12">
        <div className="jismy-card p-6 lg:col-span-5 space-y-5">
          <div className="flex items-center justify-between">
            <h2 className="text-base font-bold text-jismy-text">Progression des macros du jour</h2>
            <Link to="/tracking" className="text-xs font-semibold text-jismy-blue hover:text-jismy-blue-light hover:underline">
              Journal →
            </Link>
          </div>
          {targets ? (
            <div className="space-y-4">
              <MacroProgressBar
                label={t.common.calories}
                consumed={consumed.calories}
                target={targets.calorie_target}
                unit="kcal"
                colorClass="jismy-selected-gradient"
              />
              <MacroProgressBar
                label={t.common.protein}
                consumed={consumed.protein_g}
                target={targets.protein_g}
                colorClass="bg-jismy-blue"
              />
              <MacroProgressBar
                label={t.common.carbs}
                consumed={consumed.carbs_g}
                target={targets.carbs_g}
                colorClass="bg-jismy-blue-light"
              />
              <MacroProgressBar
                label={t.common.fat}
                consumed={consumed.fat_g}
                target={targets.fat_g}
                colorClass="bg-jismy-blue-dark"
              />
            </div>
          ) : (
            <p className="text-sm text-jismy-muted">Complétez votre profil pour afficher vos cibles.</p>
          )}
        </div>

        <div className="jismy-card p-6 lg:col-span-7">
          <h2 className="text-base font-bold text-jismy-text mb-4">Calories consommées (7 derniers jours)</h2>
          <div className="h-64 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={data?.weekly_calories || []}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--jismy-border)" />
                <XAxis dataKey="date" tick={{ fontSize: 11, fill: 'var(--jismy-text-secondary)' }} tickFormatter={(v) => v.slice(5)} />
                <YAxis tick={{ fontSize: 11, fill: 'var(--jismy-text-secondary)' }} />
                <Tooltip
                  contentStyle={{
                    backgroundColor: 'var(--jismy-surface)',
                    borderColor: 'var(--jismy-border)',
                    color: 'var(--jismy-text-primary)',
                    borderRadius: '12px',
                  }}
                />
                <Bar dataKey="calories" fill="var(--jismy-blue-primary)" radius={[8, 8, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>
      </div>

      {/* Next Meal Highlight */}
      {nextMeal && (
        <div className="jismy-card-featured p-5 flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-jismy-blue/15 text-jismy-blue">
              <Clock className="h-5 w-5" />
            </div>
            <div>
              <p className="text-[11px] font-bold uppercase tracking-wide text-jismy-blue-light">
                Prochain repas recommandé · {String(nextMeal.recommended_time).slice(0, 5)}
              </p>
              <p className="text-base font-extrabold text-jismy-text">{getLocalizedMealName(nextMeal, lang)}</p>
            </div>
          </div>
          <div className="flex items-center gap-3">
            <span className="rounded-xl jismy-badge px-3 py-1.5 text-xs font-bold">
              {Math.round(nextMeal.total_calories)} kcal · P {Math.round(nextMeal.total_protein_g)}g
            </span>
            <Link to="/meals" className="jismy-btn-secondary py-2 text-xs">
              Détails
            </Link>
          </div>
        </div>
      )}

      {/* Today's Planned Meals */}
      <div className="jismy-card p-6 space-y-4">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <CalendarDays className="h-5 w-5 text-jismy-blue" />
            <h2 className="text-base font-bold text-jismy-text">Repas prévus aujourd&apos;hui</h2>
          </div>
          <Link to="/meals" className="text-xs font-semibold text-jismy-blue hover:text-jismy-blue-light hover:underline">
            Voir le plan 7 jours →
          </Link>
        </div>

        {data?.today_meals?.length > 0 ? (
          <div className="grid gap-4 md:grid-cols-2">
            {data.today_meals.map((meal) => (
              <div key={meal.id} className="rounded-2xl border border-jismy-border bg-jismy-bg/60 p-4 space-y-2.5">
                <div className="flex items-center justify-between">
                  <div>
                    <h3 className="text-sm font-bold text-jismy-text">{getLocalizedMealName(meal, lang)}</h3>
                    <p className="text-xs text-jismy-muted">{String(meal.recommended_time).slice(0, 5)}</p>
                  </div>
                  <span className="rounded-lg jismy-badge px-2.5 py-1 text-xs font-bold">
                    {Math.round(meal.total_calories)} kcal
                  </span>
                </div>
                <ul className="space-y-1 text-xs text-jismy-muted">
                  {meal.items?.map((item) => (
                    <li key={item.id} className="flex justify-between">
                      <span>
                        {getLocalizedName(item, lang)} ({item.quantity_g}g {t.states[item.cooking_state] || item.cooking_state})
                      </span>
                      <span className="font-semibold text-jismy-text">{Math.round(item.calories)} kcal</span>
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </div>
        ) : (
          <div className="rounded-2xl border border-dashed border-jismy-border p-8 text-center text-sm text-jismy-muted">
            Aucun plan actif pour le moment. Cliquez sur &quot;Générer plan 7j&quot; pour créer votre programme personnalisé.
          </div>
        )}
      </div>
    </div>
  );
}
