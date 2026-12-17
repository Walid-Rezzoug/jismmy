import { useEffect, useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { searchFoods } from '../services/foodService';
import { addFoodLog, deleteFoodLog, getDailyTracking, updateFoodLog } from '../services/trackingService';
import { useLanguage } from '../hooks/useLanguage';
import { getLocalIsoDate, getLocalizedName } from '../utils/formatters';
import MacroProgressBar from '../components/MacroProgressBar';

export default function DailyTrackerPage() {
  const { t, lang } = useLanguage();
  const [date, setDate] = useState(() => getLocalIsoDate());
  const [summary, setSummary] = useState(null);
  const [query, setQuery] = useState('');
  const [suggestions, setSuggestions] = useState([]);
  const [selectedFood, setSelectedFood] = useState(null);
  const [quantityG, setQuantityG] = useState(150);
  const [cookingState, setCookingState] = useState('cooked');
  const [mealSlot, setMealSlot] = useState('lunch');
  const [error, setError] = useState('');

  const loadDay = async (d = date) => {
    setError('');
    try {
      const data = await getDailyTracking(d);
      setSummary(data);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de charger le journal quotidien.');
    }
  };

  useEffect(() => {
    loadDay(date);
  }, [date]);

  useEffect(() => {
    const timer = setTimeout(() => {
      if (query.trim().length >= 2) {
        searchFoods(query, '', false).then((res) => setSuggestions(res?.internal || [])).catch(() => {});
      } else {
        searchFoods('', '', false).then((res) => setSuggestions((res?.internal || []).slice(0, 8))).catch(() => {});
      }
    }, 250);
    return () => clearTimeout(timer);
  }, [query]);

  const handleAdd = async (e) => {
    e.preventDefault();
    if (!selectedFood) return;
    setError('');
    try {
      const updated = await addFoodLog({
        food_id: selectedFood.id,
        log_date: date,
        meal_slot: mealSlot,
        quantity_g: Number(quantityG),
        cooking_state: cookingState,
      });
      setSummary(updated);
      setSelectedFood(null);
      setQuery('');
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible d’ajouter cet aliment.');
    }
  };

  const handleEditQty = async (entry, newQty) => {
    if (!newQty || Number(newQty) < 1) return;
    setError('');
    try {
      const updated = await updateFoodLog(entry.id, { quantity_g: Number(newQty) });
      setSummary(updated);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de modifier la quantité.');
    }
  };

  const handleDelete = async (id) => {
    setError('');
    try {
      const updated = await deleteFoodLog(id);
      setSummary(updated);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de supprimer cette entrée.');
    }
  };

  const consumed = summary?.consumed || { calories: 0, protein_g: 0, carbs_g: 0, fat_g: 0 };
  const targets = summary?.targets;
  const remaining = summary?.remaining;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.tracking}</h1>
          <p className="text-sm text-jismy-muted">Enregistrez vos aliments consommés en grammes (cru ou cuit).</p>
        </div>
        <input
          type="date"
          value={date}
          onChange={(e) => setDate(e.target.value)}
          className="jismy-input w-44"
        />
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3.5 text-xs text-red-400">
          {error}
        </div>
      )}

      {/* Macro Progress Summary */}
      <div className="jismy-card p-6 space-y-4">
        <div className="grid gap-4 sm:grid-cols-4">
          <div>
            <p className="text-xs text-jismy-muted">{t.common.consumed}</p>
            <p className="text-2xl font-extrabold text-jismy-text">{Math.round(consumed.calories)} kcal</p>
          </div>
          <div>
            <p className="text-xs text-jismy-muted">{t.common.remaining}</p>
            <p className="text-2xl font-extrabold text-jismy-blue">
              {remaining ? `${Math.round(remaining.calories)} kcal` : '—'}
            </p>
          </div>
          <div>
            <p className="text-xs text-jismy-muted">Protéines restantes</p>
            <p className="text-xl font-bold text-jismy-text">{remaining ? `${Math.round(remaining.protein_g)} g` : '—'}</p>
          </div>
          <div>
            <p className="text-xs text-jismy-muted">Glucides / Lipides restants</p>
            <p className="text-sm font-bold text-jismy-blue-light mt-1">
              {remaining ? `${Math.round(remaining.carbs_g)}g G · ${Math.round(remaining.fat_g)}g L` : '—'}
            </p>
          </div>
        </div>

        {targets && (
          <div className="grid gap-4 sm:grid-cols-2 pt-2">
            <MacroProgressBar label={t.common.calories} consumed={consumed.calories} target={targets.calorie_target} unit="kcal" colorClass="jismy-selected-gradient" />
            <MacroProgressBar label={t.common.protein} consumed={consumed.protein_g} target={targets.protein_g} colorClass="bg-jismy-blue" />
            <MacroProgressBar label={t.common.carbs} consumed={consumed.carbs_g} target={targets.carbs_g} colorClass="bg-jismy-blue-light" />
            <MacroProgressBar label={t.common.fat} consumed={consumed.fat_g} target={targets.fat_g} colorClass="bg-jismy-blue-dark" />
          </div>
        )}
      </div>

      {/* Add Food Form */}
      <form onSubmit={handleAdd} className="jismy-card p-6 space-y-4">
        <h2 className="text-base font-bold text-jismy-text">Ajouter un aliment</h2>
        <div className="grid gap-3 md:grid-cols-12">
          <div className="md:col-span-5 relative">
            <input
              type="text"
              value={selectedFood ? getLocalizedName(selectedFood, lang) : query}
              onChange={(e) => {
                setSelectedFood(null);
                setQuery(e.target.value);
              }}
              placeholder="Rechercher un aliment (ex: poulet, riz, œuf)..."
              className="jismy-input"
            />
            {!selectedFood && suggestions.length > 0 && (
              <div className="mt-1 max-h-48 overflow-y-auto rounded-xl border border-jismy-border bg-jismy-bg shadow-lg divide-y divide-jismy-border">
                {suggestions.map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    onClick={() => {
                      setSelectedFood(s);
                      setQuantityG(Number(s.default_serving_g) || 100);
                      setCookingState(s.cooking_state || 'cooked');
                    }}
                    className="flex w-full items-center justify-between px-3 py-2 text-start text-xs hover:bg-jismy-elevated transition-colors"
                  >
                    <span className="font-semibold text-jismy-text">{getLocalizedName(s, lang)}</span>
                    <span className="text-jismy-blue-light">{Math.round(s.calories_per_100g)} kcal/100g</span>
                  </button>
                ))}
              </div>
            )}
          </div>

          <div className="md:col-span-2">
            <input
              type="number"
              min={1}
              max={5000}
              value={quantityG}
              onChange={(e) => setQuantityG(e.target.value)}
              className="jismy-input"
              placeholder="Grammes"
            />
          </div>

          <div className="md:col-span-2">
            <select value={cookingState} onChange={(e) => setCookingState(e.target.value)} className="jismy-input">
              <option value="raw">Cru</option>
              <option value="cooked">Cuit</option>
              <option value="ready">Prêt</option>
            </select>
          </div>

          <div className="md:col-span-2">
            <select value={mealSlot} onChange={(e) => setMealSlot(e.target.value)} className="jismy-input">
              {Object.entries(t.slots).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </select>
          </div>

          <div className="md:col-span-1">
            <button type="submit" disabled={!selectedFood} className="jismy-btn-primary w-full px-3">
              <Plus className="h-4 w-4" />
            </button>
          </div>
        </div>
      </form>

      {/* Meal History Entries */}
      <div className="jismy-card p-6 space-y-3">
        <h2 className="text-base font-bold text-jismy-text">Entrées du {date}</h2>
        {!summary?.entries?.length ? (
          <p className="text-sm text-jismy-muted py-4">Aucun aliment enregistré pour cette date.</p>
        ) : (
          <div className="divide-y divide-jismy-border">
            {summary.entries.map((entry) => (
              <div key={entry.id} className="py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div>
                  <span className="inline-block rounded-md jismy-badge px-2 py-0.5 text-[10px] font-bold me-2">
                    {t.slots[entry.meal_slot] || entry.meal_slot}
                  </span>
                  <span className="font-bold text-jismy-text text-sm">{getLocalizedName(entry, lang)}</span>
                  <p className="text-jismy-muted mt-0.5">
                    {Math.round(entry.calories)} kcal · P:{Math.round(entry.protein_g)}g · G:{Math.round(entry.carbs_g)}g · L:{Math.round(entry.fat_g)}g ({t.states[entry.cooking_state] || entry.cooking_state})
                  </p>
                </div>

                <div className="flex items-center gap-2">
                  <input
                    key={`${entry.id}-${entry.quantity_g}`}
                    type="number"
                    defaultValue={entry.quantity_g}
                    onBlur={(e) => {
                      if (Number(e.target.value) !== Number(entry.quantity_g)) {
                        handleEditQty(entry, e.target.value);
                      }
                    }}
                    className="jismy-input w-20 py-1.5 text-xs"
                  />
                  <span className="text-jismy-muted">g</span>
                  <button
                    type="button"
                    onClick={() => handleDelete(entry.id)}
                    className="rounded-lg p-2 text-red-400 hover:bg-red-500/10 transition-colors"
                    title="Supprimer"
                  >
                    <Trash2 className="h-4 w-4" />
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
