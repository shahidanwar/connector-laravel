<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Support;

/**
 * Helpers for building the `sections` array of a document from common
 * content shapes. Section ids must be stable across edits so anchors keep
 * working; these helpers derive them from headings, falling back to position.
 */
final class Sections
{
    /**
     * Split HTML at its h1-h6 headings. Each heading starts a section whose
     * id is the heading's own id attribute when present, else a slug of its
     * text. Text before the first heading becomes an "intro" section.
     *
     * @return array<int, array{id: string, heading: ?string, level: ?int, anchor: ?string, text: string}>
     */
    public static function fromHtml(string $html): array
    {
        $parts = preg_split('/(<h([1-6])\b[^>]*>.*?<\/h\2>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        if ($parts === false) {
            return self::single($html);
        }

        $sections = [];
        $pending = null;
        $seen = [];

        $flush = function (?array $heading, string $body) use (&$sections, &$seen): void {
            $text = self::text($body);
            if ($text === '' && $heading === null) {
                return;
            }
            $base = $heading['id'] ?? ($heading ? self::slug($heading['text']) : 'intro');
            $id = $base === '' ? 'section' : $base;
            $n = ($seen[$id] ?? 0) + 1;
            $seen[$id] = $n;
            $id = $n > 1 ? "{$id}-{$n}" : $id;

            $sections[] = [
                'id' => $id,
                'heading' => $heading['text'] ?? null,
                'level' => $heading['level'] ?? null,
                'anchor' => isset($heading['id']) ? '#'.$heading['id'] : null,
                'text' => $text === '' ? ($heading['text'] ?? '') : $text,
            ];
        };

        $body = '';
        for ($i = 0; $i < count($parts); $i++) {
            $chunk = $parts[$i];
            if (preg_match('/^<h([1-6])\b([^>]*)>(.*?)<\/h\1>$/is', $chunk, $m) === 1) {
                $flush($pending, $body);
                $body = '';
                $attrs = $m[2];
                $id = preg_match('/\bid=["\']([^"\']+)["\']/i', $attrs, $idm) === 1 ? $idm[1] : null;
                $pending = ['text' => self::text($m[3]), 'level' => (int) $m[1], 'id' => $id];
                $i++; // skip the captured level group
            } else {
                $body .= $chunk;
            }
        }
        $flush($pending, $body);

        return $sections === [] ? self::single($html) : $sections;
    }

    /** @return array<int, array{id: string, heading: ?string, level: ?int, anchor: ?string, text: string}> */
    public static function single(string $html, string $id = 'body'): array
    {
        $text = self::text($html);

        return [['id' => $id, 'heading' => null, 'level' => null, 'anchor' => null, 'text' => $text === '' ? ' ' : $text]];
    }

    public static function text(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function slug(string $text): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));

        return substr($slug, 0, 100);
    }
}
