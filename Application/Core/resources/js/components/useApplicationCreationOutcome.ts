import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

// Both application creation entry points use the same idempotent command contract.
export default function useApplicationCreationOutcome(processing: boolean, errors: Record<string, unknown>) {
    const [uncertain, setUncertain] = useState(false);
    const active = useRef(false), feedback = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const unknown = (event: Event) => {
            if (!active.current) return;
            event.preventDefault();
            setUncertain(true);
        };
        const network = router.on('networkError', unknown), http = router.on('httpException', unknown);
        return () => { network(); http(); };
    }, []);
    useEffect(() => {
        if (uncertain || Object.keys(errors).length > 0) feedback.current?.focus();
    }, [uncertain, errors]);
    useEffect(() => {
        const stop = router.on('before', event => { if (processing) event.preventDefault(); });
        const unload = (event: BeforeUnloadEvent) => { if (processing) event.preventDefault(); };
        window.addEventListener('beforeunload', unload);
        return () => { stop(); window.removeEventListener('beforeunload', unload); };
    }, [processing]);
    return {
        uncertain, feedback,
        begin() {
            if (active.current || processing || uncertain) return false;
            active.current = true;
            return true;
        },
        onCancel() { setUncertain(true); },
        onFinish() { active.current = false; },
    };
}
