import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ApplicationDetails from '../../../resources/js/pages/ApplicationDetails';
import '../../../resources/css/app.css';

createInertiaApp({
    page: {
        component: 'ApplicationDetails', url: location.pathname, version: null,
        props: { errors: {}, workspace: null, application: {
            id: '11111111-1111-4111-8111-111111111111', resumeId: null,
            company: 'Archive sample', opportunityTitle: 'Developer', status: 'interview', version: 1,
            canCapture: true, opportunityUrl: null, coverLetter: 'Recorded preparation',
            nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin',
        } }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: () => ApplicationDetails,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
