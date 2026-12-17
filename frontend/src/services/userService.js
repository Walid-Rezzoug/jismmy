import api from './api';

export async function getUserProfile() {
  const { data } = await api.get('/users/profile');
  return data.data;
}

export async function updateUserProfile(payload) {
  const { data } = await api.put('/users/profile', payload);
  return data.data;
}

export async function exportUserData() {
  const { data } = await api.get('/users/export');
  return data.data;
}

export async function deleteUserAccount() {
  const { data } = await api.delete('/users/account');
  return data;
}

export async function getOnboarding() {
  const { data } = await api.get('/onboarding/profile');
  return data.data;
}

export async function submitOnboarding(payload) {
  const { data } = await api.post('/onboarding/save', payload);
  return data.data;
}
