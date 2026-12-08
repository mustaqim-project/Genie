<?php

namespace App\Services\Email;

class HtmlSanitizerService
{
    private const BLOCKED_WITH_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'textarea', 'select', 'option',
        'link', 'meta', 'base', 'svg', 'math', 'template', 'dialog', 'video',
        'audio', 'source', 'track', 'marquee', 'noscript',
    ];

    private const ALLOWED_TAGS = [
        'p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
        'sub', 'sup', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
        'blockquote', 'pre', 'code', 'hr', 'table', 'thead', 'tbody', 'tfoot',
        'tr', 'th', 'td', 'caption', 'colgroup', 'col', 'a', 'img',
    ];

    private const ALLOWED_GLOBAL_ATTRS = ['title', 'dir', 'lang', 'style'];

    private const ALLOWED_TAG_ATTRS = [
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height'],
        'td' => ['colspan', 'rowspan', 'align', 'valign', 'width'],
        'th' => ['colspan', 'rowspan', 'align', 'valign', 'width'],
        'table' => ['border', 'cellpadding', 'cellspacing', 'width', 'align'],
    ];

    private const ALLOWED_CSS_PROPERTIES = [
        'color', 'background-color', 'font-weight', 'font-style', 'font-size',
        'font-family', 'line-height', 'text-decoration', 'text-align',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'border-collapse', 'border-radius', 'width', 'max-width', 'vertical-align',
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

            // 1. Remove high-risk elements and their entire subtrees
            foreach (self::BLOCKED_WITH_CONTENT_TAGS as $tag) {
                $nodes = $dom->getElementsByTagName($tag);
                for ($i = $nodes->length - 1; $i >= 0; $i--) {
                    $node = $nodes->item($i);
                    $node?->parentNode?->removeChild($node);
                }
            }

            // 2. Unwrap any non-allowlisted tags (preserve plain inner content)
            $allTags = $dom->getElementsByTagName('*');
            for ($i = $allTags->length - 1; $i >= 0; $i--) {
                $el = $allTags->item($i);
                if (!$el) {
                    continue;
                }
                $tagName = strtolower($el->nodeName);
                if (in_array($tagName, ['html', 'head', 'body'], true)) {
                    continue;
                }
                if (!in_array($tagName, self::ALLOWED_TAGS, true)) {
                    $parent = $el->parentNode;
                    if ($parent) {
                        while ($el->firstChild) {
                            $parent->insertBefore($el->firstChild, $el);
                        }
                        $parent->removeChild($el);
                    }
                }
            }

            // 3. Strictly filter attributes & URI/CSS allowlists on remaining nodes
            $remaining = $dom->getElementsByTagName('*');
            for ($i = 0; $i < $remaining->length; $i++) {
                $el = $remaining->item($i);
                if (!$el || !$el->hasAttributes()) {
                    continue;
                }
                $tagName = strtolower($el->nodeName);
                $allowedForTag = array_merge(
                    self::ALLOWED_GLOBAL_ATTRS,
                    self::ALLOWED_TAG_ATTRS[$tagName] ?? []
                );
                $toRemove = [];
                foreach ($el->attributes as $attr) {
                    $name = strtolower($attr->nodeName);
                    $val = trim($attr->nodeValue);

                    if (str_starts_with($name, 'on') || !in_array($name, $allowedForTag, true)) {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }

                    if ($name === 'href') {
                        if (!$this->isSafeHref($val)) {
                            $toRemove[] = $attr->nodeName;
                        }
                        continue;
                    }

                    if ($name === 'src') {
                        if (!$this->isSafeImageSrc($val)) {
                            $toRemove[] = $attr->nodeName;
                        }
                        continue;
                    }

                    if ($name === 'style') {
                        $cleanStyle = $this->sanitizeInlineStyle($val);
                        if ($cleanStyle === '') {
                            $toRemove[] = $attr->nodeName;
                        } else {
                            $el->setAttribute('style', $cleanStyle);
                        }
                    }
                }
                foreach ($toRemove as $attrName) {
                    $el->removeAttribute($attrName);
                }

                if ($tagName === 'a' && $el->hasAttribute('href')) {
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

    private function isSafeHref(string $val): bool
    {
        $normalized = preg_replace('/[\x00-\x20\s]+/', '', strtolower($val)) ?? '';
        if ($normalized === '') {
            return false;
        }
        if (str_starts_with($normalized, '#')) {
            return true;
        }
        return str_starts_with($normalized, 'https://')
            || str_starts_with($normalized, 'http://')
            || str_starts_with($normalized, 'mailto:')
            || str_starts_with($normalized, 'tel:');
    }

    private function isSafeImageSrc(string $val): bool
    {
        $normalized = preg_replace('/[\x00-\x20\s]+/', '', strtolower($val)) ?? '';
        if ($normalized === '') {
            return false;
        }
        if (str_starts_with($normalized, 'https://') || str_starts_with($normalized, 'http://')) {
            return true;
        }
        return (bool) preg_match('/^data:image\/(png|jpeg|jpg|gif|webp);base64,/i', $normalized);
    }

    private function sanitizeInlineStyle(string $style): string
    {
        $lower = strtolower($style);
        if (
            str_contains($lower, 'expression(')
            || str_contains($lower, 'javascript:')
            || str_contains($lower, 'vbscript:')
            || str_contains($lower, '@import')
            || str_contains($lower, 'url(')
        ) {
            return '';
        }

        $safeRules = [];
        foreach (explode(';', $style) as $decl) {
            if (!str_contains($decl, ':')) {
                continue;
            }
            [$prop, $val] = explode(':', $decl, 2);
            $propClean = strtolower(trim($prop));
            $valClean = trim($val);
            if ($valClean === '' || !in_array($propClean, self::ALLOWED_CSS_PROPERTIES, true)) {
                continue;
            }
            if (preg_match('/(fixed|absolute|sticky)/i', $valClean)) {
                continue;
            }
            $safeRules[] = $propClean . ': ' . $valClean;
        }

        return implode('; ', $safeRules);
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
