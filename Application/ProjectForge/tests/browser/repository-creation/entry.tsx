// Test entry only; all requests are synthetic and intercepted by the browser test.
import { createInertiaApp } from '@inertiajs/react';
import Workspace from '../../../resources/js/pages/Workspace';
import '../../../resources/css/app.css';

createInertiaApp({
    page: {
        component: 'Workspace',
        props: {
            appName: 'ProjectForge', coreUrl: '/core',
            actorId: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            filters: { q: '' }, canCreateRepository: true,
            pendingRepositories: [
                { id: '11111111-1111-4111-8111-111111111111', displayName: 'Synthetic existing request', state: 'provisioning' },
                { id: '22222222-2222-4222-8222-222222222222', displayName: 'Synthetic denied request', state: 'provisioning' },
            ],
            repositories: { data: [], total: 0, currentPage: 1, lastPage: 1, previousUrl: null, nextUrl: null },
        },
        url: location.pathname, version: null, clearHistory: false, encryptHistory: false,
    },
    resolve: () => Workspace,
});
