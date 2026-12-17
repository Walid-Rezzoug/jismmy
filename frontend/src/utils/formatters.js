export function formatNumber(value, decimals = 0) {
  const num = Number(value);
  if (Number.isNaN(num)) return '0';
  return num.toFixed(decimals);
}

export function getLocalIsoDate(date = new Date()) {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

export function getLocalizedName(item, lang = 'fr') {
  if (!item) return '';
  if (lang === 'ar') return item.name_ar || item.name_fr || item.name_en || '';
  if (lang === 'en') return item.name_en || item.name_fr || '';
  return item.name_fr || item.name_en || '';
}

export function getLocalizedMealName(meal, lang = 'fr') {
  if (!meal) return '';
  if (lang === 'ar') return meal.meal_name_ar || meal.meal_name_fr || meal.meal_name_en || '';
  if (lang === 'en') return meal.meal_name_en || meal.meal_name_fr || '';
  return meal.meal_name_fr || meal.meal_name_en || '';
}

export function formatShoppingWeight(grams, unit = 'g') {
  const val = Number(grams) || 0;
  if (unit === 'g' && val >= 1000) {
    return `${(val / 1000).toFixed(2)} kg`;
  }
  return `${Math.round(val)} ${unit}`;
}
