import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

type Grecaptcha = {
    ready: (callback: () => void) => void;
    render: (element: HTMLElement, options: object) => number;
    reset: (widgetId: number) => void;
};

declare global {
    interface Window {
        grecaptcha?: Grecaptcha;
        onRecaptchaLoad?: () => void;
    }
}

/**
 * reCAPTCHA v2 checkbox; renders nothing when the superadmin has it off.
 * The widget adds its own `g-recaptcha-response` field for plain forms.
 * Change `resetKey` after a failed submit, since a token works only once.
 */
export default function Recaptcha({
    onVerify,
    resetKey,
}: {
    onVerify?: (token: string) => void;
    resetKey?: unknown;
}) {
    const siteKey = usePage().props.recaptchaSiteKey as string | null;
    const container = useRef<HTMLDivElement>(null);
    const widgetId = useRef<number | null>(null);
    const callback = useRef(onVerify);

    useEffect(() => {
        callback.current = onVerify;
    });

    useEffect(() => {
        if (!siteKey) {
            return;
        }

        const render = () => {
            if (container.current && widgetId.current === null) {
                widgetId.current = window.grecaptcha!.render(
                    container.current,
                    {
                        sitekey: siteKey,
                        callback: (token: string) => callback.current?.(token),
                        'expired-callback': () => callback.current?.(''),
                    },
                );
            }
        };

        if (window.grecaptcha) {
            window.grecaptcha.ready(render);

            return;
        }

        window.onRecaptchaLoad = render;

        if (!document.getElementById('recaptcha-script')) {
            const script = document.createElement('script');
            script.id = 'recaptcha-script';
            script.src =
                'https://www.google.com/recaptcha/api.js?onload=onRecaptchaLoad&render=explicit';
            script.async = true;
            document.head.appendChild(script);
        }
    }, [siteKey]);

    useEffect(() => {
        if (widgetId.current !== null) {
            window.grecaptcha?.reset(widgetId.current);
        }
    }, [resetKey]);

    return siteKey ? <div ref={container} /> : null;
}
