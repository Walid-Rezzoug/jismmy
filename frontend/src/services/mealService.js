import api from './api';

export async function getMealPlan() {
  const { data } = await api.get('/nutrition/meal-plan');
  return data.data;
}

export async function generateMealPlan(options = {}) {
  const { data } = await api.post('/nutrition/meal-plan', options);
  return data.data;
}

export async function updateMealPlanItem(mealItemId, quantityG, cookingState = null) {
  const { data } = await api.put('/nutrition/meal-plan', {
    meal_item_id: mealItemId,
    quantity_g: quantityG,
    cooking_state: cookingState || undefined,
  });
  return data.data;
}

export async function getMealSubstitutes(mealItemId) {
  const { data } = await api.get(`/programs/substitutes/${mealItemId}`);
  return data.data;
}

export async function substituteMealItem(mealItemId, newFoodId) {
  const { data } = await api.post('/programs/substitute', {
    meal_item_id: mealItemId,
    new_food_id: newFoodId,
  });
  return data.data;
}

export async function deleteMeal(mealId) {
  const { data } = await api.delete(`/programs/${mealId}`);
  return data;
}
