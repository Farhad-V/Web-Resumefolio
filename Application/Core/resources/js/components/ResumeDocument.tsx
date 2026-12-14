import type { ReactNode } from 'react';
import './ResumeDocument.css';

export type TemplateId = 'formal' | 'sidebar' | 'portfolio';
export type SectionKind = 'summary' | 'experience' | 'education' | 'skills' | 'languages' | 'projects' | 'certificates' | 'interests' | 'custom';
export type ResumeSection = { entryId: string; heading: string; kind: SectionKind; artifactIds: string[]; youtubeIds: string[] };
export type Presentation = { template: TemplateId; sections: ResumeSection[] };
export type ViewerSection = { entryIndex: number; heading: string; kind: SectionKind; fileIndexes: number[]; youtubeIndexes: number[] };
export type ViewerPresentation = { template: TemplateId; sections: ViewerSection[] };
export const templates: { id: TemplateId; name: string; description: string }[] = [
    { id: 'formal', name: 'Formal', description: 'One clear column. A focused, traditional resume.' },
    { id: 'sidebar', name: 'Two-column', description: 'Skills and languages beside your experience. Stacks on mobile.' },
    { id: 'portfolio', name: 'Portfolio', description: 'Project and experience cards with room for supporting media.' },
];
export const sectionKinds: { id: SectionKind; name: string }[] = [
    { id: 'summary', name: 'Profile / summary' }, { id: 'experience', name: 'Work experience / internship' },
    { id: 'education', name: 'Education' }, { id: 'skills', name: 'Skills' }, { id: 'languages', name: 'Languages' },
    { id: 'projects', name: 'Projects' }, { id: 'certificates', name: 'Certificates / courses' },
    { id: 'interests', name: 'Interests' }, { id: 'custom', name: 'Custom section' },
];

export default function ResumeDocument({ title, name, contact, locale = 'en', entries, presentation, renderMedia }: {
    title: string; name?: string; contact?: string; locale?: string;
    entries: { id?: string; text: string }[]; presentation?: Presentation | ViewerPresentation;
    renderMedia?: (entryIndex: number) => ReactNode;
}) {
    const template = presentation?.template ?? 'formal';
    const items = entries.map((entry, index) => {
        const section = presentation?.sections.find(s => 'entryId' in s ? s.entryId === entry.id : s.entryIndex === index);
        return { entry, index, section };
    });
    const secondary = (kind?: SectionKind) => template === 'sidebar' && ['skills', 'languages', 'interests'].includes(kind ?? '');
    const section = ({ entry, index, section: details }: typeof items[number]) => <section key={entry.id ?? index} className="resume-document-entry">
        {details?.heading && <h3>{details.heading}</h3>}
        <p>{entry.text}</p>
        {renderMedia && <div className="resume-document-media">{renderMedia(index)}</div>}
    </section>;
    const side = items.filter(item => secondary(item.section?.kind));
    return <article lang={locale} className={`resume-document resume-document--${template}`} aria-label={locale === 'de' ? 'Lebenslauf Vorschau' : 'Resume preview'}>
        <header><h2>{name || title}</h2>{name && <p className="resume-document-title">{title}</p>}{contact && <p>{contact}</p>}</header>
        <div className={`resume-document-body ${side.length ? 'has-sidebar' : ''}`}>
            {side.length > 0 && <aside aria-label={locale === 'de' ? 'Kompetenzen und Sprachen' : 'Skills and languages'}>{side.map(section)}</aside>}
            <div className="resume-document-main">{items.filter(item => !secondary(item.section?.kind)).map(section)}{entries.length === 0 && <p>{locale === 'de' ? 'Noch keine Abschnitte.' : 'Add a section to begin your resume.'}</p>}</div>
        </div>
    </article>;
}
