import { useEffect, useId, useRef, useState } from 'react';

export default function SensitiveActionReview({ title, description, acknowledgment, confirmLabel, busy, disabled = false, onConfirm, onCancel }: {
    title: string; description: string; acknowledgment: string; confirmLabel: string; busy: boolean; disabled?: boolean; onConfirm: () => void; onCancel: () => void;
}) {
    const [checked, setChecked] = useState(false);
    const id = useId(), heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => { heading.current?.focus(); }, []);
    return <section className="security-confirmation" aria-labelledby={id}>
        <h2 id={id} ref={heading} tabIndex={-1}>{title}</h2><p>{description}</p>
        <label><input type="checkbox" checked={checked} disabled={busy} onChange={event => setChecked(event.target.checked)} />{acknowledgment}</label>
        <div className="security-actions"><button type="button" disabled={busy} onClick={onCancel} className="security-secondary">Cancel</button><button type="button" disabled={busy || disabled || !checked} onClick={() => { if (checked && !busy && !disabled) onConfirm(); }} className="workspace-primary">{busy ? 'Working…' : confirmLabel}</button></div>
    </section>;
}
