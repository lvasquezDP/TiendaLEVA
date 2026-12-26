import { useEffect, useRef, useState } from 'react';
import { getCachedProductImage, loadProductImage, subscribeProductImage } from '../images';
import { productInitials } from '../pricing';
import type { PosProduct } from '../types';

interface PosProductImageProps {
    product: PosProduct;
    className?: string;
    testId?: string;
    eager?: boolean;
}

const defaultClassName = 'flex size-14 shrink-0 items-center justify-center rounded-xl bg-neutral-800 text-lg font-bold text-emerald-300';

export default function PosProductImage({ product, className, testId, eager = false }: PosProductImageProps) {
    const baseClass = className ?? defaultClassName;
    const [url, setUrl] = useState<string | null>(() => getCachedProductImage(product));
    const [visible, setVisible] = useState(eager);
    const [failed, setFailed] = useState(false);
    const containerRef = useRef<HTMLDivElement | HTMLImageElement | null>(null);
    const imageKey = product.image_thumb_url ?? '';

    useEffect(() => {
        setFailed(false);

        if (eager || visible) {
            return;
        }

        if (typeof IntersectionObserver === 'undefined') {
            setVisible(true);
            return;
        }

        const node = containerRef.current;
        if (!node) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    setVisible(true);
                    observer.disconnect();
                }
            },
            { rootMargin: '160px' },
        );

        observer.observe(node);

        return () => observer.disconnect();
    }, [eager, visible]);

    useEffect(() => {
        if (!visible || imageKey === '') {
            setUrl(null);
            return;
        }

        let active = true;
        const cached = getCachedProductImage(product);
        if (cached) {
            setUrl(cached);
            return;
        }

        const unsubscribe = subscribeProductImage(product.uuid, () => {
            if (active) {
                setUrl(getCachedProductImage(product));
            }
        });

        void loadProductImage(product).then((nextUrl) => {
            if (active) {
                setUrl(nextUrl);
            }
        });

        return () => {
            active = false;
            unsubscribe();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [visible, product.uuid, imageKey]);

    if (!imageKey || !url || failed) {
        return (
            <div
                ref={(node) => {
                    containerRef.current = node;
                }}
                className={baseClass}
                data-testid={testId ? `${testId}-placeholder` : undefined}
            >
                {productInitials(product.name)}
            </div>
        );
    }

    return (
        <img
            ref={(node) => {
                containerRef.current = node;
            }}
            src={url}
            alt={product.name}
            data-testid={testId}
            onError={() => setFailed(true)}
            className={`${baseClass} bg-white object-contain p-1`}
        />
    );
}
