import { useCallback, useEffect, useState } from 'react';

export function useTheme() {
    const [dark, setDark] = useState(() => {
        if (typeof document !== 'undefined') {
            return document.documentElement.classList.contains('dark');
        }

        return false;
    });

    useEffect(() => {
        const stored = localStorage.getItem('ssot-theme');
        const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        const isDark = stored === 'dark' || (!stored && prefersDark);
        setDark(isDark);
        document.documentElement.classList.toggle('dark', isDark);
    }, []);

    const toggleTheme = useCallback(() => {
        setDark((prev) => {
            const next = !prev;
            localStorage.setItem('ssot-theme', next ? 'dark' : 'light');
            document.documentElement.classList.toggle('dark', next);
            return next;
        });
    }, []);

    return { dark, toggleTheme };
}
