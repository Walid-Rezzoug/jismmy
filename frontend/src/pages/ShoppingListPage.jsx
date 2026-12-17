import { useEffect, useState } from 'react';
import { Check, Download, Plus, RefreshCw, ShoppingCart, Trash2 } from 'lucide-react';
import {
  addManualShoppingItem,
  deleteShoppingItem,
  generateShoppingList,
  getShoppingList,
  updateShoppingItem,
} from '../services/shoppingService';
import { useLanguage } from '../hooks/useLanguage';
import { formatShoppingWeight } from '../utils/formatters';

export default function ShoppingListPage() {
  const { t } = useLanguage();
  const [list, setList] = useState(null);
  const [loading, setLoading] = useState(true);
  const [generating, setGenerating] = useState(false);
  const [newName, setNewName] = useState('');
  const [newQty, setNewQty] = useState(500);
  const [error, setError] = useState('');

  useEffect(() => {
    getShoppingList()
      .then(setList)
      .catch((err) => setError(err.friendlyMessage || 'Impossible de charger la liste de courses.'))
      .finally(() => setLoading(false));
  }, []);

  const handleGenerate = async () => {
    setGenerating(true);
    setError('');
    try {
      const data = await generateShoppingList();
      setList(data);
    } catch (err) {
      setError(err.friendlyMessage || 'Générez d’abord un plan alimentaire 7 jours.');
    } finally {
      setGenerating(false);
    }
  };

  const handleAddManual = async (e) => {
    e.preventDefault();
    if (!newName.trim()) return;
    setError('');
    try {
      const updated = await addManualShoppingItem({
        food_name: newName.trim(),
        total_quantity_g: Number(newQty) || 100,
        unit: 'g',
      });
      setList(updated);
      setNewName('');
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible d’ajouter cet article.');
    }
  };

  const togglePurchased = async (item) => {
    setError('');
    try {
      const updated = await updateShoppingItem(item.id, { is_purchased: !item.is_purchased });
      setList(updated);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de mettre à jour cet article.');
    }
  };

  const handleQtyChange = async (item, newVal) => {
    if (!newVal || Number(newVal) < 1) return;
    setError('');
    try {
      const updated = await updateShoppingItem(item.id, { total_quantity_g: Number(newVal) });
      setList(updated);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de modifier la quantité.');
    }
  };

  const handleDelete = async (id) => {
    setError('');
    try {
      const updated = await deleteShoppingItem(id);
      setList(updated);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de supprimer cet article.');
    }
  };

  const handleExport = () => {
    if (!list?.items?.length) return;
    const lines = [
      `Jismy - ${list.title}`,
      '====================================',
      ...list.items.map(
        (it) => `[${it.is_purchased ? 'x' : ' '}] ${it.food_name} (${it.category_name}) : ${formatShoppingWeight(it.total_quantity_g, it.unit)}`
      ),
    ];
    const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `jismy-shopping-list-${list.week_start_date}.txt`;
    a.click();
    URL.revokeObjectURL(url);
  };

  if (loading) {
    return (
      <div className="flex h-64 items-center justify-center">
        <div className="h-9 w-9 animate-spin rounded-full border-4 border-jismy-blue border-t-transparent" />
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.shopping}</h1>
          <p className="text-sm text-jismy-muted">
            Ingrédients agrégés automatiquement depuis votre plan alimentaire de 7 jours.
          </p>
        </div>

        <div className="flex gap-2.5">
          {list?.items?.length > 0 && (
            <button type="button" onClick={handleExport} className="jismy-btn-secondary">
              <Download className="h-4 w-4" />
              <span>Exporter (.txt)</span>
            </button>
          )}
          <button type="button" onClick={handleGenerate} disabled={generating} className="jismy-btn-primary">
            <RefreshCw className={`h-4 w-4 ${generating ? 'animate-spin' : ''}`} />
            <span>{generating ? 'Génération...' : 'Générer depuis le plan'}</span>
          </button>
        </div>
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3.5 text-xs text-red-400">
          {error}
        </div>
      )}

      <form onSubmit={handleAddManual} className="jismy-card p-4 flex flex-wrap gap-3">
        <input
          type="text"
          value={newName}
          onChange={(e) => setNewName(e.target.value)}
          placeholder="Ajouter un ingrédient manuellement..."
          className="jismy-input flex-1 min-w-[200px]"
        />
        <input
          type="number"
          min={1}
          value={newQty}
          onChange={(e) => setNewQty(e.target.value)}
          className="jismy-input w-28"
          placeholder="g"
        />
        <button type="submit" className="jismy-btn-secondary">
          <Plus className="h-4 w-4 text-jismy-blue" />
          <span>Ajouter</span>
        </button>
      </form>

      {!list || !list.items?.length ? (
        <div className="jismy-card p-10 text-center space-y-3">
          <ShoppingCart className="h-10 w-10 text-jismy-blue mx-auto" />
          <p className="text-sm text-jismy-muted">
            Aucune liste active. Générez d&apos;abord un plan 7 jours puis cliquez sur &quot;Générer depuis le plan&quot;.
          </p>
        </div>
      ) : (
        <div className="jismy-card divide-y divide-jismy-border">
          {list.items.map((item) => (
            <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
              <button
                type="button"
                onClick={() => togglePurchased(item)}
                className="flex items-center gap-3 text-start"
              >
                <span
                  className={`flex h-6 w-6 items-center justify-center rounded-lg border transition-colors ${
                    item.is_purchased
                      ? 'border-jismy-blue bg-jismy-blue text-white shadow-jismy-glow'
                      : 'border-jismy-border bg-jismy-bg'
                  }`}
                >
                  {item.is_purchased && <Check className="h-4 w-4" />}
                </span>
                <div>
                  <p className={`text-sm font-bold ${item.is_purchased ? 'line-through text-jismy-muted' : 'text-jismy-text'}`}>
                    {item.food_name}
                  </p>
                  <p className="text-xs text-jismy-muted">
                    {item.category_name} · {formatShoppingWeight(item.total_quantity_g, item.unit)}
                  </p>
                </div>
              </button>

              <div className="flex items-center gap-2">
                <input
                  key={`${item.id}-${item.total_quantity_g}`}
                  type="number"
                  defaultValue={item.total_quantity_g}
                  onBlur={(e) => {
                    if (Number(e.target.value) !== Number(item.total_quantity_g)) {
                      handleQtyChange(item, e.target.value);
                    }
                  }}
                  className="jismy-input w-24 py-1.5 text-xs"
                />
                <span className="text-xs text-jismy-muted">{item.unit}</span>
                <button
                  type="button"
                  onClick={() => handleDelete(item.id)}
                  className="rounded-lg p-2 text-red-400 hover:bg-red-500/10 transition-colors"
                >
                  <Trash2 className="h-4 w-4" />
                </button>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
