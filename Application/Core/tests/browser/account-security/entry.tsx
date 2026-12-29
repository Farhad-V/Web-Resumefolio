import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import PrivateAccount from '../../../resources/js/pages/PrivateAccount';
import TwoFactorSetup from '../../../resources/js/pages/TwoFactorSetup';
import '../../../resources/css/app.css';
const options = new URLSearchParams(location.search);
createInertiaApp({
    page: { component: options.has('factor') ? 'TwoFactorSetup' : 'PrivateAccount', url: options.has('factor') ? '/security/two-factor' : '/account', version: null,
        props: { errors: {}, workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } }, account: { email: 'morgan@example.test', state: 'active' },
            sessions: [{ digest: 'a'.repeat(64), current: true, lastSeen: 1800000000 }, { digest: 'b'.repeat(64), current: false, lastSeen: 1799999000 }],
            enabled: options.get('factor') !== 'pending', mandatory: options.has('mandatory'), secret: options.get('factor') === 'pending' ? 'SYNTHETICSETUPKEY' : null, qr: null,
        }, rescuedProps: [], flash: {}, rememberedState: {}, },
    resolve: name => name === 'TwoFactorSetup' ? TwoFactorSetup : PrivateAccount,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
