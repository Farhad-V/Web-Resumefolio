// Test entry only. This renders the actual Workspace; no production route,
// identity bypass, real credential, or backend service is installed.
import { createInertiaApp } from '@inertiajs/react';
import Workspace from '../../../resources/js/pages/Workspace';
import '../../../resources/css/app.css';

const disabled = new URLSearchParams(location.search).has('disabled');

createInertiaApp({
    page: {
        component: 'Workspace',
        props: {
            appName: 'ProjectForge',
            coreUrl: '/core',
            actorId: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            filters: { q: '' },
            gitCredentialsEnabled: !disabled,
            canCreateRepository: false,
            repositories: { data: [], total: 0, currentPage: 1, lastPage: 1, previousUrl: null, nextUrl: null },
        },
        url: location.pathname + location.search, version: null,
        clearHistory: false, encryptHistory: false,
    },
    resolve: () => Workspace,
});
