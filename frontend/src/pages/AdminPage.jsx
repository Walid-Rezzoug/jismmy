import { useEffect, useState } from 'react';
import { Plus, Shield, Users } from 'lucide-react';
import { createAdminFood, getAdminStats, getAdminUsers, toggleAdminUser } from '../services/adminService';
import { getFoodCategories } from '../services/foodService';

export default function AdminPage() {
  const [stats, setStats] = useState(null);
  const [users, setUsers] = useState([]);
  const [categories, setCategories] = useState([]);
  const [foodForm, setFoodForm] = useState({
    category_id: 1,
    name_fr: '',
    name_en: '',
    name_ar: '',
    calories_per_100g: 100,
    protein_per_100g: 10,
    carbs_per_100g: 10,
    fat_per_100g: 2,
    fiber_per_100g: 0,
    cooking_state: 'cooked',
    budget_tier: 'low',
  });
  const [msg, setMsg] = useState('');
  const [error, setError] = useState('');

  const loadAll = async () => {
    setError('');
    try {
      const [s, u, c] = await Promise.all([getAdminStats(), getAdminUsers(), getFoodCategories()]);
      setStats(s);
      setUsers(u || []);
      setCategories(c || []);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de charger les données administrateur.');
    }
  };

  useEffect(() => {
    loadAll();
  }, []);

  const handleToggleUser = async (id) => {
    setError('');
    try {
      await toggleAdminUser(id);
      loadAll();
    } catch (err) {
      setError(err.friendlyMessage || 'Action refusée.');
    }
  };

  const handleAddFood = async (e) => {
    e.preventDefault();
    setMsg('');
    setError('');
    try {
      await createAdminFood(foodForm);
      setMsg('Aliment ajouté à la base Jismy.');
      setFoodForm((prev) => ({ ...prev, name_fr: '', name_en: '', name_ar: '' }));
      loadAll();
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible d’ajouter cet aliment.');
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex items-center gap-2.5">
        <Shield className="h-6 w-6 text-jismy-blue" />
        <h1 className="text-2xl font-extrabold text-jismy-text">Administration Jismy</h1>
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3.5 text-xs text-red-400">
          {error}
        </div>
      )}

      {stats && (
        <div className="grid gap-4 sm:grid-cols-4">
          <div className="jismy-card p-4">
            <p className="text-xs text-jismy-muted">Utilisateurs</p>
            <p className="text-2xl font-extrabold text-jismy-text">{stats.total_users}</p>
          </div>
          <div className="jismy-card p-4">
            <p className="text-xs text-jismy-muted">Aliments</p>
            <p className="text-2xl font-extrabold text-jismy-blue">{stats.total_foods}</p>
          </div>
          <div className="jismy-card p-4">
            <p className="text-xs text-jismy-muted">Plans actifs</p>
            <p className="text-2xl font-extrabold text-jismy-text">{stats.active_meal_plans}</p>
          </div>
          <div className="jismy-card p-4">
            <p className="text-xs text-jismy-muted">Journaux enregistrés</p>
            <p className="text-2xl font-extrabold text-jismy-text">{stats.total_food_logs}</p>
          </div>
        </div>
      )}

      <div className="grid gap-6 lg:grid-cols-12">
        <form onSubmit={handleAddFood} className="jismy-card p-6 lg:col-span-5 space-y-3">
          <div className="flex items-center gap-2 font-bold text-jismy-text">
            <Plus className="h-4 w-4 text-jismy-blue" />
            <h2>Ajouter un aliment vérifié</h2>
          </div>
          {msg && <p className="text-xs font-semibold text-jismy-blue-light">{msg}</p>}
          <select
            value={foodForm.category_id}
            onChange={(e) => setFoodForm({ ...foodForm, category_id: Number(e.target.value) })}
            className="jismy-input"
          >
            {categories.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name_fr}
              </option>
            ))}
          </select>
          <input
            type="text"
            required
            placeholder="Nom (FR)"
            value={foodForm.name_fr}
            onChange={(e) => setFoodForm({ ...foodForm, name_fr: e.target.value })}
            className="jismy-input"
          />
          <input
            type="text"
            required
            placeholder="Name (EN)"
            value={foodForm.name_en}
            onChange={(e) => setFoodForm({ ...foodForm, name_en: e.target.value })}
            className="jismy-input"
          />
          <div className="grid grid-cols-2 gap-2">
            <input
              type="number"
              step="0.1"
              placeholder="Kcal/100g"
              value={foodForm.calories_per_100g}
              onChange={(e) => setFoodForm({ ...foodForm, calories_per_100g: Number(e.target.value) })}
              className="jismy-input"
            />
            <input
              type="number"
              step="0.1"
              placeholder="Protéines/100g"
              value={foodForm.protein_per_100g}
              onChange={(e) => setFoodForm({ ...foodForm, protein_per_100g: Number(e.target.value) })}
              className="jismy-input"
            />
            <input
              type="number"
              step="0.1"
              placeholder="Glucides/100g"
              value={foodForm.carbs_per_100g}
              onChange={(e) => setFoodForm({ ...foodForm, carbs_per_100g: Number(e.target.value) })}
              className="jismy-input"
            />
            <input
              type="number"
              step="0.1"
              placeholder="Lipides/100g"
              value={foodForm.fat_per_100g}
              onChange={(e) => setFoodForm({ ...foodForm, fat_per_100g: Number(e.target.value) })}
              className="jismy-input"
            />
          </div>
          <button type="submit" className="jismy-btn-primary w-full">
            Ajouter à la base
          </button>
        </form>

        <div className="jismy-card p-6 lg:col-span-7 space-y-3">
          <div className="flex items-center gap-2 font-bold text-jismy-text">
            <Users className="h-4 w-4 text-jismy-blue" />
            <h2>Comptes utilisateurs</h2>
          </div>
          <div className="divide-y divide-jismy-border max-h-96 overflow-y-auto">
            {users.map((u) => (
              <div key={u.id} className="py-3 flex items-center justify-between text-xs">
                <div>
                  <p className="font-bold text-jismy-text">
                    {u.first_name} ({u.role})
                  </p>
                  <p className="text-jismy-muted">{u.email}</p>
                </div>
                <button
                  type="button"
                  onClick={() => handleToggleUser(u.id)}
                  className={`rounded-lg px-3 py-1 font-semibold transition-colors ${
                    u.is_active
                      ? 'jismy-badge'
                      : 'border border-red-500/30 bg-red-500/15 text-red-400'
                  }`}
                >
                  {u.is_active ? 'Actif' : 'Désactivé'}
                </button>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
