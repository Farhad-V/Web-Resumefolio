import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ResumeEditor from '../../../resources/js/pages/ResumeEditor';
import ResumeTrash from '../../../resources/js/pages/ResumeTrash';
import '../../../resources/css/app.css';

createInertiaApp({
    page: {
        component: 'ResumeEditor', url: location.pathname, version: null,
        props: {
            errors: {}, workspace: null, canTrash: new URLSearchParams(location.search).has('trash'),
            draft: { resumeId: '11111111-1111-4111-8111-111111111111', title: 'Private resume', locale: 'en', version: 1, entries: [{ id: '22222222-2222-4222-8222-222222222222', text: 'Saved wording' }], selectedArtifactIds: [], selectedYoutubeIds: [], presentation: { template: 'formal', sections: [] } },
            media: { items: [], selected: [], previous: null, next: null }, youtubeLinks: [], renditions: [],
            uploadedPdf: { current: null, history: [] }, pdfLibrary: { items: [], previous: null, next: null }, pdfDownloads: { version: 1, mode: 'neither', generated: { state: 'disabled', artifactId: null }, uploaded: { state: 'disabled', artifactId: null } },
        }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: name => name === 'ResumeTrash' ? ResumeTrash : ResumeEditor,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
