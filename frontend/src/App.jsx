import { Route, Routes } from 'react-router-dom';
import Layout from './components/Layout.jsx';
import ProtectedRoute from './components/ProtectedRoute.jsx';
import AdminLayout from './components/AdminLayout.jsx';
import AdminRoute from './components/AdminRoute.jsx';
import Account from './pages/Account.jsx';
import AdminAds from './pages/admin/AdminAds.jsx';
import AdminDashboard from './pages/admin/AdminDashboard.jsx';
import AdminLogs from './pages/admin/AdminLogs.jsx';
import AdminUsers from './pages/admin/AdminUsers.jsx';
import AdDetail from './pages/AdDetail.jsx';
import Conversation from './pages/Conversation.jsx';
import CreateAd from './pages/CreateAd.jsx';
import EditAd from './pages/EditAd.jsx';
import Home from './pages/Home.jsx';
import Inbox from './pages/Inbox.jsx';
import Login from './pages/Login.jsx';
import MyAds from './pages/MyAds.jsx';
import NotFound from './pages/NotFound.jsx';
import Register from './pages/Register.jsx';
import Terms from './pages/Terms.jsx';
import './ads.css';
import './forms.css';
import './messages.css';
import './admin.css';
import './terms.css';

export default function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        {/* Public pages */}
        <Route index element={<Home />} />
        <Route path="ads/:id" element={<AdDetail />} />
        <Route path="login" element={<Login />} />
        <Route path="register" element={<Register />} />
        <Route path="terms" element={<Terms />} />

        {/* Pages that need a login. This only decides what is SHOWN.
            The backend decides what is ALLOWED. */}
        <Route element={<ProtectedRoute />}>
          <Route path="account" element={<Account />} />
          <Route path="ads/new" element={<CreateAd />} />
          <Route path="ads/:id/edit" element={<EditAd />} />
          <Route path="my-ads" element={<MyAds />} />
          <Route path="messages" element={<Inbox />} />
          <Route path="messages/:id" element={<Conversation />} />

          {/* Administrators only (the backend enforces it too) */}
          <Route path="admin" element={<AdminRoute />}>
            <Route element={<AdminLayout />}>
              <Route index element={<AdminDashboard />} />
              <Route path="users" element={<AdminUsers />} />
              <Route path="advertisements" element={<AdminAds />} />
              <Route path="logs" element={<AdminLogs />} />
            </Route>
          </Route>
        </Route>

        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  );
}
