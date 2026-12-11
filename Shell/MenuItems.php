<?php

namespace Kanboard\Plugin\Harbor\Shell;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Reads the <li> items plugins render into core's menu hooks.
 *
 * A plain navigation link becomes a structured item the shell can place and sort.
 * Anything else (a form, a toggle carrying a token, an item scripts look up) is kept
 * as markup for the menu it was written for.
 */
final class MenuItems
{
    /**
     * @return list<array{label:string, url:string, icon:?string, iconHtml:?string, html:string, link:bool, active:bool, class:string, title:string, heading:string, children:list<array{label:string, url:string}>}>
     */
    public static function parse(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="utf-8"?><ul id="harbor-menu-items">' . $html . '</ul>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $list = $loaded ? $document->getElementById('harbor-menu-items') : null;
        if ($list === null) {
            return [];
        }

        $items = [];
        foreach ($list->childNodes as $node) {
            if ($node instanceof DOMElement && strtolower($node->tagName) === 'li') {
                $items[] = self::item($document, $node);
            }
        }

        return $items;
    }

    /**
     * Every navigation link in a menu, nested lists included, as a flat list.
     * A link inside a nested list takes its parent row's text as a prefix.
     *
     * @return list<array{label:string, url:string}>
     */
    public static function links(string $html): array
    {
        $links = [];
        foreach (self::parse($html) as $item) {
            if ($item['link']) {
                $links[] = ['label' => $item['label'], 'url' => $item['url']];
                continue;
            }
            foreach ($item['children'] as $child) {
                $links[] = ['label' => trim($item['heading'] . ' · ' . $child['label'], ' ·'), 'url' => $child['url']];
            }
        }

        return $links;
    }

    private static function item(DOMDocument $document, DOMElement $li): array
    {
        $anchors = $li->getElementsByTagName('a');
        $anchor = $anchors->length === 1 ? $anchors->item(0) : null;
        $url = $anchor instanceof DOMElement ? trim($anchor->getAttribute('href')) : '';
        $label = trim(preg_replace('/\s+/u', ' ', self::text($li)) ?? '');
        $class = $anchor instanceof DOMElement ? trim($anchor->getAttribute('class')) : '';
        [$icon, $iconHtml] = self::icon($document, $li);

        return [
            'label' => $label,
            'url' => $url,
            'icon' => $icon,
            'iconHtml' => $iconHtml,
            'html' => $document->saveHTML($li) ?: '',
            'link' => $anchor instanceof DOMElement && $label !== '' && self::isNavigation($li, $anchor, $url),
            'active' => in_array('active', preg_split('/\s+/', $li->getAttribute('class')) ?: [], true),
            'class' => $class,
            'title' => $anchor instanceof DOMElement ? $anchor->getAttribute('title') : '',
            'heading' => self::heading($li),
            'children' => $anchors->length > 1 ? self::children($li) : [],
        ];
    }

    /** The row's own text, without the text of a list nested inside it. */
    private static function heading(DOMElement $li): string
    {
        $text = '';
        foreach ($li->childNodes as $child) {
            if (!($child instanceof DOMElement && in_array(strtolower($child->tagName), ['ul', 'ol'], true))) {
                $text .= self::text($child);
            }
        }

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /** @return list<array{label:string, url:string}> */
    private static function children(DOMElement $li): array
    {
        $children = [];
        foreach ($li->getElementsByTagName('li') as $nested) {
            $anchors = $nested->getElementsByTagName('a');
            $anchor = $anchors->length === 1 ? $anchors->item(0) : null;
            $url = $anchor instanceof DOMElement ? trim($anchor->getAttribute('href')) : '';
            $label = trim(preg_replace('/\s+/u', ' ', self::text($nested)) ?? '');
            if ($anchor instanceof DOMElement && $label !== '' && self::isNavigation($nested, $anchor, $url)) {
                $children[] = ['label' => $label, 'url' => $url];
            }
        }

        return $children;
    }

    /** Visible text only: an icon's markup never becomes part of the label. */
    private static function text(DOMNode $node): string
    {
        if ($node instanceof DOMElement && in_array(strtolower($node->tagName), ['svg', 'script', 'style', 'template'], true)) {
            return '';
        }
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            return (string) $node->nodeValue;
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::text($child);
        }

        return $text;
    }

    private static function isNavigation(DOMElement $li, DOMElement $anchor, string $url): bool
    {
        if ($url === '' || $url[0] === '#' || stripos($url, 'javascript:') === 0 || str_contains($url, 'csrf_token=')) {
            return false;
        }
        foreach (['form', 'button', 'input', 'select'] as $tag) {
            if ($li->getElementsByTagName($tag)->length > 0) {
                return false;
            }
        }
        // Scripts find these items by attribute, and modal links need core's menu wiring.
        foreach ($li->attributes as $attribute) {
            if ($attribute->name !== 'class') {
                return false;
            }
        }
        foreach ($anchor->attributes as $attribute) {
            if (str_starts_with($attribute->name, 'data-') || str_starts_with($attribute->name, 'aria-has')) {
                return false;
            }
        }

        return !preg_match('/(?:^|\s)js-modal-/', $anchor->getAttribute('class'));
    }

    /**
     * @return array{0:?string, 1:?string} Font Awesome name, or sanitized inline SVG
     */
    private static function icon(DOMDocument $document, DOMElement $li): array
    {
        foreach ($li->getElementsByTagName('i') as $element) {
            foreach (preg_split('/\s+/', $element->getAttribute('class')) ?: [] as $class) {
                if (preg_match('/\Afa-([a-z0-9-]+)\z/', $class, $match) && !in_array($match[1], ['fw', 'lg', '2x'], true)) {
                    return [$match[1], null];
                }
            }
        }

        $svg = $li->getElementsByTagName('svg')->item(0);
        if ($svg instanceof DOMElement) {
            self::scrub($svg);
            foreach (['style', 'class', 'width', 'height'] as $attribute) {
                $svg->removeAttribute($attribute);
            }
            $svg->setAttribute('aria-hidden', 'true');
            $svg->setAttribute('focusable', 'false');

            return [null, $document->saveHTML($svg) ?: null];
        }

        return [null, null];
    }

    private static function scrub(DOMNode $node): void
    {
        for ($index = $node->childNodes->length - 1; $index >= 0; $index--) {
            $child = $node->childNodes->item($index);
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['script', 'foreignobject', 'a', 'use', 'image'], true)) {
                $node->removeChild($child);
                continue;
            }
            if ($child !== null) {
                self::scrub($child);
            }
        }
        if ($node instanceof DOMElement) {
            foreach (iterator_to_array($node->attributes) as $attribute) {
                if (str_starts_with(strtolower($attribute->name), 'on') || stripos($attribute->value, 'javascript:') !== false) {
                    $node->removeAttribute($attribute->name);
                }
            }
        }
    }
}
