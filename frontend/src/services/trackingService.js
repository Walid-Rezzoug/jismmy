import api from './api';

export async function getDailyTracking(date) {
  const { data } = await api.get('/tracking/daily', { params: { date } });
  return data.data;
}

export async function addFoodLog(payload) {
  const { data } = await api.post('/tracking/food', payload);
  return data.data;
}

export async function updateFoodLog(id, payload) {
  const { data } = await api.put(`/tracking/food/${id}`, payload);
  return data.data;
}

export async function deleteFoodLog(id) {
  const { data } = await api.delete(`/tracking/food/${id}`);
  return data.data;
}
