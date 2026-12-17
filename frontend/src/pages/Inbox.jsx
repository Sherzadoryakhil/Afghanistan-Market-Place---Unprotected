import { Link, useSearchParams } from 'react-router-dom';
import { describeError } from '../api/errors.js';
import { fetchConversations } from '../api/messages.js';
import { useRequest } from '../hooks/useRequest.js';
import Pagination from '../components/Pagination.jsx';
import { formatDateTime } from '../utils/format.js';

export default function Inbox() {
  const [searchParams, setSearchParams] = useSearchParams();
  const page = searchParams.get('page') ?? '1';

  const { loading, data: result, error } = useRequest((signal) => fetchConversations({ page }, signal), page);
  const status = error ? 'error' : loading ? 'loading' : 'ready';
  const message = error ? describeError(error).message : '';
  const conversations = result?.data ?? [];

  return (
    <section>
      <h1>Messages</h1>

      {status === 'error' && (
        <p className="alert" role="alert">
          {message}
        </p>
      )}
      {status === 'loading' && <p className="muted">Loading…</p>}
      {status === 'ready' && conversations.length === 0 && (
        <p className="muted">
          No conversations yet. Open an <Link to="/">advertisement</Link> and message the seller.
        </p>
      )}

      {status === 'ready' && conversations.length > 0 && (
        <ul className="inbox">
          {conversations.map((conversation) => (
            <li key={conversation.id}>
              <Link to={`/messages/${conversation.id}`} className={conversation.unread_count > 0 ? 'inbox-item inbox-unread' : 'inbox-item'}>
                <div className="inbox-top">
                  <strong>{conversation.other_user.name}</strong>
                  <span className="muted">{formatDateTime(conversation.last_message_at)}</span>
                </div>
                <div className="muted">
                  About: {conversation.advertisement ? conversation.advertisement.title : 'an advertisement that no longer exists'}
                  {' · '}you are the {conversation.my_role}
                </div>
                {conversation.last_message && (
                  <div className="inbox-preview">
                    {conversation.last_message.mine ? 'You: ' : ''}
                    {conversation.last_message.preview}
                  </div>
                )}
                {conversation.unread_count > 0 && <span className="badge-count">{conversation.unread_count} new</span>}
              </Link>
            </li>
          ))}
        </ul>
      )}

      <Pagination meta={result?.meta ?? null} onPage={(next) => setSearchParams({ page: String(next) })} />
    </section>
  );
}
