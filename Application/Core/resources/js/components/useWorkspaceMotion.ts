import { useSyncExternalStore } from 'react';

const storageKey = 'resumefolio-core-motion-paused';
const changeEvent = 'resumefolio-core-motion-change';
let memoryPaused = false;

function readPaused() {
    try {
        const value = localStorage.getItem(storageKey);
        return value === 'true' ? true : value === 'false' ? false : memoryPaused;
    } catch { return memoryPaused; }
}

function subscribePreference(notify: () => void) {
    const changed = (event: StorageEvent) => {
        if (event.key === storageKey || event.key === null) { memoryPaused = false; notify(); }
    };
    window.addEventListener(changeEvent, notify);
    window.addEventListener('storage', changed);
    return () => { window.removeEventListener(changeEvent, notify); window.removeEventListener('storage', changed); };
}

function subscribeSystem(notify: () => void) {
    const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
    preference.addEventListener('change', notify);
    return () => preference.removeEventListener('change', notify);
}

const systemSnapshot = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default function useWorkspaceMotion() {
    const manuallyPaused = useSyncExternalStore(subscribePreference, readPaused, () => true);
    const systemReduced = useSyncExternalStore(subscribeSystem, systemSnapshot, () => true);
    function toggleMotion() {
        if (systemReduced) return;
        memoryPaused = !manuallyPaused;
        try { localStorage.setItem(storageKey, String(memoryPaused)); } catch { /* The current tab still supports pause. */ }
        window.dispatchEvent(new Event(changeEvent));
    }
    return { paused: manuallyPaused || systemReduced, systemReduced, toggleMotion };
}
