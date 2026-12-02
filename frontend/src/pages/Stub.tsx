// Temporary placeholder so every route resolves while the real pages are built one by one.
export default function Stub({ title }: { title: string }) {
  return (
    <div className="container page">
      <h1>{title}</h1>
      <p style={{ color: 'var(--text-muted)' }}>This page is not built yet.</p>
    </div>
  );
}
