import { Link } from 'react-router-dom';

/*
 * Terms of use (SRS Business Rule BR-6: "Users are responsible for the
 * information they publish"). Same text as docs/TERMS-OF-USE.md; change both
 * together. Draft written by the project team, not legal advice.
 */
const SECTIONS = [
  {
    title: 'What this service is',
    text: 'Afghanistan Marketplace is a place where people publish advertisements for products and services and contact each other. We do not sell anything, we do not take payments, and we are not a party to any agreement between users.',
  },
  {
    title: 'You are responsible for what you publish',
    text: 'Everything you publish (advertisement titles and descriptions, prices, photos, messages, your name and phone number) is your responsibility. You must be sure that it is true, that you have the right to offer and to show it, and that it does not break the law.',
  },
  {
    title: 'What you must not publish',
    text: 'Anything illegal or stolen; weapons, drugs and other items that cannot be sold legally; false, misleading or fraudulent offers; photos or text you do not have the right to use; other people’s private information; insults, threats or hate; messages that are spam or repeated mass contacts.',
  },
  {
    title: 'Meeting and paying',
    text: 'The site does not handle payment. Check the product or service yourself, and take the usual care when you pay or meet someone. Never send your password to anyone.',
  },
  {
    title: 'Moderation',
    text: 'Administrators may remove an advertisement that breaks these rules and will give a reason to the owner. Administrators may suspend or block an account that breaks these rules. A blocked user’s advertisements are hidden.',
  },
  {
    title: 'Your account',
    text: 'Keep your password secret and use a password you use nowhere else. You are responsible for what is done with your account. Tell an administrator if you think someone else is using it.',
  },
  {
    title: 'Limits',
    text: 'To protect everyone, the service limits how many advertisements an account can keep active (50) and how many new conversations it can start per day (50), and may slow down repeated requests.',
  },
  {
    title: 'Your data',
    text: 'We store the details you give us (name, email, optional phone, your advertisements, photos and messages) and a record of important events (such as logins) to run and protect the service. Passwords are stored only in a scrambled (hashed) form. Photos are re-saved by the server and hidden data in them is removed.',
  },
  {
    title: 'No guarantee',
    text: 'The service is provided as it is. We cannot guarantee that every advertisement or user is honest.',
  },
];

export default function Terms() {
  return (
    <section className="card terms-page">
      <h1>Terms of use</h1>
      <p className="muted">
        Draft text written by the project team for a university project. It is not legal advice.
      </p>

      <ol className="terms-list">
        {SECTIONS.map((section) => (
          <li key={section.title}>
            <h2>{section.title}</h2>
            <p>{section.text}</p>
          </li>
        ))}
      </ol>

      <p>
        <Link to="/">Back to the marketplace</Link>
      </p>
    </section>
  );
}
