<?php

namespace App\Services\Communications;

use App\Support\SafeUploadValidator;
use App\Traits\SanitizesRichHtml;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class DocxTemplateImporterService
{
    use SanitizesRichHtml;

    public function __construct(
        protected EmailHtmlRendererService $renderer,
    ) {}

    /**
     * @return array{
     *     filename: string,
     *     candidates: array<int, array{
     *         name: string,
     *         subject: string,
     *         suggested_category: ?string,
     *         body_html: string,
     *         variables: array<int, array<string, mixed>>
     *     }>
     * }
     */
    public function parseDocx(UploadedFile $file): array
    {
        SafeUploadValidator::assertSafeOfficeOrPdf($file, ['docx'], 'file');

        $realPath = $file->getRealPath();
        $zip = new ZipArchive;
        if (! $realPath || $zip->open($realPath) !== true) {
            throw ValidationException::withMessages([
                'file' => 'No se pudo abrir el documento Word (.docx). Verifica que no esté dañado.',
            ]);
        }

        try {
            $documentXml = $zip->getFromName('word/document.xml');
            if (! is_string($documentXml) || trim($documentXml) === '') {
                throw ValidationException::withMessages([
                    'file' => 'El archivo .docx no contiene un documento válido (word/document.xml).',
                ]);
            }

            $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
        } finally {
            $zip->close();
        }

        $relationships = $this->parseRelationships(is_string($relsXml) ? $relsXml : '');

        $dom = new DOMDocument;
        $prevUseErrors = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($documentXml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (! $loaded) {
            throw ValidationException::withMessages([
                'file' => 'No se pudo interpretar el contenido XML del documento Word.',
            ]);
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $bodyNodes = $xpath->query('/w:document/w:body/*');
        $blocks = [];

        if ($bodyNodes !== false) {
            foreach ($bodyNodes as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }

                if ($node->localName === 'p') {
                    $blocks[] = $this->parseParagraph($node, $xpath, $relationships);
                } elseif ($node->localName === 'tbl') {
                    $blocks[] = [
                        'type' => 'table',
                        'html' => $this->parseTable($node, $xpath, $relationships),
                        'text' => '',
                    ];
                }
            }
        }

        $sections = $this->splitIntoSections($blocks, pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $candidates = [];

        foreach ($sections as $section) {
            $rawName = trim($section['name']) !== '' ? trim($section['name']) : 'Plantilla importada';
            $subject = $rawName;
            $suggestedCategory = null;
            $bodyParts = $section['html_parts'];

            // Extract optional Asunto: / Categoría: metadata from the first 3 paragraphs
            for ($i = 0; $i < min(3, count($section['text_lines'])); $i++) {
                $line = trim($section['text_lines'][$i]);
                if (preg_match('/^(?:asunto|subject)\s*:\s*(.+)$/iu', $line, $m)) {
                    $subject = trim($m[1]);
                    unset($bodyParts[$i]);
                } elseif (preg_match('/^(?:categor[ií]a|category)\s*:\s*(.+)$/iu', $line, $m)) {
                    $suggestedCategory = trim($m[1]);
                    unset($bodyParts[$i]);
                }
            }

            $rawHtml = implode("\n", array_values($bodyParts));
            $normalizedSubject = $this->renderer->normalizePlaceholders($subject);
            $normalizedBody = $this->renderer->normalizePlaceholders($rawHtml);
            $cleanBody = $this->sanitizeRichHtml($normalizedBody) ?? '<p></p>';
            $variables = $this->renderer->syncVariableDefinitions($normalizedSubject, $cleanBody);

            $candidates[] = [
                'name' => $rawName,
                'subject' => $normalizedSubject,
                'suggested_category' => $suggestedCategory,
                'body_html' => $cleanBody,
                'variables' => $variables,
            ];
        }

        return [
            'filename' => $file->getClientOriginalName(),
            'candidates' => $candidates,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function parseRelationships(string $relsXml): array
    {
        if (trim($relsXml) === '') {
            return [];
        }

        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($relsXml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $ok) {
            return [];
        }

        $map = [];
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            if (! $rel instanceof DOMElement) {
                continue;
            }
            $id = $rel->getAttribute('Id');
            $target = $rel->getAttribute('Target');
            $mode = strtolower($rel->getAttribute('TargetMode'));
            if ($id !== '' && $target !== '' && ($mode === 'external' || str_starts_with($target, 'http') || str_starts_with($target, 'mailto:'))) {
                $lower = strtolower(trim($target));
                if (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://') || str_starts_with($lower, 'mailto:')) {
                    $map[$id] = trim($target);
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $relationships
     * @return array{type: string, html: string, text: string}
     */
    protected function parseParagraph(DOMElement $p, DOMXPath $xpath, array $relationships): array
    {
        $styleNode = $xpath->query('./w:pPr/w:pStyle', $p)?->item(0);
        $styleVal = $styleNode instanceof DOMElement ? strtolower($styleNode->getAttribute('w:val')) : '';
        $isList = ($xpath->query('./w:pPr/w:numPr', $p)?->length ?? 0) > 0;

        $innerHtml = '';
        $plainText = '';

        foreach ($p->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 'r') {
                [$rHtml, $rText] = $this->parseRun($child, $xpath);
                $innerHtml .= $rHtml;
                $plainText .= $rText;
            } elseif ($child->localName === 'hyperlink') {
                $relId = $child->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
                $href = $relationships[$relId] ?? '';
                $linkHtml = '';
                $linkText = '';
                foreach ($xpath->query('./w:r', $child) ?: [] as $run) {
                    if ($run instanceof DOMElement) {
                        [$rHtml, $rText] = $this->parseRun($run, $xpath);
                        $linkHtml .= $rHtml;
                        $linkText .= $rText;
                    }
                }
                if ($href !== '' && $linkHtml !== '') {
                    $innerHtml .= '<a href="'.e($href).'" target="_blank" rel="noopener noreferrer">'.$linkHtml.'</a>';
                } else {
                    $innerHtml .= $linkHtml;
                }
                $plainText .= $linkText;
            }
        }

        $plainText = trim($plainText);
        if ($plainText === '') {
            return ['type' => 'empty', 'html' => '', 'text' => ''];
        }

        if (preg_match('/^(heading1|titulo1|ttulo1|title)$/i', $styleVal)) {
            return ['type' => 'h1', 'html' => '<h2>'.$innerHtml.'</h2>', 'text' => $plainText];
        }
        if (preg_match('/^(heading2|titulo2|ttulo2|subtitle)$/i', $styleVal)) {
            return ['type' => 'h2', 'html' => '<h2>'.$innerHtml.'</h2>', 'text' => $plainText];
        }
        if (preg_match('/^(heading3|titulo3|ttulo3)$/i', $styleVal)) {
            return ['type' => 'h3', 'html' => '<h3>'.$innerHtml.'</h3>', 'text' => $plainText];
        }
        if ($isList) {
            return ['type' => 'li', 'html' => '<li>'.$innerHtml.'</li>', 'text' => $plainText];
        }

        return ['type' => 'p', 'html' => '<p>'.$innerHtml.'</p>', 'text' => $plainText];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function parseRun(DOMElement $r, DOMXPath $xpath): array
    {
        $bold = ($xpath->query('./w:rPr/w:b', $r)?->length ?? 0) > 0;
        $italic = ($xpath->query('./w:rPr/w:i', $r)?->length ?? 0) > 0;
        $underline = ($xpath->query('./w:rPr/w:u', $r)?->length ?? 0) > 0;

        $html = '';
        $text = '';

        foreach ($r->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 't') {
                $val = $child->textContent;
                $html .= e($val);
                $text .= $val;
            } elseif ($child->localName === 'br') {
                $html .= '<br>';
                $text .= "\n";
            } elseif ($child->localName === 'tab') {
                $html .= ' ';
                $text .= ' ';
            }
        }

        if ($html === '') {
            return ['', ''];
        }

        if ($bold) {
            $html = '<strong>'.$html.'</strong>';
        }
        if ($italic) {
            $html = '<em>'.$html.'</em>';
        }
        if ($underline) {
            $html = '<u>'.$html.'</u>';
        }

        return [$html, $text];
    }

    /**
     * @param  array<string, string>  $relationships
     */
    protected function parseTable(DOMElement $tbl, DOMXPath $xpath, array $relationships): string
    {
        $rowsHtml = '';
        foreach ($xpath->query('./w:tr', $tbl) ?: [] as $tr) {
            if (! $tr instanceof DOMElement) {
                continue;
            }
            $cellsHtml = '';
            foreach ($xpath->query('./w:tc', $tr) ?: [] as $tc) {
                if (! $tc instanceof DOMElement) {
                    continue;
                }
                $cellParts = [];
                foreach ($xpath->query('./w:p', $tc) ?: [] as $p) {
                    if ($p instanceof DOMElement) {
                        $parsed = $this->parseParagraph($p, $xpath, $relationships);
                        if ($parsed['html'] !== '') {
                            $cellParts[] = $parsed['html'];
                        }
                    }
                }
                $cellsHtml .= '<td>'.implode('', $cellParts).'</td>';
            }
            if ($cellsHtml !== '') {
                $rowsHtml .= '<tr>'.$cellsHtml.'</tr>';
            }
        }

        return $rowsHtml !== '' ? '<table><tbody>'.$rowsHtml.'</tbody></table>' : '';
    }

    /**
     * @param  array<int, array{type: string, html: string, text: string}>  $blocks
     * @return array<int, array{name: string, html_parts: array<int, string>, text_lines: array<int, string>}>
     */
    protected function splitIntoSections(array $blocks, string $fallbackName): array
    {
        $h1Count = count(array_filter($blocks, static fn (array $b): bool => $b['type'] === 'h1'));
        $sections = [];
        $current = ['name' => $fallbackName, 'html_parts' => [], 'text_lines' => []];
        $inList = false;
        $listBuffer = [];

        $flushList = static function () use (&$inList, &$listBuffer, &$current): void {
            if ($inList && $listBuffer !== []) {
                $current['html_parts'][] = '<ul>'.implode('', $listBuffer).'</ul>';
                $current['text_lines'][] = '';
            }
            $inList = false;
            $listBuffer = [];
        };

        foreach ($blocks as $block) {
            if ($block['type'] === 'empty') {
                continue;
            }

            if ($block['type'] === 'h1' && $h1Count >= 2) {
                $flushList();
                if ($current['html_parts'] !== []) {
                    $sections[] = $current;
                }
                $current = ['name' => $block['text'], 'html_parts' => [], 'text_lines' => []];

                continue;
            }

            if ($block['type'] === 'li') {
                $inList = true;
                $listBuffer[] = $block['html'];

                continue;
            }

            $flushList();

            if ($block['type'] === 'h1' && $h1Count === 1 && $current['html_parts'] === []) {
                $current['name'] = $block['text'];

                continue;
            }

            $current['html_parts'][] = $block['html'];
            $current['text_lines'][] = $block['text'];
        }

        $flushList();
        if ($current['html_parts'] !== [] || $sections === []) {
            $sections[] = $current;
        }

        return $sections;
    }
}
