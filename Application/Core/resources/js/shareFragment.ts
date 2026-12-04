type FragmentWindow = Pick<Window, 'location' | 'history' | 'addEventListener' | 'removeEventListener'>;

export function bindShareFragment(source: FragmentWindow, onToken: (token: string) => void): () => void {
    function capture() {
        const fragment = source.location.hash;
        if (!fragment) return;
        onToken(/^#[a-f0-9]{64}$/.test(fragment) ? fragment.slice(1) : '');
        source.history.replaceState(source.history.state, '', source.location.pathname + source.location.search);
    }
    function changed() {
        if (!source.location.hash) onToken('');
        else capture();
    }
    capture();
    source.addEventListener('hashchange', changed);
    return () => source.removeEventListener('hashchange', changed);
}
