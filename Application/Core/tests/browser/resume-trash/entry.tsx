import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ResumeEditor from '../../../resources/js/pages/ResumeEditor';
import ResumeIndex from '../../../resources/js/pages/ResumeIndex';
import ResumeTrash from '../../../resources/js/pages/ResumeTrash';
import '../../../resources/css/app.css';

createInertiaApp({
    page: {
        component: new URLSearchParams(location.search).has('recover') ? 'ResumeTrash' : new URLSearchParams(location.search).has('editor') ? 'ResumeEditor' : 'ResumeIndex', url: new URLSearchParams(location.search).has('recover') ? `/workspace/resumes/trash${new URLSearchParams(location.search).has('paged') ? '?cursor=synthetic' : ''}` : location.pathname, version: null,
        props: {
            errors: {}, workspace: new URLSearchParams(location.search).has('recover') ? { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } } : null, canTrash: new URLSearchParams(location.search).has('trash'),
            trash: { items: ['en', 'de'].map(locale => ({ resumeId: '11111111-1111-4111-8111-111111111111', title: 'Private resume', locale, version: 2, restoreUntil: '2030-02-02T12:00:00.000000Z' })), previous: new URLSearchParams(location.search).has('paged') ? '/workspace/resumes/trash?cursor=previous' : null, next: new URLSearchParams(location.search).has('paged') ? '/workspace/resumes/trash?cursor=next' : null },
            resumes: [{ id: '11111111-1111-4111-8111-111111111111', title: 'Private resume', locales: ['en'], drafts: [{ locale: 'en', version: 1, canTrash: new URLSearchParams(location.search).has('trash') }] }],
            source: { version: 1, entries: [] },
            draft: { resumeId: '11111111-1111-4111-8111-111111111111', title: 'Private resume', locale: 'en', version: 1, entries: [{ id: '22222222-2222-4222-8222-222222222222', text: 'Saved wording' }], selectedArtifactIds: [], selectedYoutubeIds: [], presentation: { template: 'formal', sections: [] } },
            media: { items: [], selected: [], previous: null, next: null }, youtubeLinks: [], renditions: [],
            uploadedPdf: { current: null, history: [] }, pdfLibrary: { items: [], previous: null, next: null }, pdfDownloads: { version: 1, mode: 'neither', generated: { state: 'disabled', artifactId: null }, uploaded: { state: 'disabled', artifactId: null } },
        }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: name => name === 'ResumeTrash' ? ResumeTrash : name === 'ResumeIndex' ? ResumeIndex : ResumeEditor,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
