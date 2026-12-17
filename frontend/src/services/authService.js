import api, { setCsrfToken } from './api';

export async function register(payload) {
  const { data } = await api.post('/auth/register', payload);
  if (data?.data?.csrf_token) setCsrfToken(data.data.csrf_token);
  return data.data;
}

export async function login(payload) {
  const { data } = await api.post('/auth/login', payload);
  if (data?.data?.csrf_token) setCsrfToken(data.data.csrf_token);
  return data.data;
}

export async function logout() {
  await api.post('/auth/logout');
  setCsrfToken(null);
}

export async function fetchMe() {
  const { data } = await api.get('/auth/me');
  if (data?.data?.csrf_token) setCsrfToken(data.data.csrf_token);
  return data.data;
}

export async function changePassword(payload) {
  const { data } = await api.put('/auth/password', payload);
  return data;
}

export async function forgotPassword(email) {
  const { data } = await api.post('/auth/forgot-password', { email });
  return data;
}

export async function resetPassword(payload) {
  const { data } = await api.post('/auth/reset-password', payload);
  return data;
}
