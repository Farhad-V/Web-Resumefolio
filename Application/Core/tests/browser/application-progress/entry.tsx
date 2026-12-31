import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ApplicationProgress from '../../../resources/js/pages/ApplicationProgress';
import ThemeSwitch from '../../../resources/js/components/ThemeSwitch';
import '../../../resources/css/app.css';

const id = '11111111-1111-4111-8111-111111111111';
const recovered = new URLSearchParams(location.search).has('recovered');
const event = { id: '22222222-2222-4222-8222-222222222222', actorId: id, version: 4, fromStatus: 'interview', toStatus: 'offer', fromOfferOutcome: null, toOfferOutcome: 'accepted', reason: 'Saved by server.', effectiveAt: '2026-12-30T12:00:00Z', recordedAt: '2026-12-31T12:00:00Z' };
createInertiaApp({
    page: { component: 'ApplicationProgress', url: location.pathname, version: null,
        props: { workspace: { accountLabel: 'Fictional QA account', canAdmin: false, forge: { state: 'not_entitled', url: null } }, errors: {}, application: { id, company: 'Fictional Company', opportunityTitle: 'Developer', status: recovered ? 'offer' : 'interview', version: recovered ? 4 : 3, offerOutcome: recovered ? 'accepted' : null, canChange: true, materialState: 'incomplete', materialCount: 0, history: { items: recovered ? [event] : [], previous: null, next: null } } },
        rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: () => ApplicationProgress,
    setup({ el, App, props }) { if (el) createRoot(el).render(<><ThemeSwitch /><App {...props} /></>); },
});
