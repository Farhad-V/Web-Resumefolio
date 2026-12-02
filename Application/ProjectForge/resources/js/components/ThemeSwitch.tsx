import { useSyncExternalStore } from 'react';

type Theme = 'light' | 'dark';
const key = 'resumefolio-forge-theme';
let memoryTheme: Theme | null = null;
function savedTheme(): Theme | null {
    try { const value = localStorage.getItem(key); return value === 'light' || value === 'dark' ? value : memoryTheme; }
    catch { return memoryTheme; }
}
function apply(theme: Theme) {
    document.documentElement.dataset.theme = theme;
    document.documentElement.style.colorScheme = theme;
}
function subscribe(notify: () => void) {
    const system = matchMedia('(prefers-color-scheme: dark)');
    const refresh = () => { apply(savedTheme() ?? (system.matches ? 'dark' : 'light')); notify(); };
    const storage = (event: StorageEvent) => { if (event.key === key || event.key === null) { memoryTheme = null; refresh(); } };
    window.addEventListener('appearancechange', notify);
    window.addEventListener('storage', storage);
    system.addEventListener('change', refresh);
    return () => { window.removeEventListener('appearancechange', notify); window.removeEventListener('storage', storage); system.removeEventListener('change', refresh); };
}
const snapshot = (): Theme => document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';

export default function ThemeSwitch() {
    const theme = useSyncExternalStore(subscribe, snapshot, () => 'light');
    function choose(value: Theme) {
        memoryTheme = value;
        try { localStorage.setItem(key, value); } catch { /* The current page still supports the chosen mode. */ }
        apply(value);
        window.dispatchEvent(new Event('appearancechange'));
    }
    return <div className="theme-toolbar"><div role="group" aria-label="Color mode"><span>Appearance</span>
        <button type="button" aria-pressed={theme === 'light'} onClick={() => choose('light')}>Light</button>
        <button type="button" aria-pressed={theme === 'dark'} onClick={() => choose('dark')}>Dark</button>
    </div></div>;
}
