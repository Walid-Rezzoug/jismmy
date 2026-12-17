import api from './api';

export async function getAdminStats() {
  const { data } = await api.get('/admin/stats');
  return data.data;
}

export async function getAdminUsers() {
  const { data } = await api.get('/admin/users');
  return data.data;
}

export async function toggleAdminUser(userId) {
  const { data } = await api.put(`/admin/users/${userId}/toggle`);
  return data;
}

export async function createAdminFood(payload) {
  const { data } = await api.post('/admin/foods', payload);
  return data.data;
}

export async function deleteAdminFood(foodId) {
  const { data } = await api.delete(`/admin/foods/${foodId}`);
  return data;
}
