import api from './api';

export async function getShoppingList() {
  const { data } = await api.get('/shopping-list');
  return data.data;
}

export async function generateShoppingList() {
  const { data } = await api.post('/shopping-list/generate');
  return data.data;
}

export async function addManualShoppingItem(payload) {
  const { data } = await api.post('/shopping-list', payload);
  return data.data;
}

export async function updateShoppingItem(id, payload) {
  const { data } = await api.put(`/shopping-list/item/${id}`, payload);
  return data.data;
}

export async function deleteShoppingItem(id) {
  const { data } = await api.delete(`/shopping-list/item/${id}`);
  return data.data;
}
