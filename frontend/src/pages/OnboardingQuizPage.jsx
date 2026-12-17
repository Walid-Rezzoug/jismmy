import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import {
  Activity,
  AlertTriangle,
  ArrowLeft,
  ArrowRight,
  CheckCircle2,
  Flame,
  HeartPulse,
  Sparkles,
  Utensils,
  Wallet,
} from 'lucide-react';
import { getOnboarding, submitOnboarding } from '../services/userService';
import { generateMealPlan } from '../services/mealService';
import { useAuth } from '../hooks/useAuth';
import { useLanguage } from '../hooks/useLanguage';
import { FOOD_CATEGORIES_STATIC } from '../utils/constants';
import LanguageSwitcher from '../components/LanguageSwitcher';
import ThemeToggle from '../components/ThemeToggle';

const STEP_META = [
  { key: 'personal', title: 'Informations personnelles', encouragement: 'Faisons connaissance pour personnaliser vos calculs.' },
  { key: 'body', title: 'Composition & Objectif', encouragement: 'Chaque corps est unique. Aucun jugement, que des données utiles.' },
  { key: 'activity', title: 'Activité quotidienne', encouragement: 'Votre rythme de vie détermine vos besoins énergétiques réels.' },
  { key: 'foods', title: 'Préférences alimentaires', encouragement: 'Un bon plan est un plan que vous aimez manger.' },
  { key: 'lifestyle', title: 'Budget & Mode de vie', encouragement: 'Adaptons vos repas à votre pays, votre cuisine et votre budget.' },
  { key: 'health', title: 'Santé & Sécurité', encouragement: 'Votre sécurité passe avant tout. Dernière étape !' },
];

const INITIAL_FORM = {
  nickname: '',
  age: 26,
  biological_sex: 'male',
  height_cm: 175,
  current_weight_kg: 76,
  target_weight_kg: '',
  waist_cm: '',
  body_fat_percentage: '',
  body_type_self_desc: 'average',
  fat_storage_areas: [],
  goal: 'recomposition',
  activity_level: 'moderately_active',
  daily_steps_avg: 7500,
  occupation: '',
  training_frequency_weekly: 3,
  training_type: 'Musculation / Fitness',
  workout_duration_min: 60,
  liked_foods: ['chicken', 'eggs', 'rice', 'vegetables', 'fruits'],
  disliked_foods: [],
  forbidden_foods: [],
  allergies: [],
  country: 'Algeria',
  currency: 'DZD',
  daily_budget: 1000,
  meals_per_day: 4,
  cooking_equipment: ['stove', 'oven'],
  cooking_time_level: 'moderate',
  preferred_meal_times: { breakfast: '08:00', lunch: '13:00', afternoon_snack: '16:30', dinner: '20:00' },
  dietary_restrictions: [],
  is_pregnant: false,
  medical_conditions: [],
  medications: '',
  health_notes: '',
};

