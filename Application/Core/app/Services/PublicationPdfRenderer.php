<?php

namespace App\Services;

class PublicationPdfRenderer extends DraftPdfRenderer
{
    public const IDENTITY = 'dompdf-3.1.6/trusted-publication-v1';

    public static function fingerprint(array $inputs): string
    {
        $canonical = ['publicationId' => $inputs['publicationId'], 'title' => $inputs['title'], 'locale' => $inputs['locale'], 'version' => $inputs['version'],
            'displayName' => $inputs['displayName'], 'contactMethod' => $inputs['contactMethod'],
            'entries' => array_map(fn ($entry) => ['id' => $entry['id'], 'text' => $entry['text']], $inputs['entries'])];
        if (isset($inputs['presentation'])) {
            $canonical['presentation'] = ResumePresentation::fingerprint($inputs['presentation']);
        }

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR), true);
    }

    public function render(array $inputs): string
    {
        return $this->renderHtml(view('pdf.publication', ['snapshot' => $inputs])->render());
    }
}
