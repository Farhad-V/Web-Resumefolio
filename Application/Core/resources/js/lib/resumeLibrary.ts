export type ResumeLocale = 'en' | 'de';
export type LibraryResume = {
    id: string;
    title: string;
    locales: ResumeLocale[];
    drafts?: { locale: ResumeLocale; version: number; canTrash: boolean }[];
    retainedLocales?: ResumeLocale[];
    reclaimedLocales?: ResumeLocale[];
};
export type LibraryView = {
    query: string;
    language: 'all' | ResumeLocale;
    state: 'all' | 'active' | 'retained' | 'reclaimed';
    sort: 'original' | 'name-asc' | 'name-desc';
};

const fold = (value: string) => value.normalize('NFKD').replace(/\p{M}/gu, '').toLocaleLowerCase('en').replace(/ß/g, 'ss');
const names = new Intl.Collator('en', { sensitivity: 'base', numeric: true });

export function findResumes(resumes: LibraryResume[], view: LibraryView): LibraryResume[] {
    const terms = fold(view.query).trim().split(/\s+/u).filter(Boolean);
    const result = resumes.filter(resume => {
        const title = fold(resume.title);
        if (!terms.every(term => title.includes(term))) return false;
        const locales = view.state === 'active' ? resume.locales
            : view.state === 'retained' ? resume.retainedLocales ?? []
                : view.state === 'reclaimed' ? resume.reclaimedLocales ?? []
                    : [...resume.locales, ...(resume.retainedLocales ?? []), ...(resume.reclaimedLocales ?? [])];
        return view.language === 'all' ? view.state === 'all' || locales.length > 0 : locales.includes(view.language);
    });
    if (view.sort !== 'original') result.sort((a, b) => names.compare(a.title, b.title) * (view.sort === 'name-desc' ? -1 : 1));
    return result;
}
