import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import ResumeIndex from '../../../resources/js/pages/ResumeIndex';
import '../../../resources/css/app.css';

const options = new URLSearchParams(location.search);
const id = (index: number) => `00000000-0000-4000-8000-${index.toString(16).padStart(12, '0')}`;
const examples = [
    { id: id(1), title: 'Zürich — Product designer', locales: ['en'] },
    { id: id(2), title: 'Köln — Software engineer', locales: ['en', 'de'] },
    { id: id(3), title: 'Berlin — Research', locales: ['de'] },
    { id: id(4), title: 'Straße portfolio', locales: ['en'], retainedLocales: ['de'] },
    { id: id(5), title: 'Expired archive', locales: [], reclaimedLocales: ['de'] },
    { id: id(6), title: 'Recovered later', locales: [], retainedLocales: ['en'] },
];
createInertiaApp({
    page: {
        component: 'ResumeIndex', url: '/workspace/resumes', version: null,
        props: {
            errors: {}, workspace: { accountLabel: 'Morgan Taylor', canAdmin: false, forge: { state: 'not_entitled', url: null } },
            resumes: options.has('empty') ? [] : options.has('limit') ? Array.from({ length: 100 }, (_, index) => ({ id: id(index + 1), title: `Resume ${index + 1}`, locales: ['en'] })) : examples.map(resume => options.has('trash') ? { ...resume, drafts: resume.locales.map(locale => ({ locale, version: 1, canTrash: resume.id !== id(2) })) } : resume),
            source: { version: 1, entries: options.has('create') ? [{ id: id(101), text: 'Synthetic profile entry to copy.' }] : [] },
        }, rescuedProps: [], flash: {}, rememberedState: {},
    },
    resolve: () => ResumeIndex,
    setup({ el, App, props }) { if (el) createRoot(el).render(<App {...props} />); },
});
