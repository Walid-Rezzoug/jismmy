import { useEffect, useState } from 'react';
import { Plus, Search } from 'lucide-react';
import { createCustomFood, getFoodCategories, importExternalFood, searchFoods } from '../services/foodService';
import { addFoodLog } from '../services/trackingService';
import { useLanguage } from '../hooks/useLanguage';
import { getLocalIsoDate, getLocalizedName } from '../utils/formatters';

export default function FoodDatabasePage() {
  const { t, lang } = useLanguage();
  const [query, setQuery] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [categories, setCategories] = useState([]);
  const [results, setResults] = useState({ internal: [], usda: [], open_food_facts: [] });
  const [loading, setLoading] = useState(false);

  const [selectedFood, setSelectedFood] = useState(null);
  const [qty, setQty] = useState(100);
  const [state, setState] = useState('cooked');
  const [mealSlot, setMealSlot] = useState('lunch');
  const [loggedMsg, setLoggedMsg] = useState('');
  const [error, setError] = useState('');

  const [showCustomModal, setShowCustomModal] = useState(false);
  const [customFood, setCustomFood] = useState({
    name_fr: '',
    category_id: '',
    calories_per_100g: 100,
    protein_per_100g: 10,
    carbs_per_100g: 10,
    fat_per_100g: 2,
    cooking_state: 'cooked',
  });

  useEffect(() => {
    getFoodCategories().then(setCategories).catch(() => {});
    handleSearch('', '');
  }, []);

  const handleSearch = async (q = query, cat = categoryId) => {
    setLoading(true);
    setError('');
    try {
      const data = await searchFoods(q, cat, true);
      setResults(data || { internal: [], usda: [], open_food_facts: [] });
    } catch (err) {
      setError(err.friendlyMessage || 'Erreur lors de la recherche alimentaire.');
    } finally {
      setLoading(false);
    }
  };

  const handleQuickLog = async (e) => {
    e.preventDefault();
    if (!selectedFood) return;
    setLoggedMsg('');
    setError('');

    try {
      let foodId = selectedFood.id;
      if (!foodId) {
        const imported = await importExternalFood(selectedFood);
        foodId = imported.id;
      }

      await addFoodLog({
        food_id: foodId,
        log_date: getLocalIsoDate(),
        meal_slot: mealSlot,
        quantity_g: Number(qty),
        cooking_state: state,
      });
      setLoggedMsg('Aliment ajouté au journal du jour.');
      setSelectedFood(null);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible d’ajouter cet aliment.');
    }
  };

  const handleCreateCustom = async (e) => {
    e.preventDefault();
    setError('');
    try {
      await createCustomFood(customFood);
      setShowCustomModal(false);
      setCustomFood({
        name_fr: '',
        category_id: '',
        calories_per_100g: 100,
        protein_per_100g: 10,
        carbs_per_100g: 10,
        fat_per_100g: 2,
        cooking_state: 'cooked',
      });
      setLoggedMsg('Aliment personnalisé enregistré dans la base.');
      handleSearch(query, categoryId);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de créer cet aliment.');
    }
  };

  const combinedList = [
    ...(results.internal || []),
    ...(results.usda || []),
    ...(results.open_food_facts || []),
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.foods}</h1>
          <p className="text-sm text-jismy-muted">
            Base interne vérifiée + recherche en temps réel USDA FoodData Central & Open Food Facts (mise en cache PHP).
          </p>
        </div>
        <button type="button" onClick={() => setShowCustomModal(true)} className="jismy-btn-secondary">
          <Plus className="h-4 w-4 text-jismy-blue" />
          <span>Créer un aliment</span>
        </button>
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3.5 text-xs text-red-400">
          {error}
        </div>
      )}

      {loggedMsg && (
        <div className="rounded-xl jismy-badge p-3.5 text-xs font-semibold">
          {loggedMsg}
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          handleSearch();
        }}
        className="jismy-card p-4 flex flex-wrap gap-3"
      >
        <div className="relative flex-1 min-w-[220px]">
          <Search className="h-4 w-4 text-jismy-muted absolute start-3.5 top-3" />
          <input
            type="text"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Poulet, riz, avoine, sardines, yaourt..."
            className="jismy-input ps-10"
          />
        </div>
        <select
          value={categoryId}
          onChange={(e) => {
            setCategoryId(e.target.value);
            handleSearch(query, e.target.value);
          }}
          className="jismy-input w-full sm:w-52"
        >
          <option value="">Toutes catégories</option>
          {categories.map((c) => (
            <option key={c.id} value={c.id}>
              {getLocalizedName(c, lang)}
            </option>
          ))}
        </select>
        <button type="submit" disabled={loading} className="jismy-btn-primary">
          {loading ? 'Recherche...' : 'Rechercher'}
        </button>
      </form>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {combinedList.map((f, idx) => (
          <div key={f.id || f.external_id || idx} className="jismy-card p-4 flex flex-col justify-between space-y-3">
            <div>
              <div className="flex items-start justify-between gap-2">
                <h3 className="text-sm font-bold text-jismy-text">{getLocalizedName(f, lang)}</h3>
                <span className="rounded-md jismy-badge px-2 py-0.5 text-[10px] font-bold uppercase">
                  {f.source}
                </span>
              </div>
              <p className="text-xs text-jismy-muted mt-0.5">
                Pour 100g ({t.states[f.cooking_state] || f.cooking_state})
                {f.is_estimated ? ' · Estimé' : ''}
              </p>
            </div>

            <div className="grid grid-cols-4 gap-1.5 rounded-xl border border-jismy-border bg-jismy-bg/60 p-2.5 text-center text-[11px]">
              <div>
                <p className="text-jismy-muted">Kcal</p>
                <p className="font-bold text-jismy-text">{Math.round(f.calories_per_100g)}</p>
              </div>
              <div>
                <p className="text-jismy-muted">Prot</p>
                <p className="font-bold text-jismy-blue">{f.protein_per_100g}g</p>
              </div>
              <div>
                <p className="text-jismy-muted">Gluc</p>
                <p className="font-bold text-jismy-blue-light">{f.carbs_per_100g}g</p>
              </div>
              <div>
                <p className="text-jismy-muted">Lip</p>
                <p className="font-bold text-jismy-text">{f.fat_per_100g}g</p>
              </div>
            </div>

            <button
              type="button"
              onClick={() => {
                setSelectedFood(f);
                setQty(Number(f.default_serving_g) || 100);
                setState(f.cooking_state || 'ready');
              }}
              className="jismy-btn-secondary w-full py-2 text-xs"
            >
              <Plus className="h-3.5 w-3.5 text-jismy-blue" />
              <span>Ajouter au journal</span>
            </button>
          </div>
        ))}
      </div>

      {selectedFood && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-jismy-bg/75 backdrop-blur-sm p-4">
          <form onSubmit={handleQuickLog} className="jismy-card w-full max-w-md p-6 space-y-4">
            <h3 className="text-base font-bold text-jismy-text">{getLocalizedName(selectedFood, lang)}</h3>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Quantité (g)</label>
                <input
                  type="number"
                  min={1}
                  max={5000}
                  value={qty}
                  onChange={(e) => setQty(e.target.value)}
                  className="jismy-input"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-1">État</label>
                <select value={state} onChange={(e) => setState(e.target.value)} className="jismy-input">
                  <option value="raw">Cru</option>
                  <option value="cooked">Cuit</option>
                  <option value="ready">Prêt</option>
                </select>
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Repas</label>
              <select value={mealSlot} onChange={(e) => setMealSlot(e.target.value)} className="jismy-input">
                {Object.entries(t.slots).map(([k, v]) => (
                  <option key={k} value={k}>
                    {v}
                  </option>
                ))}
              </select>
            </div>
            <div className="flex gap-2.5 pt-2">
              <button type="button" onClick={() => setSelectedFood(null)} className="jismy-btn-secondary flex-1">
                Annuler
              </button>
              <button type="submit" className="jismy-btn-primary flex-1">
                Enregistrer
              </button>
            </div>
          </form>
        </div>
      )}

      {showCustomModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-jismy-bg/75 backdrop-blur-sm p-4">
          <form onSubmit={handleCreateCustom} className="jismy-card w-full max-w-md p-6 space-y-4">
            <h3 className="text-base font-bold text-jismy-text">Ajouter un aliment personnalisé (pour 100g)</h3>
            <input
              type="text"
              required
              placeholder="Nom de l'aliment"
              value={customFood.name_fr}
              onChange={(e) => setCustomFood({ ...customFood, name_fr: e.target.value })}
              className="jismy-input"
            />
            <div className="grid grid-cols-2 gap-3">
              <input
                type="number"
                step="0.1"
                required
                placeholder="Calories / 100g"
                value={customFood.calories_per_100g}
                onChange={(e) => setCustomFood({ ...customFood, calories_per_100g: Number(e.target.value) })}
                className="jismy-input"
              />
              <input
                type="number"
                step="0.1"
                placeholder="Protéines (g)"
                value={customFood.protein_per_100g}
                onChange={(e) => setCustomFood({ ...customFood, protein_per_100g: Number(e.target.value) })}
                className="jismy-input"
              />
              <input
                type="number"
                step="0.1"
                placeholder="Glucides (g)"
                value={customFood.carbs_per_100g}
                onChange={(e) => setCustomFood({ ...customFood, carbs_per_100g: Number(e.target.value) })}
                className="jismy-input"
              />
              <input
                type="number"
                step="0.1"
                placeholder="Lipides (g)"
                value={customFood.fat_per_100g}
                onChange={(e) => setCustomFood({ ...customFood, fat_per_100g: Number(e.target.value) })}
                className="jismy-input"
              />
            </div>
            <div className="flex gap-2.5 pt-2">
              <button type="button" onClick={() => setShowCustomModal(false)} className="jismy-btn-secondary flex-1">
                Annuler
              </button>
              <button type="submit" className="jismy-btn-primary flex-1">
                Créer
              </button>
            </div>
          </form>
        </div>
      )}
    </div>
  );
}
