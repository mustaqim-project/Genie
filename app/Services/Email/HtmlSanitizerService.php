<?php

namespace App\Services\Email;

class HtmlSanitizerService
{
    private const BLOCKED_TAGS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'textarea', 'select', 'option',
        'link', 'meta', 'base', 'svg', 'math',
    ];

    public function sanitize(?string $html): string
    {
        $raw = (string) ($html ?? '');
        if (trim($raw) === '') {
            return '';
        }

        if (!class_exists(\DOMDocument::class)) {
            return nl2br(e(strip_tags($raw)));
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $raw . '</body></html>';
            $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);

            // Remove dangerous elements cleanly in reverse document order
            foreach (self::BLOCKED_TAGS as $tag) {
                $nodes = $dom->getElementsByTagName($tag);
                for ($i = $nodes->length - 1; $i >= 0; $i--) {
                    $node = $nodes->item($i);
                    $node?->parentNode?->removeChild($node);
                }
            }

            // Strip unsafe attributes across remaining elements
            $all = $dom->getElementsByTagName('*');
            for ($i = 0; $i < $all->length; $i++) {
                $el = $all->item($i);
                if (!$el || !$el->hasAttributes()) {
                    continue;
                }
                $toRemove = [];
                foreach ($el->attributes as $attr) {
                    $name = strtolower($attr->nodeName);
                    $val = trim($attr->nodeValue);

                    if (str_starts_with($name, 'on')) {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }

                    if (in_array($name, ['href', 'src', 'action', 'formaction', 'xlink:href'], true)) {
                        $normalized = preg_replace('/[\x00-\x20\s]+/', '', strtolower($val)) ?? '';
                        if (
                            str_starts_with($normalized, 'javascript:') ||
                            str_starts_with($normalized, 'vbscript:') ||
                            str_starts_with($normalized, 'data:text/html')
                        ) {
                            $toRemove[] = $attr->nodeName;
                            continue;
                        }
                    }

                    if ($name === 'style') {
                        $lowerStyle = strtolower($val);
                        if (str_contains($lowerStyle, 'expression(') || str_contains($lowerStyle, 'javascript:') || str_contains($lowerStyle, 'vbscript:')) {
                            $toRemove[] = $attr->nodeName;
                        }
                    }
                }
                foreach ($toRemove as $attrName) {
                    $el->removeAttribute($attrName);
                }

                if (strtolower($el->nodeName) === 'a' && $el->hasAttribute('href')) {
                    $el->setAttribute('target', '_blank');
                    $el->setAttribute('rel', 'noopener noreferrer');
                }
            }

            $body = $dom->getElementsByTagName('body')->item(0);
            if (!$body) {
                return e(strip_tags($raw));
            }

            $out = '';
            foreach ($body->childNodes as $child) {
                $out .= $dom->saveHTML($child);
            }

            return $out;
        } catch (\Throwable) {
            return nl2br(e(strip_tags($raw)));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    public function toPlainText(?string $html): string
    {
        $raw = (string) ($html ?? '');
        if (trim($raw) === '') {
            return '';
        }
        $withBreaks = preg_replace('/<\s*(br|\/p|\/div|\/li|\/tr|\/h[1-6])\b[^>]*>/i', "\n", $raw) ?? $raw;
        $stripped = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $stripped)) ?? $stripped;

        return trim($collapsed);
    }
}
