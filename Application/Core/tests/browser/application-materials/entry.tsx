import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import SubmittedMaterials from '../../../resources/js/pages/SubmittedMaterials';
import SubmissionEvent from '../../../resources/js/pages/SubmissionEvent';
import ThemeSwitch from '../../../resources/js/components/ThemeSwitch';
import '../../../resources/css/app.css';

const appId = '11111111-1111-4111-8111-111111111111';
const resumeId = '22222222-2222-4222-8222-222222222222';
const path = `/resumes/${resumeId}/submission-contexts/${appId}`;
const flags = new URLSearchParams(location.search);
const file = { id: '33333333-3333-4333-8333-333333333333', name: 'Fictional resume.pdf', detectedMime: 'application/pdf', locale: 'en' };
const eventId = '44444444-4444-4444-8444-444444444444';
const event = { id: eventId, eventNo: 1, submittedAt: '2026-12-30T12:00:00Z', submittedTimezone: 'Europe/Berlin', correctsEventId: null,
    context: { company: 'Fictional Company', opportunityTitle: 'Developer', channel: 'email', note: 'Fictional report', correctionReason: null },
    material: { locale: 'en', resumeMode: 'uploaded', coverLetterKind: 'none', actualCoverLetter: null, coverLetterSha256: null, files: [{ ...file, sha256: 'a'.repeat(64), bytes: 42, purpose: 'resume' }] } };
const workspace = { accountLabel: 'Fictional QA account', canAdmin: false, forge: { state: 'not_entitled', url: null } };
createInertiaApp({
    page: { component: flags.has('event') ? 'SubmissionEvent' : 'SubmittedMaterials', url: location.pathname, version: null,
        props: { workspace, errors: {}, csrfToken: 'synthetic', event, path, application: { id: appId, resumeId, company: 'Fictional Company', opportunityTitle: 'Developer', version: 3, status: 'submitted', canCapture: !flags.has('archived'), preparation: {}, files: [file], events: [{ id: eventId, eventNo: 1, submittedAt: event.submittedAt }], captures: [], filePrevious: null, fileNext: null, eventPrevious: null, eventNext: null } },
        rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: name => name === 'SubmissionEvent' ? SubmissionEvent : SubmittedMaterials,
    setup({ el, App, props }) { if (el) createRoot(el).render(<><ThemeSwitch /><App {...props} /></>); },
});
