import { Outlet } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';

export default function ProtectedRoute() {
  const { loading } = useAuth();

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-jismy-bg">
        <div className="h-10 w-10 animate-spin rounded-full border-4 border-jismy-blue border-t-transparent" />
      </div>
    );
  }

  return <Outlet />;
}
