import { createRoot } from 'react-dom/client';
import '../../css/pos.css';
import PosApp from './App';

const rootElement = document.getElementById('pos-root');

if (rootElement) {
    const root = createRoot(rootElement);

    root.render(
        <PosApp
            tenantName={rootElement.dataset.tenantName ?? 'Tienda'}
            tenantSlug={rootElement.dataset.tenantSlug ?? ''}
            currency={rootElement.dataset.currency ?? 'MXN'}
            receiptFooter={rootElement.dataset.receiptFooter ?? ''}
        />,
    );
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/pos/sw.js', { scope: '/pos/' }).catch(() => {
            // El POS sigue funcionando aunque el navegador no permita el service worker.
        });
    });
}
