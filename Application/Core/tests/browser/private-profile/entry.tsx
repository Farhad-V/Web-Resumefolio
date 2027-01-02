import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import PrivateProfile from '../../../resources/js/pages/PrivateProfile';
import '../../../resources/css/app.css';

const empty = new URLSearchParams(location.search).has('empty');
const limit = new URLSearchParams(location.search).has('limit');
createInertiaApp({
    page: {
        component: 'PrivateProfile', url: '/profile', version: null,
        props: {
            errors: {}, workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } },
            profile: { id: '11111111-1111-4111-8111-111111111111', version: 1, entries: limit ? Array.from({ length: 100 }, (_, index) => ({ id: `00000000-0000-4000-8000-${(index + 1).toString(16).padStart(12, '0')}`, text: `Professional experience ${index + 1}: Köln, München and Nürnberg.` })) : empty ? [] : [
                { id: '22222222-2222-4222-8222-222222222222', text: 'Led a multilingual product team in Köln. Coordinated research, delivery and accessible customer journeys.' },
                { id: '33333333-3333-4333-8333-333333333333', text: 'Developed reliable reporting workflows and helped colleagues turn complex information into clear decisions.' },
            ] },
        }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: () => PrivateProfile,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
