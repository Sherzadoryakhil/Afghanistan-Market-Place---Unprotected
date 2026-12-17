import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { fetchAdminUsers, setUserStatus } from '../../api/admin.js';
import { describeError } from '../../api/errors.js';
import { useAuth } from '../../auth/useAuth.js';
import Pagination from '../../components/Pagination.jsx';
import { useRequest } from '../../hooks/useRequest.js';
import { formatDate } from '../../utils/format.js';

// Which button to offer for each current status (REQ-24).
const ACTIONS = {
  active: [
    { to: 'suspended', label: 'Suspend' },
    { to: 'blocked', label: 'Block' },
  ],
  suspended: [
    { to: 'active', label: 'Reactivate' },
    { to: 'blocked', label: 'Block' },
  ],
  blocked: [
    { to: 'active', label: 'Reactivate' },
    { to: 'suspended', label: 'Suspend' },
  ],
};

export default function AdminUsers() {
  const { user: me } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();
  const params = {
    q: searchParams.get('q') ?? '',
    status: searchParams.get('status') ?? '',
    role: searchParams.get('role') ?? '',
    page: searchParams.get('page') ?? '',
  };

  const [form, setForm] = useState({ q: params.q, status: params.status, role: params.role });
  const [rowErrors, setRowErrors] = useState({});
  const [busyId, setBusyId] = useState(null);

  const { loading, data: result, error, mutate } = useRequest((signal) => fetchAdminUsers(Object.fromEntries(searchParams), signal), searchParams.toString());
  const state = error ? 'error' : loading ? 'loading' : 'ready';
  const message = error ? describeError(error).message : '';
  const users = result?.data ?? [];

  function search(event) {
    event.preventDefault();
    const next = {};
    for (const [name, value] of Object.entries(form)) if (value) next[name] = value;
    setSearchParams(next);
  }

  async function change(target, action) {
    const ok = window.confirm(`${action.label} ${target.name} (${target.email})?`);
    if (!ok) return;

    setBusyId(target.id);
    setRowErrors((previous) => ({ ...previous, [target.id]: '' }));

    try {
      const updated = await setUserStatus(target.id, action.to);
      mutate((previous) => ({ ...previous, data: previous.data.map((row) => (row.id === updated.id ? updated : row)) }));
    } catch (failure) {
      setRowErrors((previous) => ({ ...previous, [target.id]: describeError(failure).message }));
    } finally {
      setBusyId(null);
    }
  }

  return (
    <div>
      <h1>Users</h1>

      <form className="admin-filters" onSubmit={search} role="search">
        <input type="search" placeholder="Name or email" aria-label="Search users" value={form.q} maxLength={100} onChange={(e) => setForm({ ...form, q: e.target.value })} />
        <select aria-label="Status" value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
          <option value="">Any status</option>
          <option value="active">Active</option>
          <option value="suspended">Suspended</option>
          <option value="blocked">Blocked</option>
        </select>
        <select aria-label="Role" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>
          <option value="">Any role</option>
          <option value="user">User</option>
          <option value="admin">Administrator</option>
        </select>
        <button type="submit" className="button">
          Search
        </button>
      </form>

      {state === 'error' && (
        <p className="alert" role="alert">
          {message}
        </p>
      )}
      {state === 'loading' && <p className="muted">Loading…</p>}
      {state === 'ready' && users.length === 0 && <p className="muted">No users match.</p>}

      {state === 'ready' && users.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Joined</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              {users.map((row) => {
                // Administrators are managed from the command line only (D-14).
                const locked = row.role === 'admin' || row.id === me.id;
                return (
                  <tr key={row.id}>
                    <td>{row.name}</td>
                    <td>{row.email}</td>
                    <td>{row.role}</td>
                    <td>
                      <span className={`pill status-${row.status === 'active' ? 'active' : 'removed'}`}>{row.status}</span>
                    </td>
                    <td>{formatDate(row.created_at)}</td>
                    <td>
                      {locked ? (
                        <span className="muted">—</span>
                      ) : (
                        <span className="row-actions">
                          {ACTIONS[row.status]?.map((action) => (
                            <button key={action.to} type="button" className="link-button" disabled={busyId === row.id} onClick={() => change(row, action)}>
                              {action.label}
                            </button>
                          ))}
                        </span>
                      )}
                      {rowErrors[row.id] && (
                        <small className="error-text" role="alert">
                          {rowErrors[row.id]}
                        </small>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      <Pagination meta={result?.meta ?? null} onPage={(next) => setSearchParams({ ...Object.fromEntries(searchParams), page: String(next) })} />
    </div>
  );
}
