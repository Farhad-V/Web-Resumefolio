<?php

namespace App\Services;

class ResumePresentation
{
    public const TEMPLATES = ['formal', 'sidebar', 'portfolio'];

    public const KINDS = ['summary', 'experience', 'education', 'skills', 'languages', 'projects', 'certificates', 'interests', 'custom'];

    public static function normalize(array $presentation, array $entries, array $files, array $youtube, bool $strict = true): array
    {
        $template = $presentation['template'] ?? 'formal';
        abort_unless(in_array($template, self::TEMPLATES, true), 422, 'Choose an available resume template.');
        $entryIds = array_column($entries, 'id');
        $sections = [];
        $seen = [];
        foreach ($presentation['sections'] ?? [] as $section) {
            $id = $section['entryId'];
            if (! in_array($id, $entryIds, true)) {
                abort_if($strict, 422, 'Choose a section from this draft.');

                continue;
            }
            abort_if(in_array($id, $seen, true), 422, 'Each entry has one section configuration.');
            $seen[] = $id;
            $artifactIds = $section['artifactIds'] ?? [];
            $youtubeIds = $section['youtubeIds'] ?? [];
            abort_if(count(array_unique($artifactIds)) !== count($artifactIds) || count(array_unique($youtubeIds)) !== count($youtubeIds), 422, 'Select each media item once per section.');
            abort_if($strict && (array_diff($artifactIds, $files) !== [] || array_diff($youtubeIds, $youtube) !== []), 422, 'Section media must be selected for this draft first.');
            $sections[] = ['entryId' => $id, 'heading' => $section['heading'] ?? '', 'kind' => $section['kind'] ?? 'custom',
                'artifactIds' => array_values(array_intersect($artifactIds, $files)), 'youtubeIds' => array_values(array_intersect($youtubeIds, $youtube))];
        }

        return ['template' => $template, 'sections' => $sections];
    }

    public static function pdfEvidence(array $snapshot, string $id): bool
    {
        foreach ($snapshot['presentation']['sections'] ?? [] as $section) {
            if (in_array($id, $section['artifactIds'], true)) {
                return true;
            }
        }

        return false;
    }

    public static function fingerprint(array $presentation): array
    {
        return ['template' => $presentation['template'], 'sections' => array_map(fn ($section) => [
            'entryId' => $section['entryId'], 'heading' => $section['heading'], 'kind' => $section['kind'],
            'artifactIds' => array_values($section['artifactIds']), 'youtubeIds' => array_values($section['youtubeIds']),
        ], $presentation['sections'])];
    }
}
