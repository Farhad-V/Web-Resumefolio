"use strict";

const WorkspacePreviewDomain = (() => {
    function videoLink(input) {
        try {
            const url = new URL(input.trim());
            if (url.protocol !== 'https:' || url.username || url.password || url.port) return null;
            let id;
            if (url.hostname === 'youtu.be') id = url.pathname.slice(1);
            else if (['youtube.com', 'www.youtube.com', 'm.youtube.com'].includes(url.hostname)) {
                if (url.pathname === '/watch' && url.searchParams.getAll('v').length === 1) id = url.searchParams.get('v');
                else id = /^\/(?:shorts|embed)\/([^/]+)$/.exec(url.pathname)?.[1];
            }
            return /^[A-Za-z0-9_-]{11}$/.test(id ?? '') ? { id, url:'https://www.youtube.com/watch?v=' + id } : null;
        } catch { return null; }
    }

    function factorChallenge(state, action) {
        if (action.outcome === 'expired') return { ...state, verified:false, status:'expired' };
        if (state.status === 'expired') return { ...state, verified:false, status:'expired' };
        if (!['factor', 'recovery'].includes(action.method) || action.outcome !== 'valid') return { ...state, verified:false, status:'invalid' };
        if (action.method === 'recovery' && state.usedRecovery) return { ...state, verified:false, status:'used-recovery' };
        return { ...state, verified:true, usedRecovery:state.usedRecovery || action.method === 'recovery', status:'verified' };
    }

    function accountAction(account, action, actor) {
        if (actor !== 'admin' || action.self) return { error:'denied' };
        if (account.revision !== action.revision) return { error:'stale' };
        const next = { ...account, revision:account.revision + 1 };
        if (action.kind === 'invite' && account.status === 'invited' && !account.inviteSent) next.inviteSent = true;
        else if (action.kind === 'suspend' && account.status === 'active') next.status = 'suspended';
        else if (action.kind === 'restore' && account.status === 'suspended') next.status = 'active';
        else if (action.kind === 'revoke' && account.status === 'active') next.sessions = 0;
        else return { error:'unavailable' };
        return { account:next };
    }
    return Object.freeze({ videoLink, factorChallenge, accountAction });
})();
if (typeof module !== 'undefined' && module.exports) module.exports = WorkspacePreviewDomain;
