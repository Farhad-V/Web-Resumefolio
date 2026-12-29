export type SourceChange = { id: string; draftText: string | null; sourceText: string | null; protectedOverride: boolean };
export type SourceChangeKind = 'protected' | 'unchanged' | 'add' | 'remove' | 'replace';

export function sourceChangeKind(change: SourceChange): SourceChangeKind {
    if (change.protectedOverride) return 'protected';
    if (change.draftText === change.sourceText) return 'unchanged';
    if (change.draftText === null) return 'add';
    return change.sourceText === null ? 'remove' : 'replace';
}
export function selectedSourceChanges(changes: SourceChange[], ids: string[]): SourceChange[] {
    const selected = new Set(ids);
    return changes.filter(change => selected.has(change.id) && !['protected', 'unchanged'].includes(sourceChangeKind(change)));
}
export function sourceResultSize(entryCount: number, selected: SourceChange[]): number {
    return entryCount + selected.filter(change => sourceChangeKind(change) === 'add').length - selected.filter(change => sourceChangeKind(change) === 'remove').length;
}
