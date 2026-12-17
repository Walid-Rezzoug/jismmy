import api from './api';

export async function getProgressHistory() {
  const { data } = await api.get('/progress/history');
  return data.data;
}

export async function recordWeightEntry(payload) {
  const { data } = await api.post('/progress/weight', payload);
  return data.data;
}

export async function recordWaistEntry(payload) {
  const { data } = await api.post('/progress/waist', payload);
  return data.data;
}

export async function getProgressReports() {
  const { data } = await api.get('/progress/reports');
  return data.data;
}
