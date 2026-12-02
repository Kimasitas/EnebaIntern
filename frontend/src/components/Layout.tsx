import { Outlet } from 'react-router-dom';
import Header from './Header';

export default function Layout() {
  return (
    <>
      <Header />
      <main>
        <Outlet />
      </main>
      <footer className="site-footer">
        <div className="container">
          Keystone is a demo marketplace built for an internship assignment. No real payments are taken and no real keys are sold.
        </div>
      </footer>
    </>
  );
}
