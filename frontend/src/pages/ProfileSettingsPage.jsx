import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Download, Moon, RotateCcw, Sun } from 'lucide-react';
import { deleteUserAccount, exportUserData, updateUserProfile } from '../services/userService';
import { setCsrfToken } from '../services/api';
import { useAuth } from '../hooks/useAuth';
import { useLanguage } from '../hooks/useLanguage';
import { useTheme } from '../hooks/useTheme';
import { getLocalIsoDate } from '../utils/formatters';

export default function ProfileSettingsPage() {
  const { user, profile, refreshSession } = useAuth();
  const { t, setLang } = useLanguage();
  const { theme, setTheme } = useTheme();
  const navigate = useNavigate();

  const [firstName, setFirstName] = useState(user?.first_name === 'Visiteur' ? '' : user?.first_name || '');
  const [preferredLanguage, setPreferredLanguage] = useState(user?.preferred_language || 'fr');
  const [targetWeight, setTargetWeight] = useState(profile?.target_weight_kg ?? '');
  const [saved, setSaved] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    if (user) {
      setFirstName(user.first_name === 'Visiteur' ? '' : user.first_name || '');
      setPreferredLanguage(user.preferred_language || 'fr');
    }
    if (profile) {
      setTargetWeight(profile.target_weight_kg ?? '');
    }
  }, [user, profile]);

  const handleSave = async (e) => {
    e.preventDefault();
    setSaved('');
    setError('');
    try {
      await updateUserProfile({
        first_name: firstName.trim() || 'Visiteur',
        preferred_language: preferredLanguage,
        target_weight_kg: targetWeight,
      });
      setLang(preferredLanguage);
      await refreshSession();
      setSaved('Paramètres mis à jour.');
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible d’enregistrer les paramètres.');
    }
  };

  const handleExport = async () => {
    setError('');
    try {
      const data = await exportUserData();
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `jismy-data-export-${getLocalIsoDate()}.json`;
      a.click();
      URL.revokeObjectURL(url);
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible d’exporter les données.');
    }
  };

  const handleResetData = async () => {
    if (!window.confirm('Réinitialiser toutes vos données nutritionnelles et recommencer le quiz ?')) {
      return;
    }
    setError('');
    try {
      const res = await deleteUserAccount();
      if (res?.data?.csrf_token) {
        setCsrfToken(res.data.csrf_token);
      }
      await refreshSession();
      navigate('/');
    } catch (err) {
      setError(err.friendlyMessage || 'Impossible de réinitialiser les données.');
    }
  };

  return (
    <div className="space-y-6 max-w-2xl">
      <div>
        <h1 className="text-2xl font-extrabold text-jismy-text">{t.nav.settings}</h1>
        <p className="text-sm text-jismy-muted">Gérez vos préférences, langue, apparence, exportation et réinitialisation de données.</p>
      </div>

      {error && (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-3.5 text-xs text-red-400">
          {error}
        </div>
      )}

      <div className="jismy-card p-6 space-y-3">
        <h2 className="text-base font-bold text-jismy-text">{t.theme?.label || 'Apparence'}</h2>
        <div className="grid grid-cols-2 gap-3">
          <button
            type="button"
            onClick={() => setTheme('light')}
            className={`flex items-center justify-center gap-2 rounded-xl border px-4 py-2.5 text-sm font-semibold transition-all ${
              theme === 'light'
                ? 'border-jismy-blue jismy-selected-gradient text-white'
                : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
            }`}
          >
            <Sun className="h-4 w-4" />
            <span>{t.theme?.light || 'Mode clair'}</span>
          </button>
          <button
            type="button"
            onClick={() => setTheme('dark')}
            className={`flex items-center justify-center gap-2 rounded-xl border px-4 py-2.5 text-sm font-semibold transition-all ${
              theme === 'dark'
                ? 'border-jismy-blue jismy-selected-gradient text-white'
                : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
            }`}
          >
            <Moon className="h-4 w-4" />
            <span>{t.theme?.dark || 'Mode sombre'}</span>
          </button>
        </div>
      </div>

      <form onSubmit={handleSave} className="jismy-card p-6 space-y-4">
        {saved && (
          <div className="rounded-xl jismy-badge p-3 text-xs font-semibold">
            {saved}
          </div>
        )}
        <div>
          <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Prénom</label>
          <input type="text" value={firstName} onChange={(e) => setFirstName(e.target.value)} placeholder="Votre prénom" className="jismy-input" />
        </div>
        <div>
          <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Langue préférée</label>
          <select value={preferredLanguage} onChange={(e) => setPreferredLanguage(e.target.value)} className="jismy-input">
            <option value="fr">Français</option>
            <option value="en">English</option>
            <option value="ar">العربية (RTL)</option>
          </select>
        </div>
        <div>
          <label className="block text-xs font-semibold text-jismy-blue-light mb-1">Poids cible (kg)</label>
          <input
            type="number"
            step="0.1"
            value={targetWeight}
            onChange={(e) => setTargetWeight(e.target.value)}
            className="jismy-input"
          />
        </div>
        <button type="submit" className="jismy-btn-primary">
          {t.common.save}
        </button>
      </form>

      <div className="jismy-card p-6 space-y-4">
        <h2 className="text-base font-bold text-jismy-text">Confidentialité & Données personnelles</h2>
        <div className="flex flex-wrap gap-3">
          <button type="button" onClick={handleExport} className="jismy-btn-secondary">
            <Download className="h-4 w-4" />
            <span>Exporter mes données (JSON)</span>
          </button>
          <button
            type="button"
            onClick={handleResetData}
            className="inline-flex items-center gap-2 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-sm font-semibold text-red-400 hover:bg-red-500/20 transition-colors"
          >
            <RotateCcw className="h-4 w-4" />
            <span>Réinitialiser mes données</span>
          </button>
        </div>
      </div>
    </div>
  );
}
