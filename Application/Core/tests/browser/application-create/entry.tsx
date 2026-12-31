import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ApplicationIndex from '../../../resources/js/pages/ApplicationIndex';
import SubmissionContexts from '../../../resources/js/pages/SubmissionContexts';
import ApplicationDetails from '../../../resources/js/pages/ApplicationDetails';
import SubmittedMaterials from '../../../resources/js/pages/SubmittedMaterials';
import '../../../resources/css/app.css';

const flags = new URLSearchParams(location.search);
const scoped = flags.has('scoped'), recovered = flags.has('recovered');
const resumeId = '22222222-2222-4222-8222-222222222222';
const item = { id: '11111111-1111-4111-8111-111111111111', company: 'Fictional employer', opportunityTitle: 'Developer', status: 'preparing', resumeTitle: scoped ? 'Fictional resume' : null, nextAction: null, followUpDate: null, followUpTimezone: null, archived: false };
const contexts = { resumeId, title: 'Fictional resume', canCreate: true, items: recovered ? [item] : [], previous: null, next: `/resumes/${resumeId}/submissions?page=2` };
const applications = { items: recovered ? [item] : [], previous: null, next: '/workspace/applications?page=2', filters: { q: '', status: 'all', scope: 'all', view: 'all', dueBy: '' }, resumes: { items: [], previous: null, next: null } };
const workspace = { accountLabel: 'Fictional QA account', canAdmin: false, forge: { state: 'not_entitled', url: null } };
const pages = { ApplicationIndex, SubmissionContexts, ApplicationDetails, SubmittedMaterials };
createInertiaApp({
    page: { component: scoped ? 'SubmissionContexts' : 'ApplicationIndex', url: location.pathname, version: null,
        props: { workspace, errors: {}, contexts, applications }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: name => pages[name as keyof typeof pages],
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
