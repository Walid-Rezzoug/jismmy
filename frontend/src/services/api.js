import axios from 'axios';

const baseURL = (import.meta.env.VITE_API_URL || '/api').replace(/\/+$/, '');

const api = axios.create({
  baseURL,
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
  },
});

let csrfToken = null;

export function setCsrfToken(token) {
  csrfToken = token || null;
}

async function fetchFreshCsrfToken() {
  const res = await axios.get(`${baseURL}/auth/csrf`, { withCredentials: true });
  const token = res?.data?.data?.csrf_token || null;
  if (token) csrfToken = token;
  return token;
}

api.interceptors.request.use(async (config) => {
  const method = (config.method || 'get').toUpperCase();
  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    if (!csrfToken) {
      try {
        await fetchFreshCsrfToken();
      } catch {
        // Proceed; server will respond cleanly if unreachable
      }
    }
    if (csrfToken) {
      config.headers['X-CSRF-Token'] = csrfToken;
    }
  }
  return config;
});

api.interceptors.response.use(
  (response) => {
    const contentType = String(response?.headers?.['content-type'] || '');
    if (
      typeof response.data === 'string' ||
      contentType.includes('text/html') ||
      (response.data && typeof response.data === 'object' && response.data.success === false)
    ) {
      const msg =
        (typeof response.data === 'object' && response.data?.message) ||
        'API PHP inaccessible. Vérifiez que le backend PHP/MySQL est déployé et que VITE_API_URL pointe vers votre serveur API.';
      return Promise.reject(Object.assign(new Error(msg), { friendlyMessage: msg, response }));
    }
    return response;
  },
  async (error) => {
    const originalConfig = error?.config;
    if (
      error?.response?.status === 403 &&
      originalConfig &&
      !originalConfig._csrfRetried &&
      !['GET', 'HEAD', 'OPTIONS'].includes((originalConfig.method || 'get').toUpperCase())
    ) {
      originalConfig._csrfRetried = true;
      try {
        const fresh = await fetchFreshCsrfToken();
        if (fresh) {
          originalConfig.headers = { ...originalConfig.headers, 'X-CSRF-Token': fresh };
          return api(originalConfig);
        }
      } catch {
        // Fall through to standard error formatting
      }
    }

    const data = error?.response?.data;
    const message =
      (typeof data === 'object' && data?.message) ||
      (error?.response?.status === 404 && baseURL.startsWith('/')
        ? 'API PHP introuvable sur ce domaine. Configurez VITE_API_URL vers votre serveur PHP.'
        : error?.message) ||
      'An unexpected error occurred';
    return Promise.reject(Object.assign(error, { friendlyMessage: message }));
  }
);

export default api;
