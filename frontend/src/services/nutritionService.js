import api from './api';

export async function calculateNutrition(payload) {
  const { data } = await api.post('/nutrition/calculate', payload);
  return data.data;
}

export async function getNutritionTargets() {
  const { data } = await api.get('/nutrition/targets');
  return data.data;
}

export async function getDashboardData() {
  const { data } = await api.get('/dashboard');
  return data.data;
}