export default function OnboardingQuizPage() {
  const { user, profile, refreshSession } = useAuth();
  const { t } = useLanguage();
  const navigate = useNavigate();

  const [step, setStep] = useState(0);
  const [form, setForm] = useState(INITIAL_FORM);
  const [result, setResult] = useState(null);
  const [submitting, setSubmitting] = useState(false);
  const [generatingPlan, setGeneratingPlan] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (user?.first_name && user.first_name !== 'Visiteur') {
      setForm((prev) => ({ ...prev, nickname: prev.nickname || user.first_name }));
    }
    getOnboarding()
      .then((data) => {
        if (data?.profile) {
          setForm((prev) => ({
            ...prev,
            ...data.profile,
            ...(data.preferences || {}),
            target_weight_kg: data.profile.target_weight_kg ?? '',
            waist_cm: data.profile.waist_cm ?? '',
            body_fat_percentage: data.profile.body_fat_percentage ?? '',
            daily_budget: data.preferences?.daily_budget ?? '',
          }));
        }
      })
      .catch(() => {});
  }, [user]);

  const toggleArrayValue = (field, value) => {
    setForm((prev) => {
      const arr = Array.isArray(prev[field]) ? prev[field] : [];
      const exists = arr.includes(value);
      return { ...prev, [field]: exists ? arr.filter((x) => x !== value) : [...arr, value] };
    });
  };

  const setFoodPreference = (cat, bucket) => {
    setForm((prev) => {
      const clean = (arr) => (arr || []).filter((x) => x !== cat);
      const next = {
        ...prev,
        liked_foods: clean(prev.liked_foods),
        disliked_foods: clean(prev.disliked_foods),
        forbidden_foods: clean(prev.forbidden_foods),
        allergies: clean(prev.allergies),
      };
      if (bucket !== 'neutral') {
        next[bucket] = [...next[bucket], cat];
      }
      return next;
    });
  };

  const getFoodBucket = (cat) => {
    if (form.allergies?.includes(cat)) return 'allergies';
    if (form.forbidden_foods?.includes(cat)) return 'forbidden_foods';
    if (form.disliked_foods?.includes(cat)) return 'disliked_foods';
    if (form.liked_foods?.includes(cat)) return 'liked_foods';
    return 'neutral';
  };

  const validateCurrentStep = () => {
    setError('');
    if (step === 0) {
      if (Number(form.age) < 13 || Number(form.age) > 105) {
        setError('L’âge doit être compris entre 13 et 105 ans.');
        return false;
      }
      if (Number(form.height_cm) < 100 || Number(form.height_cm) > 250) {
        setError('La taille doit être comprise entre 100 et 250 cm.');
        return false;
      }
      if (Number(form.current_weight_kg) < 30 || Number(form.current_weight_kg) > 350) {
        setError('Le poids doit être compris entre 30 et 350 kg.');
        return false;
      }
    }
    return true;
  };

  const handleNextStep = () => {
    if (validateCurrentStep()) {
      setStep((s) => s + 1);
    }
  };

  const handleSubmitQuiz = async () => {
    if (!validateCurrentStep()) return;
    setError('');
    setSubmitting(true);
    try {
      const res = await submitOnboarding(form);
      setResult(res);
      await refreshSession();
      setStep(6);
    } catch (err) {
      setError(err.friendlyMessage || 'Erreur lors de l’enregistrement du questionnaire');
    } finally {
      setSubmitting(false);
    }
  };

  const handleGenerateAndGo = async () => {
    setGeneratingPlan(true);
    try {
      await generateMealPlan({ meals_per_day: Number(form.meals_per_day) || 4 });
      navigate('/dashboard');
    } catch (err) {
      setError(err.friendlyMessage || 'Erreur lors de la génération du plan');
      setGeneratingPlan(false);
    }
  };

  const progressPct = step < 6 ? Math.round(((step + 1) / 6) * 100) : 100;

  return (
    <div className="min-h-screen bg-jismy-bg text-jismy-text py-6 px-4 transition-colors">
      <div className="mx-auto max-w-3xl space-y-6">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2.5">
            <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-jismy-blue text-white shadow-jismy-glow">
              <Activity className="h-5 w-5" />
            </div>
            <span className="text-lg font-extrabold text-jismy-text">
              {t.brand}
              <span className="text-jismy-blue">.</span>
            </span>
          </div>
          <div className="flex items-center gap-2">
            {profile?.onboarding_completed && (
              <Link to="/dashboard" className="jismy-btn-secondary py-1.5 px-3 text-xs">
                {t.nav.dashboard} →
              </Link>
            )}
            <ThemeToggle />
            <LanguageSwitcher compact />
          </div>
        </div>

        {/* Progress Bar */}
        <div className="jismy-card p-5 space-y-3">
          <div className="flex items-center justify-between text-xs font-semibold text-jismy-muted">
            <span>{step < 6 ? `Étape ${step + 1} sur 6 — ${STEP_META[step].title}` : 'Résultat personnalisé'}</span>
            <span className="text-jismy-blue-light font-bold">{progressPct}%</span>
          </div>
          <div className="h-2.5 w-full overflow-hidden rounded-full bg-jismy-bg border border-jismy-border">
            <div
              className="h-full rounded-full jismy-selected-gradient transition-all duration-500"
              style={{ width: `${progressPct}%` }}
            />
          </div>
          {step < 6 && (
            <p className="text-xs text-jismy-muted flex items-center gap-1.5">
              <Sparkles className="h-3.5 w-3.5 text-jismy-blue" />
              <span>{STEP_META[step].encouragement}</span>
            </p>
          )}
        </div>

        {error && (
          <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-xs font-medium text-red-400">
            {error}
          </div>
        )}

        <div className="jismy-card p-6 sm:p-8">
          {step === 0 && (
            <div className="space-y-5">
              <h2 className="text-xl font-extrabold text-jismy-text">1. Informations personnelles</h2>
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Prénom ou surnom</label>
                  <input
                    type="text"
                    className="jismy-input"
                    value={form.nickname}
                    onChange={(e) => setForm({ ...form, nickname: e.target.value })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Âge</label>
                  <input
                    type="number"
                    min={13}
                    max={105}
                    className="jismy-input"
                    value={form.age}
                    onChange={(e) => setForm({ ...form, age: Number(e.target.value) })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Sexe biologique (calcul métabolique)</label>
                  <div className="grid grid-cols-2 gap-2">
                    {[
                      { id: 'male', label: 'Homme' },
                      { id: 'female', label: 'Femme' },
                    ].map((s) => (
                      <button
                        key={s.id}
                        type="button"
                        onClick={() => setForm({ ...form, biological_sex: s.id })}
                        className={`rounded-xl border py-2.5 text-sm font-semibold transition-all ${
                          form.biological_sex === s.id
                            ? 'border-jismy-blue jismy-selected-gradient text-white'
                            : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                        }`}
                      >
                        {s.label}
                      </button>
                    ))}
                  </div>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Taille (cm)</label>
                  <input
                    type="number"
                    min={100}
                    max={250}
                    className="jismy-input"
                    value={form.height_cm}
                    onChange={(e) => setForm({ ...form, height_cm: Number(e.target.value) })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Poids actuel (kg)</label>
                  <input
                    type="number"
                    step="0.1"
                    min={30}
                    max={350}
                    className="jismy-input"
                    value={form.current_weight_kg}
                    onChange={(e) => setForm({ ...form, current_weight_kg: Number(e.target.value) })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Poids cible (optionnel, kg)</label>
                  <input
                    type="number"
                    step="0.1"
                    className="jismy-input"
                    value={form.target_weight_kg}
                    onChange={(e) => setForm({ ...form, target_weight_kg: e.target.value })}
                  />
                </div>
              </div>
            </div>
          )}

          {step === 1 && (
            <div className="space-y-5">
              <h2 className="text-xl font-extrabold text-jismy-text">2. Composition corporelle & Objectif</h2>
              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">Objectif principal</label>
                <div className="grid gap-2.5 sm:grid-cols-3">
                  {Object.entries(t.goals).map(([key, label]) => (
                    <button
                      key={key}
                      type="button"
                      onClick={() => setForm({ ...form, goal: key })}
                      className={`rounded-xl border p-3 text-start text-xs font-bold transition-all ${
                        form.goal === key
                          ? 'border-jismy-blue jismy-selected-gradient text-white'
                          : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                      }`}
                    >
                      {label}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">
                  Auto-description de votre silhouette (indicatif uniquement, sans diagnostic)
                </label>
                <div className="grid gap-2 sm:grid-cols-3">
                  {[
                    { id: 'slim', label: 'Mince' },
                    { id: 'athletic', label: 'Athlétique' },
                    { id: 'average', label: 'Moyenne' },
                    { id: 'higher_body_fat', label: 'Masse grasse élevée' },
                    { id: 'skinny_fat', label: 'Mince avec graisse localisée' },
                  ].map((b) => (
                    <button
                      key={b.id}
                      type="button"
                      onClick={() => setForm({ ...form, body_type_self_desc: b.id })}
                      className={`rounded-xl border p-2.5 text-xs font-semibold transition-all ${
                        form.body_type_self_desc === b.id
                          ? 'border-jismy-blue jismy-selected-gradient text-white'
                          : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                      }`}
                    >
                      {b.label}
                    </button>
                  ))}
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Tour de taille (optionnel, cm)</label>
                  <input
                    type="number"
                    step="0.5"
                    className="jismy-input"
                    value={form.waist_cm}
                    onChange={(e) => setForm({ ...form, waist_cm: e.target.value })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">% masse grasse estimé (optionnel)</label>
                  <input
                    type="number"
                    step="0.5"
                    className="jismy-input"
                    value={form.body_fat_percentage}
                    onChange={(e) => setForm({ ...form, body_fat_percentage: e.target.value })}
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">Zones principales de stockage</label>
                <div className="flex flex-wrap gap-2">
                  {['abdomen', 'hips', 'thighs', 'chest', 'arms', 'balanced'].map((area) => (
                    <button
                      key={area}
                      type="button"
                      onClick={() => toggleArrayValue('fat_storage_areas', area)}
                      className={`rounded-full px-3.5 py-1.5 text-xs font-semibold border transition-all ${
                        form.fat_storage_areas?.includes(area)
                          ? 'border-jismy-blue jismy-selected-gradient text-white'
                          : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                      }`}
                    >
                      {area}
                    </button>
                  ))}
                </div>
              </div>
            </div>
          )}

          {step === 2 && (
            <div className="space-y-5">
              <h2 className="text-xl font-extrabold text-jismy-text">3. Activité quotidienne & Entraînement</h2>
              <div className="space-y-2">
                {Object.entries(t.activity).map(([key, label]) => (
                  <button
                    key={key}
                    type="button"
                    onClick={() => setForm({ ...form, activity_level: key })}
                    className={`w-full rounded-xl border p-3 text-start text-xs font-semibold transition-all ${
                      form.activity_level === key
                        ? 'border-jismy-blue jismy-selected-gradient text-white'
                        : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                    }`}
                  >
                    {label}
                  </button>
                ))}
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Pas quotidiens moyens</label>
                  <input
                    type="number"
                    className="jismy-input"
                    value={form.daily_steps_avg}
                    onChange={(e) => setForm({ ...form, daily_steps_avg: Number(e.target.value) })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Profession / occupation</label>
                  <input
                    type="text"
                    className="jismy-input"
                    value={form.occupation}
                    onChange={(e) => setForm({ ...form, occupation: e.target.value })}
                    placeholder="Étudiant, développeur, technicien..."
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Séances par semaine</label>
                  <input
                    type="number"
                    min={0}
                    max={14}
                    className="jismy-input"
                    value={form.training_frequency_weekly}
                    onChange={(e) => setForm({ ...form, training_frequency_weekly: Number(e.target.value) })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Type d&apos;entraînement</label>
                  <input
                    type="text"
                    className="jismy-input"
                    value={form.training_type}
                    onChange={(e) => setForm({ ...form, training_type: e.target.value })}
                    placeholder="Musculation, Course, Football..."
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Durée moyenne des séances (min)</label>
                  <input
                    type="number"
                    min={0}
                    max={300}
                    className="jismy-input"
                    value={form.workout_duration_min}
                    onChange={(e) => setForm({ ...form, workout_duration_min: Number(e.target.value) })}
                  />
                </div>
              </div>
            </div>
          )}

          {step === 3 && (
            <div className="space-y-4">
              <div className="flex items-center gap-2">
                <Utensils className="h-5 w-5 text-jismy-blue" />
                <h2 className="text-xl font-extrabold text-jismy-text">4. Préférences alimentaires</h2>
              </div>
              <p className="text-xs text-jismy-muted">
                Indiquez pour chaque catégorie si vous l&apos;aimez, ne l&apos;aimez pas, ne pouvez pas en manger ou y êtes allergique.
              </p>

              <div className="space-y-2.5 max-h-[420px] overflow-y-auto pe-1">
                {FOOD_CATEGORIES_STATIC.map((cat) => {
                  const current = getFoodBucket(cat);
                  const catLabel = t.foodCategories?.[cat] || cat;
                  return (
                    <div key={cat} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-jismy-border bg-jismy-bg/50 p-3">
                      <span className="text-sm font-bold text-jismy-text">{catLabel}</span>
                      <div className="flex flex-wrap gap-1.5">
                        {[
                          { id: 'liked_foods', label: 'J’aime', cls: 'jismy-selected-gradient border-transparent text-white' },
                          { id: 'neutral', label: 'Neutre', cls: 'bg-jismy-elevated text-jismy-text border-jismy-border' },
                          { id: 'disliked_foods', label: 'N’aime pas', cls: 'bg-jismy-blue-dark/25 text-jismy-blue-light border-jismy-blue-dark' },
                          { id: 'forbidden_foods', label: 'Interdit', cls: 'bg-red-500/15 text-red-300 border-red-500/40' },
                          { id: 'allergies', label: 'Allergie', cls: 'bg-red-600/80 text-white border-red-500' },
                        ].map((btn) => (
                          <button
                            key={btn.id}
                            type="button"
                            onClick={() => setFoodPreference(cat, btn.id)}
                            className={`rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-all ${
                              current === btn.id
                                ? btn.cls
                                : 'border-jismy-border text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                            }`}
                          >
                            {btn.label}
                          </button>
                        ))}
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          )}

          {step === 4 && (
            <div className="space-y-5">
              <div className="flex items-center gap-2">
                <Wallet className="h-5 w-5 text-jismy-blue" />
                <h2 className="text-xl font-extrabold text-jismy-text">5. Mode de vie & Budget</h2>
              </div>

              <div className="grid gap-4 sm:grid-cols-3">
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Pays</label>
                  <input
                    type="text"
                    className="jismy-input"
                    value={form.country}
                    onChange={(e) => setForm({ ...form, country: e.target.value })}
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Devise</label>
                  <select
                    className="jismy-input"
                    value={form.currency}
                    onChange={(e) => setForm({ ...form, currency: e.target.value })}
                  >
                    <option value="DZD">DZD</option>
                    <option value="EUR">EUR</option>
                    <option value="USD">USD</option>
                    <option value="MAD">MAD</option>
                    <option value="TND">TND</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Budget alimentaire / jour</label>
                  <input
                    type="number"
                    className="jismy-input"
                    value={form.daily_budget}
                    onChange={(e) => setForm({ ...form, daily_budget: e.target.value })}
                  />
                </div>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Repas par jour</label>
                  <select
                    className="jismy-input"
                    value={form.meals_per_day}
                    onChange={(e) => setForm({ ...form, meals_per_day: Number(e.target.value) })}
                  >
                    <option value={3}>3 repas</option>
                    <option value={4}>4 repas (recommandé)</option>
                    <option value={5}>5 repas</option>
                    <option value={6}>6 repas</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Temps de cuisine disponible</label>
                  <select
                    className="jismy-input"
                    value={form.cooking_time_level}
                    onChange={(e) => setForm({ ...form, cooking_time_level: e.target.value })}
                  >
                    <option value="minimal">Rapide (15 min)</option>
                    <option value="moderate">Modéré (30–45 min)</option>
                    <option value="extensive">Complet (60+ min)</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">Équipements de cuisine disponibles</label>
                <div className="flex flex-wrap gap-2">
                  {[
                    { id: 'stove', label: 'Cuisinière' },
                    { id: 'oven', label: 'Four' },
                    { id: 'microwave', label: 'Micro-ondes' },
                    { id: 'airfryer', label: 'Airfryer' },
                    { id: 'blender', label: 'Mixeur' },
                  ].map((eq) => (
                    <button
                      key={eq.id}
                      type="button"
                      onClick={() => toggleArrayValue('cooking_equipment', eq.id)}
                      className={`rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-all ${
                        form.cooking_equipment?.includes(eq.id)
                          ? 'border-jismy-blue jismy-selected-gradient text-white'
                          : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                      }`}
                    >
                      {eq.label}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">Horaires préférés des repas</label>
                <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                  {[
                    { key: 'breakfast', label: 'Petit-déjeuner' },
                    { key: 'lunch', label: 'Déjeuner' },
                    { key: 'afternoon_snack', label: 'Collation' },
                    { key: 'dinner', label: 'Dîner' },
                  ].map((slot) => (
                    <div key={slot.key}>
                      <span className="block text-[11px] text-jismy-muted mb-1">{slot.label}</span>
                      <input
                        type="time"
                        className="jismy-input py-1.5 text-xs"
                        value={form.preferred_meal_times?.[slot.key] || ''}
                        onChange={(e) =>
                          setForm({
                            ...form,
                            preferred_meal_times: { ...form.preferred_meal_times, [slot.key]: e.target.value },
                          })
                        }
                      />
                    </div>
                  ))}
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">Restrictions alimentaires</label>
                <div className="flex flex-wrap gap-2">
                  {['halal', 'vegetarian', 'vegan', 'gluten_free', 'dairy_free'].map((r) => (
                    <button
                      key={r}
                      type="button"
                      onClick={() => toggleArrayValue('dietary_restrictions', r)}
                      className={`rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-all ${
                        form.dietary_restrictions?.includes(r)
                          ? 'border-jismy-blue jismy-selected-gradient text-white'
                          : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                      }`}
                    >
                      {r}
                    </button>
                  ))}
                </div>
              </div>
            </div>
          )}

          {step === 5 && (
            <div className="space-y-5">
              <div className="flex items-center gap-2">
                <HeartPulse className="h-5 w-5 text-jismy-blue" />
                <h2 className="text-xl font-extrabold text-jismy-text">6. Dépistage santé & sécurité</h2>
              </div>

              <div className="rounded-xl bg-jismy-bg/60 border border-jismy-border p-4 text-xs text-jismy-muted">
                Ces informations permettent d’éviter toute prescription calorique restrictive inadaptée en cas de situation clinique.
              </div>

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-2">Conditions médicales éventuelles</label>
                <div className="flex flex-wrap gap-2">
                  {['none', 'diabetes', 'hypertension', 'kidney_disease', 'thyroid', 'eating_disorder_history'].map((cond) => (
                    <button
                      key={cond}
                      type="button"
                      onClick={() => {
                        if (cond === 'none') {
                          setForm({ ...form, medical_conditions: [] });
                        } else {
                          toggleArrayValue('medical_conditions', cond);
                        }
                      }}
                      className={`rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-all ${
                        (cond === 'none' && (!form.medical_conditions || form.medical_conditions.length === 0)) ||
                        form.medical_conditions?.includes(cond)
                          ? 'border-jismy-blue jismy-selected-gradient text-white'
                          : 'border-jismy-border bg-jismy-bg/60 text-jismy-muted hover:bg-jismy-elevated hover:text-jismy-text'
                      }`}
                    >
                      {cond}
                    </button>
                  ))}
                </div>
              </div>

              {form.biological_sex === 'female' && (
                <label className="flex items-center gap-2.5 text-sm font-medium text-jismy-text">
                  <input
                    type="checkbox"
                    checked={Boolean(form.is_pregnant)}
                    onChange={(e) => setForm({ ...form, is_pregnant: e.target.checked })}
                    className="h-4 w-4 rounded border-jismy-border bg-jismy-bg accent-jismy-blue"
                  />
                  <span>Grossesse ou allaitement en cours</span>
                </label>
              )}

              <div>
                <label className="block text-xs font-semibold text-jismy-blue-light mb-1.5">Médicaments / remarques (optionnel)</label>
                <textarea
                  rows={3}
                  className="jismy-input"
                  value={form.medications}
                  onChange={(e) => setForm({ ...form, medications: e.target.value })}
                />
              </div>
            </div>
          )}

          {step === 6 && result && (
            <div className="space-y-6">
              <div className="flex items-center gap-3">
                <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-jismy-blue/15 text-jismy-blue shadow-jismy-glow">
                  <CheckCircle2 className="h-7 w-7" />
                </div>
                <div>
                  <h2 className="text-xl font-extrabold text-jismy-text">Votre profil nutritionnel Jismy est prêt !</h2>
                  <p className="text-xs text-jismy-muted">Calculé par le moteur PHP (Mifflin-St Jeor + facteurs d&apos;activité)</p>
                </div>
              </div>

              {result.nutrition_targets?.clinical_notice && (
                <div className="flex items-start gap-3 rounded-2xl border border-jismy-blue/30 bg-jismy-blue/10 p-4 text-xs text-jismy-text">
                  <AlertTriangle className="h-5 w-5 shrink-0 text-jismy-blue-light" />
                  <p>{result.nutrition_targets.clinical_notice}</p>
                </div>
              )}

              <div className="grid gap-4 sm:grid-cols-4">
                <div className="jismy-card-featured p-4">
                  <p className="text-[11px] text-jismy-blue-light flex items-center gap-1">
                    <Flame className="h-3.5 w-3.5 text-jismy-blue" /> Cible / jour
                  </p>
                  <p className="text-2xl font-extrabold text-jismy-text mt-1">{result.nutrition_targets?.calorie_target} kcal</p>
                </div>
                <div className="rounded-2xl border border-jismy-border bg-jismy-bg/60 p-4">
                  <p className="text-[11px] text-jismy-muted">Protéines</p>
                  <p className="text-xl font-extrabold text-jismy-blue mt-1">{result.nutrition_targets?.protein_g} g</p>
                </div>
                <div className="rounded-2xl border border-jismy-border bg-jismy-bg/60 p-4">
                  <p className="text-[11px] text-jismy-muted">Glucides</p>
                  <p className="text-xl font-extrabold text-jismy-blue-light mt-1">{result.nutrition_targets?.carbs_g} g</p>
                </div>
                <div className="rounded-2xl border border-jismy-border bg-jismy-bg/60 p-4">
                  <p className="text-[11px] text-jismy-muted">Lipides</p>
                  <p className="text-xl font-extrabold text-jismy-text mt-1">{result.nutrition_targets?.fat_g} g</p>
                </div>
              </div>

              <div className="rounded-xl border border-jismy-border bg-jismy-bg/60 p-4 text-xs text-jismy-muted space-y-1">
                <p>
                  <strong className="text-jismy-text">IMC :</strong> {result.nutrition_targets?.bmi} ({result.nutrition_targets?.bmi_category}) —{' '}
                  {result.nutrition_targets?.bmi_disclaimer}
                </p>
                <p>
                  <strong className="text-jismy-text">BMR :</strong> {result.nutrition_targets?.bmr} kcal · <strong className="text-jismy-text">TDEE :</strong>{' '}
                  {result.nutrition_targets?.tdee} kcal
                </p>
              </div>

              <div className="flex flex-wrap gap-3 justify-between pt-2">
                <button type="button" onClick={() => setStep(0)} className="jismy-btn-secondary">
                  Modifier mes réponses
                </button>
                <button
                  type="button"
                  disabled={generatingPlan}
                  onClick={handleGenerateAndGo}
                  className="jismy-btn-primary px-6"
                >
                  {generatingPlan ? 'Génération du plan 7 jours...' : 'Générer mon plan 7 jours & accéder au tableau de bord'}
                </button>
              </div>
            </div>
          )}

          {step < 6 && (
            <div className="mt-8 flex items-center justify-between pt-5 border-t border-jismy-border">
              <button
                type="button"
                disabled={step === 0}
                onClick={() => setStep((s) => Math.max(0, s - 1))}
                className="jismy-btn-secondary disabled:opacity-40"
              >
                <ArrowLeft className="h-4 w-4" />
                <span>Précédent</span>
              </button>

              {step < 5 ? (
                <button type="button" onClick={handleNextStep} className="jismy-btn-primary">
                  <span>Suivant</span>
                  <ArrowRight className="h-4 w-4" />
                </button>
              ) : (
                <button
                  type="button"
                  disabled={submitting}
                  onClick={handleSubmitQuiz}
                  className="jismy-btn-primary"
                >
                  {submitting ? 'Calcul en cours...' : 'Calculer mon plan'}
                </button>
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
