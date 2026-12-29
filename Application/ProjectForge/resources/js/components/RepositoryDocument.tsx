import { useState } from 'react';

export default function RepositoryDocument({ name, text }: { name: string; text: string }) {
    const [source, setSource] = useState(false);
    const markdown = /\.md$/i.test(name);
    const lines = markdown ? text.split(/\r?\n/, 2001) : [];
    const canRender = markdown && lines.length <= 2000;
    const showSource = source || !canRender;

    return <>
        {markdown && <div className="pf-explorer-toolbar" role="group" aria-label="Document display">
            <button type="button" className="forge-secondary" disabled={!canRender} aria-pressed={!showSource} onClick={() => setSource(false)}>Rendered</button>
            <button type="button" className="forge-secondary" aria-pressed={showSource} onClick={() => setSource(true)}>Source</button>
        </div>}
        {markdown && !canRender && <p className="pf-explorer-empty" role="status">Documents over 2,000 lines are displayed as source.</p>}
        {showSource ? <pre className="pf-explorer-code"><code>{text}</code></pre> : (
            <div className="pf-explorer-document">
                {lines.map((line, index) => {
                    // Plain text only: never interpret repository HTML, links or media.
                    const heading = /^(#{1,6})\s+(.+)$/.exec(line);
                    if (!line.trim()) return null;
                    const Tag = heading ? `h${Math.min(6, heading[1].length + 1)}` as 'h2' | 'h3' | 'h4' | 'h5' | 'h6' : 'p';
                    return <Tag key={index}>{heading ? heading[2] : line}</Tag>;
                })}
            </div>
        )}
    </>;
}
