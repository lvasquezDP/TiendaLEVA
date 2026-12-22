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
    const hadController = navigator.serviceWorker.controller !== null;
    let waitingWorker: ServiceWorker | null = null;
    let reloading = false;

    const notifyUpdate = (worker: ServiceWorker) => {
        waitingWorker = worker;
        window.dispatchEvent(new Event('pos-update-available'));
    };

    window.addEventListener('pos-apply-update', () => {
        if (waitingWorker) {
            waitingWorker.postMessage({ type: 'SKIP_WAITING' });
        } else {
            window.location.reload();
        }
    });

    if (hadController) {
        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (reloading) {
                return;
            }

            reloading = true;
            window.location.reload();
        });
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/pos/sw.js', { scope: '/pos/' })
            .then((registration) => {
                if (registration.waiting && navigator.serviceWorker.controller) {
                    notifyUpdate(registration.waiting);
                }

                registration.addEventListener('updatefound', () => {
                    const installing = registration.installing;

                    if (!installing) {
                        return;
                    }

                    installing.addEventListener('statechange', () => {
                        if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                            notifyUpdate(installing);
                        }
                    });
                });

                const checkForUpdate = () => {
                    registration.update().catch(() => undefined);
                };

                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible') {
                        checkForUpdate();
                    }
                });

                window.setInterval(checkForUpdate, 5 * 60 * 1000);
            })
            .catch(() => {
                // El POS sigue funcionando aunque el navegador no permita el service worker.
            });
    });
}
