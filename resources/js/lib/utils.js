import { clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';
import { route as ziggyRoute } from 'ziggy-js';

export function cn(...inputs) {
    return twMerge(clsx(inputs));
}

export function route(name, params, absolute) {
    if (typeof window !== 'undefined' && typeof window.route === 'function') {
        return window.route(name, params, absolute);
    }

    return ziggyRoute(name, params, absolute);
}
