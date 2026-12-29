const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

function qualityState(file) {
    const root = path.dirname(path.resolve(file));
    const state = JSON.parse(fs.readFileSync(file, 'utf8').replace(/^\uFEFF/, ''));
    assert.match(state.run, /^[a-f0-9]{32}$/);
    assert.equal(path.basename(root), `quality-${state.run}`);
    assert.ok([`rf-local-quality-${state.run}`,`rf-local-quality-${state.run}-restore`].includes(state.project));
    for (const url of Object.values(state.urls)) assert.match(url, /^http:\/\/127\.0\.0\.1:[0-9]+$/);
    const fixture = JSON.parse(fs.readFileSync(path.join(root, 'core-fixture.json'), 'utf8').replace(/^\uFEFF/, ''));
    assert.equal(fixture.run, state.run);
    return { state, root, fixture };
}

class Client {
    constructor(base) { assert.match(base, /^http:\/\/127\.0\.0\.1:[0-9]+$/); this.base = base; this.cookies = new Map(); }
    async request(url, method = 'GET', body) {
        assert.ok(url.startsWith('/') && !url.startsWith('//'));
        const headers = { Accept: 'application/json', Cookie: [...this.cookies].map(([key,value]) => `${key}=${value}`).join('; ') };
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            headers['X-XSRF-TOKEN'] = decodeURIComponent(this.cookies.get('XSRF-TOKEN') || '');
        }
        const response = await fetch(this.base + url, { method, headers, body: body === undefined ? undefined : JSON.stringify(body), redirect: 'manual', signal: AbortSignal.timeout(10000) });
        for (const cookie of response.headers.getSetCookie()) {
            const pair = cookie.split(';', 1)[0]; const separator = pair.indexOf('=');
            this.cookies.set(pair.slice(0,separator), pair.slice(separator+1));
        }
        const text = await response.text();
        return { status: response.status, text, location: response.headers.get('location'), retryAfter: response.headers.get('retry-after'), json: () => JSON.parse(text), cookies: this.cookies };
    }
    async login(user) {
        assert.equal((await this.request('/login')).status, 200);
        const response = await this.request('/login', 'POST', { email: user.email, password: user.password });
        assert.equal(response.status, 302, 'real login must succeed');
        assert.ok(response.location.endsWith('/workspace'));
    }
    async viewer(user, token) {
        assert.equal((await this.request('/shared')).status, 200);
        assert.equal((await this.request('/shared/access','POST',{shareToken:token,password:user.password})).status,200);
    }
}
function pageProps(html) {
    const script = /<script\b[^>]*data-page="[^"]*"[^>]*type="application\/json"[^>]*>([\s\S]*?)<\/script>/.exec(html);
    if (script) return JSON.parse(script[1]).props;
    const match = /data-page="([^"]+)"/.exec(html);
    assert.ok(match, 'an actual Inertia page is required');
    const value = match[1].replace(/&quot;/g,'"').replace(/&#039;/g,"'").replace(/&lt;/g,'<').replace(/&gt;/g,'>').replace(/&amp;/g,'&');
    return JSON.parse(value).props;
}
module.exports = { qualityState, Client, pageProps };
