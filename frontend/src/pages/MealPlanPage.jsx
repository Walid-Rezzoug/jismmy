import { useEffect, useState } from 'react';
import { RefreshCw, Repeat, Sparkles, Trash2, X } from 'lucide-react';
import {
  deleteMeal,
  generateMealPlan,
  getMealPlan,
  getMealSubstitutes,
  substituteMealItem,
  updateMealPlanItem,
} from '../services/mealService';
import { useLanguage } from '../hooks/useLanguage';
import { getLocalizedMealName, getLocalizedName } from '../utils/formatters';

export default function MealPlanPage() {
  const { t, lang } = useLanguage();
  const [plan, setPlan] = useState(null);
  const [activeDay, setActiveDay] = useState(1);
  const [loading, setLoading] = useState(true);
  const [generating, setGenerating] = useState(false);

  const [subItem, setSubItem] = useState(null);
  const [substitutes, setSubstitutes] = useState([]);
  const [loadingSubs, setLoadingSubs] = useState(false);
  const [error, setError] = useState('');

  const loadPlan = async () => {
    setLoading(true);
    setError('');
    try {
      const data = await getMealPlan();
      setPlan(data);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de charger le plan.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    loadPlan();
  }, []);

  const handleGenerate = async () => {
    setError('');
    setGenerating(true);
    try {
      const data = await generateMealPlan();
      setPlan(data);
      setActiveDay(1);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de générer le plan');
    } finally {
      setGenerating(false);
    }
  };

  const openSubstituteModal = async (item) => {
    setSubItem(item);
    setLoadingSubs(true);
    setError('');
    try {
      const subs = await getMealSubstitutes(item.id);
      setSubstitutes(subs || []);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de charger les substitutions.');
      setSubstitutes([]);
    } finally {
      setLoadingSubs(false);
    }
  };

  const applySubstitute = async (newFoodId) => {
    if (!subItem) return;
    setError('');
    try {
      const updated = await substituteMealItem(subItem.id, newFoodId);
      setPlan(updated);
      setSubItem(null);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de remplacer cet aliment.');
    }
  };

  const handleItemQtyUpdate = async (item, newQty) => {
    const qty = Number(newQty);
    if (!qty || qty < 5 || qty === Number(item.quantity_g)) return;
    setError('');
    try {
      const updated = await updateMealPlanItem(item.id, qty);
      setPlan(updated);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de modifier la quantité.');
    }
  };

  const handleDeleteMeal = async (mealId) => {
    setError('');
    try {
      await deleteMeal(mealId);
      await loadPlan();
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de supprimer le repas.');
    }
  };

  if (loading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <div className="h-9 w-9 animate-spin rounded-full border-4 border-jismy-blue border-t-transparent" />
      </div>
    );
  }

  const currentDay = plan?.days?.find((d) => d.day_number === activeDay) || plan?.days?.[0];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.meals}</h1>
          <p className="text-sm text-jismy-muted">
            Quantités exactes (cru/cuit), macros calculés par aliment, édition et substitutions équivalentes.
          </p>
        </div>

        <button type="button" onClick={handleGenerate} disabled={generating} className="jismy-btn-primary">
          <RefreshCw className={`h-4 w-4 ${generating ? 'animate-spin' : ''}`} />
          <span>{generating ? 'Génération...' : plan ? 'Régénérer le plan 7 jours' : 'Générer mon plan 7 jours'}</span>
        </button>
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-xs text-red-400">{error}</div>
      )}

      {!plan ? (
        <div className="jismy-card p-10 text-center space-y-4">
          <Sparkles className="h-10 w-10 text-jismy-blue mx-auto" />
          <h2 className="text-lg font-bold text-jismy-text">Aucun plan alimentaire actif</h2>
          <p className="text-sm text-jismy-muted max-w-md mx-auto">
            Générez votre programme personnalisé sur 7 jours adapté à vos cibles caloriques, allergies et budget.
          </p>
          <button type="button" onClick={handleGenerate} disabled={generating} className="jismy-btn-primary">
            Générer maintenant
          </button>
        </div>
      ) : (
        <>
          {/* Day selector */}
          <div className="flex gap-2 overflow-x-auto pb-1">
            {plan.days.map((d) => (
              <button
                key={d.day_number}
                type="button"
                onClick={() => setActiveDay(d.day_number)}
                className={`shrink-0 rounded-xl px-4 py-2.5 text-xs font-bold transition-all ${
                  activeDay === d.day_number
                    ? 'jismy-selected-gradient text-white'
                    : 'bg-jismy-surface border border-jismy-border text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-blue-light'
                }`}
              >
                Jour {d.day_number} · {d.meal_date?.slice(5)}
              </button>
            ))}
          </div>

          {currentDay && (
            <div className="space-y-4">
              {/* Day totals */}
              <div className="jismy-card-featured p-4 flex flex-wrap items-center justify-between gap-4">
                <div>
                  <p className="text-xs text-jismy-blue-light font-semibold">Total du Jour {currentDay.day_number}</p>
                  <p className="text-xl font-extrabold text-jismy-text">{Math.round(currentDay.totals.calories)} kcal</p>
                </div>
                <div className="flex flex-wrap gap-4 text-xs font-semibold">
                  <span className="text-jismy-blue">Protéines: {Math.round(currentDay.totals.protein_g)} g</span>
                  <span className="text-jismy-blue-light">Glucides: {Math.round(currentDay.totals.carbs_g)} g</span>
                  <span className="text-jismy-text">Lipides: {Math.round(currentDay.totals.fat_g)} g</span>
                </div>
              </div>

              <div className="grid gap-4 md:grid-cols-2">
                {currentDay.meals.map((meal) => (
                  <div key={meal.id} className="jismy-card p-5 space-y-4">
                    <div className="flex items-center justify-between border-b border-jismy-border pb-3">
                      <div>
                        <h3 className="text-base font-bold text-jismy-text">{getLocalizedMealName(meal, lang)}</h3>
                        <p className="text-xs text-jismy-muted">Heure recommandée : {String(meal.recommended_time).slice(0, 5)}</p>
                      </div>
                      <div className="flex items-center gap-2">
                        <div className="text-end">
                          <span className="rounded-lg jismy-badge px-2.5 py-1 text-xs font-bold">
                            {Math.round(meal.total_calories)} kcal
                          </span>
                          <p className="text-[11px] text-jismy-muted mt-1">
                            P {Math.round(meal.total_protein_g)}g · G {Math.round(meal.total_carbs_g)}g · L {Math.round(meal.total_fat_g)}g
                          </p>
                        </div>
                        <button
                          type="button"
                          onClick={() => handleDeleteMeal(meal.id)}
                          title="Supprimer ce repas"
                          className="rounded-lg p-1.5 text-red-400 hover:bg-red-500/10 transition-colors"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </div>
                    </div>

                    <div className="space-y-2.5">
                      {meal.items.map((item) => (
                        <div
                          key={item.id}
                          className="flex items-center justify-between gap-2 rounded-xl border border-jismy-border bg-jismy-bg/60 p-3 text-xs"
                        >
                          <div className="min-w-0 flex-1">
                            <p className="font-bold text-jismy-text truncate">{getLocalizedName(item, lang)}</p>
                            <div className="flex flex-wrap items-center gap-1.5 text-jismy-muted mt-1">
                              <input
                                key={`${item.id}-${item.quantity_g}`}
                                type="number"
                                min={5}
                                max={2000}
                                defaultValue={item.quantity_g}
                                onBlur={(e) => handleItemQtyUpdate(item, e.target.value)}
                                className="jismy-input w-16 py-0.5 px-1.5 text-[11px]"
                              />
                              <span>
                                g ({t.states[item.cooking_state] || item.cooking_state}) · {Math.round(item.calories)} kcal · P:{Math.round(item.protein_g)}g G:{Math.round(item.carbs_g)}g L:{Math.round(item.fat_g)}g
                              </span>
                            </div>
                          </div>
                          <button
                            type="button"
                            onClick={() => openSubstituteModal(item)}
                            title="Remplacer cet aliment"
                            className="shrink-0 inline-flex items-center gap-1 rounded-lg border border-jismy-blue/60 bg-transparent px-2.5 py-1.5 text-[11px] font-semibold text-jismy-text hover:bg-jismy-blue/15 hover:border-jismy-blue-light hover:text-jismy-blue-light transition-colors"
                          >
                            <Repeat className="h-3.5 w-3.5 text-jismy-blue" />
                            <span>Remplacer</span>
                          </button>
                        </div>
                      ))}
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}
        </>
      )}

      {/* Substitution Modal */}
      {subItem && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-jismy-bg/75 backdrop-blur-sm p-4">
          <div className="jismy-card w-full max-w-lg p-6 space-y-4">
            <div className="flex items-center justify-between">
              <h3 className="text-base font-bold text-jismy-text">
                Remplacer : {getLocalizedName(subItem, lang)} ({Math.round(subItem.calories)} kcal)
              </h3>
              <button type="button" onClick={() => setSubItem(null)} className="p-1 text-jismy-muted hover:text-jismy-blue-light">
                <X className="h-5 w-5" />
              </button>
            </div>

            {loadingSubs ? (
              <p className="text-xs text-jismy-muted py-4">Recherche d&apos;équivalents nutritionnels...</p>
            ) : substitutes.length === 0 ? (
              <p className="text-xs text-jismy-muted py-4">Aucun équivalent compatible trouvé.</p>
            ) : (
              <div className="space-y-2 max-h-80 overflow-y-auto">
                {substitutes.map((s) => (
                  <button
                    key={s.food.id}
                    type="button"
                    onClick={() => applySubstitute(s.food.id)}
                    className="flex w-full items-center justify-between rounded-xl border border-jismy-border bg-jismy-bg/60 p-3 text-start text-xs hover:border-jismy-blue hover:bg-jismy-blue/10 transition-all"
                  >
                    <div>
                      <p className="font-bold text-jismy-text">{getLocalizedName(s.food, lang)}</p>
                      <p className="text-jismy-muted">
                        {s.equivalent_quantity_g} g ({t.states[s.cooking_state] || s.cooking_state})
                      </p>
                    </div>
                    <div className="text-end font-semibold text-jismy-blue-light">
                      <p>{Math.round(s.calories)} kcal</p>
                      <p className="text-[11px] text-jismy-muted">P:{Math.round(s.protein_g)}g</p>
                    </div>
                  </button>
                ))}
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
