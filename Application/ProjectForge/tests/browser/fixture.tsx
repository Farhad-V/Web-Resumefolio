// Local test entry only. No application route or authentication bypass is installed.
import { createInertiaApp } from '@inertiajs/react';
import RepositoryDetail from '../../resources/js/pages/RepositoryDetail';
import '../../resources/css/app.css';

const reader = new URLSearchParams(location.search).has('reader');
createInertiaApp({
    page: {
        component: 'RepositoryDetail',
        props: {
            appName: 'ProjectForge', coreUrl: '/core',
            repository: {
                id: '11111111-1111-4111-8111-111111111111',
                displayName: 'Synthetic workspace', role: reader ? 'reader' : 'owner',
            },
            repositoryReadEnabled: true,
        },
        url: location.pathname, version: null,
        clearHistory: false, encryptHistory: false,
    },
    resolve: () => RepositoryDetail,
});
