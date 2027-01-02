import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import PrivateAccount from '../../../resources/js/pages/PrivateAccount';
import TwoFactorSetup from '../../../resources/js/pages/TwoFactorSetup';
import AccountAdministration from '../../../resources/js/pages/AccountAdministration';
import AuthForm from '../../../resources/js/pages/AuthForm';
import ActivateAccount from '../../../resources/js/pages/ActivateAccount';
import InviteAccount from '../../../resources/js/pages/InviteAccount';
import '../../../resources/css/app.css';
const options = new URLSearchParams(location.search);
const auth = options.get('auth') as 'login' | 'forgot' | 'reset' | 'challenge' | 'confirm' | 'activate' | null;
const authUrl = auth === 'reset' || auth === 'activate' ? location.pathname + location.search : auth ? ({login:'/login',forgot:'/forgot-password',reset:'/reset-password',challenge:'/two-factor-challenge',confirm:'/user/confirm-password'}[auth]) : null;
let authResolves = 0;
createInertiaApp({
    page: { component: options.has('invite') ? 'InviteAccount' : auth === 'activate' ? 'ActivateAccount' : auth ? 'AuthForm' : options.has('admin') ? 'AccountAdministration' : options.has('factor') ? 'TwoFactorSetup' : 'PrivateAccount', url: authUrl ?? (options.has('invite') ? '/admin/invitations' : options.has('admin') ? '/admin/accounts' : options.has('factor') ? '/security/two-factor' : '/account'), version: null,
        props: { errors: {}, mode: auth, workspace: { accountLabel: 'Morgan Taylor', canAdmin: options.has('admin') || options.has('invite'), forge: { state: 'not_entitled', url: null } }, account: { email: 'morgan@example.test', state: 'active' },
            accounts: options.has('empty') ? [] : [
                { id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', email: 'morgan@example.test', state: 'active', isAdmin: true, version: 1, self: true },
                { id: 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', email: 'operations.owner.' + 'x'.repeat(100) + '@example.test', state: 'active', isAdmin: false, version: 1, self: false },
                { id: 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', email: 'invited@example.test', state: 'invited', isAdmin: false, version: 1, self: false },
            ], page: 1, hasMore: false,
            sessions: [{ digest: 'a'.repeat(64), current: true, lastSeen: 1800000000 }, { digest: 'b'.repeat(64), current: false, lastSeen: 1799999000 }],
            enabled: options.get('factor') !== 'pending' && options.get('factor') !== 'off', mandatory: options.has('mandatory'), secret: options.get('factor') === 'pending' ? 'SYNTHETICSETUPKEY' : null, qr: null,
        }, rescuedProps: [], flash: {}, rememberedState: {}, },
    resolve: name => {
        const component = name === 'InviteAccount' ? InviteAccount : name === 'ActivateAccount' ? ActivateAccount : name === 'AuthForm' ? AuthForm : name === 'AccountAdministration' ? AccountAdministration : name === 'TwoFactorSetup' ? TwoFactorSetup : PrivateAccount;
        // Model a split production chunk completing after initial URL cleanup.
        if (((auth === 'reset' && name === 'AuthForm') || (auth === 'activate' && name === 'ActivateAccount')) && ++authResolves === 2) return new Promise<typeof component>(resolve => {
            const finish = () => { if (location.hash) requestAnimationFrame(finish); else resolve(component); };
            requestAnimationFrame(finish);
        });
        return component;
    },
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
