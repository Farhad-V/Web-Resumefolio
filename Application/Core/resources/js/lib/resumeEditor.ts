import type { Entry } from '../components/ResumeForms';
import type { Presentation } from '../components/ResumeDocument';

export function presentationForSave(entries: Entry[], presentation: Presentation, artifactIds: string[], youtubeIds: string[]): Presentation {
    return {
        ...presentation,
        sections: entries.flatMap(entry => {
            const section = presentation.sections.find(item => item.entryId === entry.id);
            return section ? [{ ...section, artifactIds: section.artifactIds.filter(id => artifactIds.includes(id)), youtubeIds: section.youtubeIds.filter(id => youtubeIds.includes(id)) }] : [];
        }),
    };
}

export function moveEntry(entries: Entry[], index: number, direction: number): Entry[] {
    const target = index + direction;
    if (index < 0 || index >= entries.length || target < 0 || target >= entries.length) return entries;
    const result = [...entries];
    [result[index], result[target]] = [result[target], result[index]];
    return result;
}

export function validateEntries(entries: Entry[]): { index: number; message: string } | null {
    for (const [index, entry] of entries.entries()) {
        if (!entry.text.trim()) return { index, message: 'Enter content for this section before saving.' };
        if ([...entry.text].length > 2000) return { index, message: 'Section content must not exceed 2,000 characters.' };
    }
    return null;
}
