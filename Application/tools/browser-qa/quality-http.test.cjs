const test=require('node:test');
const assert=require('node:assert/strict');
const {pageProps,Client}=require('./quality-http.cjs');

test('reads actual Inertia 3 script pages without interpreting embedded text',()=>{
    const props={draft:{entries:[{text:'Köln & München <script>alert(1)</script>'}],version:7}};
    const encoded=JSON.stringify({component:'ResumeEditor',props}).replaceAll('<','\\u003c');
    assert.deepEqual(pageProps(`<div id="app"></div><script data-page="app" type="application/json">${encoded}</script>`),props);
});
test('retains the legacy entity-encoded Inertia page contract',()=>{
    assert.deepEqual(pageProps('<div data-page="{&quot;props&quot;:{&quot;text&quot;:&quot;A &amp; B&quot;}}"></div>'),{text:'A & B'});
    assert.throws(()=>pageProps('<html>unavailable</html>'));
});
test('quality HTTP transport refuses non-loopback origins and authority-style paths',async()=>{
    for(const url of ['https://example.test','http://192.0.2.1:8000','http://localhost:8000'])assert.throws(()=>new Client(url));
    const client=new Client('http://127.0.0.1:8000');
    await assert.rejects(client.request('//example.test/private'));
    await assert.rejects(client.request('https://example.test/private'));
});
