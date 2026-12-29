import { useState } from 'react';

export default function RepositoryDocument({ name, text }: { name: string; text: string }) {
    const [source, setSource] = useState(false);
    const markdown = /\.md$/i.test(name);

    return <>
        {markdown && <div className="pf-explorer-toolbar" role="group" aria-label="Document display">
            <button type="button" className="forge-secondary" aria-pressed={!source} onClick={() => setSource(false)}>Rendered</button>
            <button type="button" className="forge-secondary" aria-pressed={source} onClick={() => setSource(true)}>Source</button>
        </div>}
        {!markdown || source ? <pre className="pf-explorer-code"><code>{text}</code></pre> : (
            <div className="pf-explorer-document">
                {text.split(/\r?\n/).map((line, index) => {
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
