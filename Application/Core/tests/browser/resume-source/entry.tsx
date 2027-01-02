import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ResumeSource from '../../../resources/js/pages/ResumeSource';
import '../../../resources/css/app.css';
const id = (n: number) => `00000000-0000-4000-8000-${n.toString(16).padStart(12, '0')}`;
const options = new URLSearchParams(location.search);
const changes = options.has('empty') ? [] : options.has('limit') ? [
    ...Array.from({ length: 100 }, (_, index) => ({ id: id(index + 1), draftText: `Saved entry ${index + 1}`, sourceText: index === 99 ? null : `Saved entry ${index + 1}`, protectedOverride: false })),
    { id: id(101), draftText: null, sourceText: 'A new profile entry.', protectedOverride: false },
] : [
    { id: id(1), draftText: 'Led the original project in Köln.', sourceText: 'Led the expanded project in Köln and München.', protectedOverride: false },
    { id: id(2), draftText: null, sourceText: 'New professional achievement.', protectedOverride: false },
    { id: id(3), draftText: 'A retired professional entry.', sourceText: null, protectedOverride: false },
    { id: id(4), draftText: 'Same saved wording.', sourceText: 'Same saved wording.', protectedOverride: false },
    { id: id(5), draftText: 'Independently tailored wording.', sourceText: 'Reusable profile wording.', protectedOverride: true },
];
createInertiaApp({
    page: {
        component: 'ResumeSource', url: `/resumes/${id(10)}/drafts/de/source`, version: null,
        props: {
            errors: {}, workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } },
            draft: { resumeId: id(10), title: 'Köln — Product designer', locale: 'de', version: 4, entries: changes.filter(change => change.draftText !== null).map(change => ({ id: change.id, text: change.draftText })) }, sourceVersion: 7,
            changes,
        }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: () => ResumeSource,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
