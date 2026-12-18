const test = require('node:test');
const assert = require('node:assert/strict');
const {videoLink, factorChallenge, accountAction} = require('./workspace-domain.js');

test('video links normalize supported HTTPS paths without fetching a provider', () => {
    assert.deepEqual(videoLink('https://youtu.be/demo1234abc?feature=shared'), {id:'demo1234abc',url:'https://www.youtube.com/watch?v=demo1234abc'});
    assert.equal(videoLink('https://www.youtube.com/shorts/demo1234abc').id,'demo1234abc');
    for (const url of ['javascript:alert(1)','http://youtu.be/demo1234abc','https://youtube.com.evil.test/watch?v=demo1234abc','https://user:pass@youtube.com/watch?v=demo1234abc','https://youtube.com/watch?v=demo1234abc&v=another1234','https://youtu.be/short']) assert.equal(videoLink(url),null);
});
test('factor verification fails closed and a recovery sample is single use', () => {
    const original = {verified:false,usedRecovery:false,status:'pending'};
    assert.equal(factorChallenge(original,{method:'factor',outcome:'invalid'}).verified,false);
    const used = factorChallenge(original,{method:'recovery',outcome:'valid'});
    assert.equal(used.verified,true);
    assert.equal(factorChallenge({...used,verified:false},{method:'recovery',outcome:'valid'}).status,'used-recovery');
    const expired = factorChallenge(original,{method:'factor',outcome:'expired'});
    assert.equal(factorChallenge(expired,{method:'factor',outcome:'valid'}).verified,false);
    assert.equal(original.usedRecovery,false);
});
test('administration is current, scoped, versioned and preserves original records', () => {
    const account = {status:'active',revision:2,sessions:2};
    assert.equal(accountAction(account,{kind:'suspend',revision:2},'member').error,'denied');
    assert.equal(accountAction(account,{kind:'suspend',revision:1},'admin').error,'stale');
    assert.equal(accountAction(account,{kind:'suspend',revision:2,self:true},'admin').error,'denied');
    const suspended = accountAction(account,{kind:'suspend',revision:2},'admin').account;
    assert.equal(suspended.status,'suspended');
    assert.equal(accountAction(suspended,{kind:'restore',revision:3},'admin').account.status,'active');
    assert.equal(accountAction(account,{kind:'revoke',revision:2},'admin').account.sessions,0);
    assert.equal(account.status,'active');
    assert.equal(account.revision,2);
});
test('invitation retry cannot issue a second accepted invitation', () => {
    const invited = {status:'invited',revision:1,inviteSent:false};
    const accepted = accountAction(invited,{kind:'invite',revision:1},'admin').account;
    assert.equal(accepted.inviteSent,true);
    assert.equal(accountAction(accepted,{kind:'invite',revision:2},'admin').error,'unavailable');
});
