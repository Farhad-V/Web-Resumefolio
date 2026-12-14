<?php

namespace Tests\Feature;

use App\Services\DraftPdfRenderer;
use App\Services\PublicationPdfRenderer;
use Tests\TestCase;

class ResumeTemplatePdfTest extends TestCase
{
    public function test_every_template_renders_escaped_headings_and_a_real_pdf_and_fingerprints_layout(): void
    {
        $inputs = ['title' => 'Synthetic resume', 'locale' => 'en', 'version' => 3,
            'entries' => [['id' => '01900000-0000-7000-8000-000000000001', 'text' => 'Independent experience and accessible design.']]];
        $hashes = [];
        foreach (['formal', 'sidebar', 'portfolio'] as $template) {
            $inputs['presentation'] = ['template' => $template, 'sections' => [['entryId' => $inputs['entries'][0]['id'], 'heading' => 'Experience <script>',
                'kind' => 'experience', 'artifactIds' => [], 'youtubeIds' => []]]];
            $html = view('pdf.draft', ['snapshot' => $inputs])->render();
            $this->assertStringContainsString('Experience &lt;script&gt;', $html);
            $this->assertStringNotContainsString('Experience <script>', $html);
            $this->assertStringContainsString($inputs['entries'][0]['text'], $html);
            $this->assertStringStartsWith('%PDF-', app(DraftPdfRenderer::class)->render($inputs));
            $hashes[] = bin2hex(DraftPdfRenderer::fingerprint($inputs));
            $publication = [...$inputs, 'publicationId' => '01900000-0000-7000-8000-000000000002', 'displayName' => 'Synthetic person', 'contactMethod' => 'sample@fixture.invalid'];
            $this->assertStringStartsWith('%PDF-', app(PublicationPdfRenderer::class)->render($publication));
            $reordered = $publication;
            $reordered['presentation'] = array_reverse($publication['presentation'], true);
            $reordered['presentation']['sections'][0] = array_reverse($publication['presentation']['sections'][0], true);
            $this->assertSame(PublicationPdfRenderer::fingerprint($publication), PublicationPdfRenderer::fingerprint($reordered));
            $reordered['presentation']['sections'][0]['heading'] = 'Different heading';
            $this->assertNotSame(PublicationPdfRenderer::fingerprint($publication), PublicationPdfRenderer::fingerprint($reordered));
        }
        $this->assertCount(3, array_unique($hashes));
    }
}
