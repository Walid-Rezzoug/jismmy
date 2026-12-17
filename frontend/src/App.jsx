import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { LanguageProvider } from './context/LanguageContext';
import { ThemeProvider } from './context/ThemeContext';
import ProtectedRoute from './components/ProtectedRoute';
import AdminRoute from './components/AdminRoute';
import AppLayout from './components/AppLayout';
import OnboardingQuizPage from './pages/OnboardingQuizPage';
import DashboardPage from './pages/DashboardPage';
import NutritionPage from './pages/NutritionPage';
import MealPlanPage from './pages/MealPlanPage';
import FoodDatabasePage from './pages/FoodDatabasePage';
import DailyTrackerPage from './pages/DailyTrackerPage';
import ProgressPage from './pages/ProgressPage';
import ShoppingListPage from './pages/ShoppingListPage';
import ProfileSettingsPage from './pages/ProfileSettingsPage';
import AdminPage from './pages/AdminPage';

export default function App() {
  return (
    <ThemeProvider>
      <LanguageProvider>
        <AuthProvider>
          <BrowserRouter>
            <Routes>
              <Route element={<ProtectedRoute />}>
                <Route path="/" element={<OnboardingQuizPage />} />
                <Route path="/onboarding" element={<OnboardingQuizPage />} />
                <Route element={<AppLayout />}>
                  <Route path="/dashboard" element={<DashboardPage />} />
                  <Route path="/nutrition" element={<NutritionPage />} />
                  <Route path="/meals" element={<MealPlanPage />} />
                  <Route path="/foods" element={<FoodDatabasePage />} />
                  <Route path="/tracking" element={<DailyTrackerPage />} />
                  <Route path="/progress" element={<ProgressPage />} />
                  <Route path="/shopping" element={<ShoppingListPage />} />
                  <Route path="/settings" element={<ProfileSettingsPage />} />

                  <Route element={<AdminRoute />}>
                    <Route path="/admin" element={<AdminPage />} />
                  </Route>
                </Route>
              </Route>

              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </BrowserRouter>
        </AuthProvider>
      </LanguageProvider>
    </ThemeProvider>
  );
}
