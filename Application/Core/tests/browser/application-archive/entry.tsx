import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ApplicationDetails from '../../../resources/js/pages/ApplicationDetails';
import ApplicationTrash from '../../../resources/js/pages/ApplicationTrash';
import '../../../resources/css/app.css';
const flags = new URLSearchParams(location.search);
const recovered = flags.has('recovered'), recoveredTrash = flags.has('recoveredTrash');

createInertiaApp({
    page: {
        component: recoveredTrash ? 'ApplicationTrash' : 'ApplicationDetails', url: location.pathname, version: null,
        props: { errors: {}, workspace: null, trash: { items: recoveredTrash ? [{ id: '11111111-1111-4111-8111-111111111111', company: 'Archive sample', opportunityTitle: 'Developer', version: 2, archived: false, restoreUntil: '2030-02-02T12:00:00.000000Z' }] : [], previous: null, next: null }, application: {
            id: '11111111-1111-4111-8111-111111111111', resumeId: null,
            company: recovered ? 'Saved by server' : 'Archive sample', opportunityTitle: 'Developer', status: 'interview', version: recovered ? 2 : 1,
            canCapture: !flags.has('recoveredArchive'), canTrash: new URLSearchParams(location.search).has('trash'), opportunityUrl: null, coverLetter: 'Recorded preparation',
            nextAction: 'Follow up', followUpDate: '2030-01-02', followUpTimezone: 'Europe/Berlin',
            reminderState: flags.has('completedReminder') ? 'completed' : flags.has('reminder') ? 'upcoming' : null,
        } }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: name => name === 'ApplicationTrash' ? ApplicationTrash : ApplicationDetails,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
