import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { fetchLogs } from '../../api/admin.js';
import { describeError } from '../../api/errors.js';
import Pagination from '../../components/Pagination.jsx';
import { useRequest } from '../../hooks/useRequest.js';
import { formatDateTime } from '../../utils/format.js';

const KNOWN_ACTIONS = [
  'user_registered',
  'login_success',
  'login_failed',
  'login_throttled',
  'login_blocked_account',
  'logout',
  'advertisement_created',
  'advertisement_updated',
  'advertisement_deleted',
  'image_uploaded',
  'image_deleted',
  'message_sent',
  'profile_updated',
  'password_changed',
  'admin_user_suspended',
  'admin_user_blocked',
  'admin_user_activated',
  'admin_ad_removed',
  'admin_ad_restored',
];

/** The audit trail (decision D-2). Read only: nobody can edit or delete these rows. */
export default function AdminLogs() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [form, setForm] = useState({ action: searchParams.get('action') ?? '', user_id: searchParams.get('user_id') ?? '' });
  const key = searchParams.toString();
  const { loading, data: result, error } = useRequest((signal) => fetchLogs(Object.fromEntries(searchParams), signal), key);
  const state = error ? 'error' : loading ? 'loading' : 'ready';
  const logs = result?.data ?? [];
  let message = '';
  if (error) {
    const { message: text, fields } = describeError(error);
    message = fields.user_id || fields.action || text;
  }

  function search(event) {
    event.preventDefault();
    const next = {};
    for (const [name, value] of Object.entries(form)) if (value) next[name] = value;
    setSearchParams(next);
  }

  return (
    <div>
      <h1>Activity log</h1>

      <form className="admin-filters" onSubmit={search} role="search">
        <input list="log-actions" placeholder="Action, e.g. login_failed" aria-label="Action" value={form.action} maxLength={100} onChange={(e) => setForm({ ...form, action: e.target.value })} />
        <datalist id="log-actions">
          {KNOWN_ACTIONS.map((action) => (
            <option key={action} value={action} />
          ))}
        </datalist>
        <input type="number" min="1" placeholder="User id" aria-label="User id" value={form.user_id} onChange={(e) => setForm({ ...form, user_id: e.target.value })} />
        <button type="submit" className="button">
          Filter
        </button>
      </form>

      {state === 'error' && (
        <p className="alert" role="alert">
          {message}
        </p>
      )}
      {state === 'loading' && <p className="muted">Loading…</p>}
      {state === 'ready' && logs.length === 0 && <p className="muted">No entries match.</p>}

      {state === 'ready' && logs.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>When</th>
                <th>Who</th>
                <th>Action</th>
                <th>About</th>
                <th>IP address</th>
              </tr>
            </thead>
            <tbody>
              {logs.map((log) => (
                <tr key={log.id}>
                  <td>{formatDateTime(log.created_at)}</td>
                  <td>{log.user ? `${log.user.name} (#${log.user.id})` : 'not logged in'}</td>
                  <td>
                    <code>{log.action}</code>
                  </td>
                  <td>{log.subject_type ? `${log.subject_type} #${log.subject_id}` : ''}</td>
                  <td>{log.ip_address}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Pagination meta={result?.meta ?? null} onPage={(next) => setSearchParams({ ...Object.fromEntries(searchParams), page: String(next) })} />
    </div>
  );
}
