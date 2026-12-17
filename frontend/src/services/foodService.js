import api from './api';

export async function searchFoods(query = '', categoryId = '', includeExternal = true) {
  const { data } = await api.get('/foods/search', {
    params: {
      q: query,
      category_id: categoryId || undefined,
      external: includeExternal ? '1' : '0',
    },
  });
  return data.data;
}

export async function getFoodCategories() {
  const { data } = await api.get('/foods/categories');
  return data.data;
}

export async function getFoodById(id) {
  const { data } = await api.get(`/foods/${id}`);
  return data.data;
}

export async function importExternalFood(foodPayload) {
  const { data } = await api.post('/foods/import', foodPayload);
  return data.data;
}

export async function createCustomFood(foodPayload) {
  const { data } = await api.post('/foods', foodPayload);
  return data.data;
}
