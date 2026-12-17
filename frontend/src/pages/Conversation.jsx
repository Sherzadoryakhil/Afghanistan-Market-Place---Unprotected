import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { describeError } from '../api/errors.js';
import { fetchConversation, sendReply } from '../api/messages.js';
import { useRequest } from '../hooks/useRequest.js';
import { formatDateTime } from '../utils/format.js';

const MAX = 2000;
const POLL_MS = 10000;

/** Adds messages to the list, once each, oldest first. */
function merge(previous, incoming) {
  const byId = new Map(previous.map((message) => [message.id, message]));
  incoming.forEach((message) => byId.set(message.id, message));
  return [...byId.values()].sort((a, b) => a.id - b.id);
}

export default function Conversation() {
  const { id } = useParams();

  // First load: the newest 30 messages and the conversation details.
  const { loading, data: first, error } = useRequest((signal) => fetchConversation(id, { page: 1 }, signal), id);
  const state = error ? (error.response?.status === 404 ? 'notfound' : 'error') : loading ? 'loading' : 'ready';

  // Messages that arrive later (older pages, polling, my own sends), kept per conversation.
  const [extra, setExtra] = useState({ id: null, items: [], olderPage: undefined });
  const mine = extra.id === id ? extra : { items: [], olderPage: undefined };

  const messages = merge(first?.data ?? [], mine.items);
  // Next page of OLDER messages: from the first load until the user asks for more.
  const olderPage = mine.olderPage !== undefined ? mine.olderPage : first && first.meta.last_page > 1 ? 2 : null;
  const conversation = first?.conversation ?? null;

  const [text, setText] = useState('');
  const [problem, setProblem] = useState({ message: '', fields: {} });
  const [sending, setSending] = useState(false);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const endRef = useRef(null);

  const addMessages = useCallback(
    (incoming, nextOlderPage) =>
      setExtra((previous) => {
        const base = previous.id === id ? previous : { id, items: [], olderPage: undefined };
        return {
          id,
          items: merge(base.items, incoming),
          olderPage: nextOlderPage === undefined ? base.olderPage : nextOlderPage,
        };
      }),
    [id],
  );

  // Jump to the newest message when the conversation opens.
  useEffect(() => {
    if (state === 'ready') endRef.current?.scrollIntoView();
  }, [state, id]);

  // Check for new messages every 10 seconds while the page is visible.
  useEffect(() => {
    if (state !== 'ready') return undefined;
    const controller = new AbortController();

    const timer = setInterval(() => {
      if (document.hidden) return;
      fetchConversation(id, { page: 1 }, controller.signal)
        .then((body) => addMessages(body.data))
        .catch(() => {
          // A failed check is not worth showing; the next one will try again.
        });
    }, POLL_MS);

    return () => {
      clearInterval(timer);
      controller.abort();
    };
  }, [id, state, addMessages]);

  async function loadOlder() {
    setLoadingOlder(true);
    try {
      const body = await fetchConversation(id, { page: olderPage });
      addMessages(body.data, olderPage < body.meta.last_page ? olderPage + 1 : null);
    } catch (failure) {
      setProblem(describeError(failure));
    } finally {
      setLoadingOlder(false);
    }
  }

  async function handleSend(event) {
    event.preventDefault();
    setSending(true);
    setProblem({ message: '', fields: {} });

    try {
      const sent = await sendReply(id, text);
      addMessages([sent]);
      setText('');
      setTimeout(() => endRef.current?.scrollIntoView({ behavior: 'smooth' }), 0);
    } catch (failure) {
      setProblem(describeError(failure));
    } finally {
      setSending(false);
    }
  }

  if (state === 'loading') return <p className="muted">Loading…</p>;

  if (state === 'notfound') {
    return (
      <section>
        <h1>Conversation not found</h1>
        <p className="muted">It does not exist, or it is not yours.</p>
        <Link to="/messages">Back to messages</Link>
      </section>
    );
  }

  if (state === 'error') {
    return (
      <p className="alert" role="alert">
        Could not load this conversation. Please try again.
      </p>
    );
  }

  const errorText = problem.fields.body || (Object.keys(problem.fields).length === 0 ? problem.message : '');

  return (
    <section className="chat">
      <p>
        <Link to="/messages">← All messages</Link>
      </p>
      <h1 className="chat-title">{conversation.other_user.name}</h1>
      <p className="muted">
        About:{' '}
        {conversation.advertisement ? (
          <Link to={`/ads/${conversation.advertisement.id}`}>{conversation.advertisement.title}</Link>
        ) : (
          'an advertisement that no longer exists'
        )}
      </p>

      {olderPage && (
        <p className="center">
          <button type="button" className="button button-secondary" onClick={loadOlder} disabled={loadingOlder}>
            {loadingOlder ? 'Loading…' : 'Load older messages'}
          </button>
        </p>
      )}

      <ul className="bubbles" aria-live="polite">
        {messages.map((message) => (
          <li key={message.id} className={message.mine ? 'bubble bubble-mine' : 'bubble'}>
            {/* Plain text. React never treats it as HTML, so "<script>" is shown literally. */}
            <p className="bubble-text" dangerouslySetInnerHTML={{ __html: message.body }} />
            <span className="bubble-time">{formatDateTime(message.created_at)}</span>
          </li>
        ))}
      </ul>
      <div ref={endRef} />

      <form className="reply" onSubmit={handleSend} noValidate>
        {errorText && (
          <p className="alert" role="alert">
            {errorText}
          </p>
        )}
        <label htmlFor="reply-body" className="visually-hidden">
          Your reply
        </label>
        <textarea id="reply-body" rows={3} value={text} maxLength={MAX} onChange={(event) => setText(event.target.value)} placeholder="Write a message…" />
        <button type="submit" className="button" disabled={sending || text.trim() === ''}>
          {sending ? 'Sending…' : 'Send'}
        </button>
      </form>
    </section>
  );
}
