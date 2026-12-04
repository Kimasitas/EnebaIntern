import HomeBlockView from '../components/HomeBlocks';
import { useApi } from '../hooks/useApi';
import type { HomeBlock } from '../lib/types';

/** The page is just the list of blocks the backend sends, in order. Nothing about their content is hardcoded here. */
export default function Home() {
  const layout = useApi<{ blocks: HomeBlock[] }>('/api/home');

  return (
    <div className="container page home">
      {layout.status === 'loading' && <div className="banner banner-skeleton" />}
      {layout.status === 'error' && <p className="row-error">Couldn't load the homepage ({layout.message}).</p>}
      {layout.status === 'ok' && layout.data.blocks.map((b) => <HomeBlockView key={b.id} block={b} />)}
    </div>
  );
}
