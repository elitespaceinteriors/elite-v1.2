<?php

namespace App\Services;

use App\Models\MarketingAttachment;
use App\Models\MarketingCampaign;
use App\Models\MarketingRecipient;
use DOMElement;
use DOMNode;
use Illuminate\Support\Collection;
use Masterminds\HTML5;

/** Merge tags, email HTML cleaning, and the final text for one recipient. */
final class MarketingMessage
{
    public const UNSUBSCRIBE_TAG = 'Unsubscribe link';
    private const TAG_PATTERN = '/\{\{([^{}]{1,300})\}\}/u';
    private const INLINE_IMAGE = '#^/m/([A-Za-z0-9]{40})/#';
    private const ALLOWED = [
        'p' => [], 'br' => [], 'div' => [], 'span' => [], 'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [], 'hr' => [], 'font' => ['color'], 'a' => ['href'], 'img' => ['src', 'alt', 'width', 'height'],
        'table' => ['width'], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];
    private const REMOVED_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'head', 'title', 'textarea', 'select', 'button', 'form'];

    /** @return list<string> Tag names as first written, without repeats in another letter case. */
    public static function tags(string ...$texts): array
    {
        $tags = [];
        foreach ($texts as $text) {
            preg_match_all(self::TAG_PATTERN, $text, $matches);
            foreach ($matches[1] as $match) {
                $tag = self::tagName($match);
                if ($tag !== '' && mb_strtolower($tag) !== mb_strtolower(self::UNSUBSCRIBE_TAG)) {
                    $tags[mb_strtolower($tag)] ??= $tag;
                }
            }
        }

        return array_values($tags);
    }

    /** @param list<string> $tags @param list<string> $columns @param array<string, string> $chosen @return array<string, string> */
    public static function map(array $tags, array $columns, array $chosen = []): array
    {
        $byName = [];
        foreach ($columns as $column) {
            $byName[mb_strtolower($column)] ??= $column;
        }
        $mapped = [];
        foreach ($tags as $tag) {
            $key = mb_strtolower($tag);
            $mapped[$key] = in_array($chosen[$key] ?? '', $columns, true) ? $chosen[$key] : ($byName[$key] ?? '');
        }

        return $mapped;
    }

    public static function text(MarketingCampaign $campaign, MarketingRecipient $recipient): string
    {
        return self::fill((string) $campaign->body, $campaign, $recipient, static fn (string $value): string => $value);
    }

    public static function subject(MarketingCampaign $campaign, MarketingRecipient $recipient): string
    {
        $subject = self::fill((string) $campaign->subject, $campaign, $recipient, static fn (string $value): string => $value);

        return mb_substr(trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $subject)), 0, 255);
    }

    public static function html(MarketingCampaign $campaign, MarketingRecipient $recipient): string
    {
        $link = e(self::unsubscribeUrl($recipient));
        $body = self::fill((string) $campaign->body, $campaign, $recipient, static fn (string $value): string => nl2br(e($value), false));

        return $body.'<hr><p><font color="#666666">You can stop these emails at any time: <a href="'.$link.'">unsubscribe</a>.</font></p>';
    }

    /**
     * Swaps addresses of uploaded images for inline attachment references.
     *
     * @param Collection<int, MarketingAttachment> $images
     * @return array{0: string, 1: array<string, MarketingAttachment>}
     */
    public static function withInlineImages(string $html, Collection $images): array
    {
        $used = [];
        $html = preg_replace_callback('#src="/m/([A-Za-z0-9]{40})/[^"]*"#', static function (array $match) use ($images, &$used): string {
            $image = $images->firstWhere('token', $match[1]);
            if (! $image) {
                return 'src=""';
            }
            $id = array_search($image, $used, true) ?: 'inline_img_'.(count($used) + 1);
            $used[$id] = $image;

            return 'src="cid:'.$id.'"';
        }, $html);

        return [(string) $html, $used];
    }

    /** Rebuilds the HTML from an allowlist. Uses the HTML parser that Dompdf already installs. */
    public static function clean(string $html): string
    {
        $parser = new HTML5(['disable_html_ns' => true]);
        $fragment = $parser->loadHTMLFragment($html);
        self::cleanChildren($fragment);

        return trim($parser->saveHTML($fragment));
    }

    public static function unsubscribeUrl(MarketingRecipient $recipient): string
    {
        return route('marketing.unsubscribe', $recipient->token);
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (! $node instanceof DOMElement || in_array(strtolower($node->nodeName), self::REMOVED_WITH_CONTENT, true)) {
                $parent->removeChild($node);

                continue;
            }
            self::cleanChildren($node);
            $allowed = self::ALLOWED[strtolower($node->nodeName)] ?? null;
            if ($allowed === null) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }
            foreach (iterator_to_array($node->attributes) as $attribute) {
                $name = strtolower($attribute->nodeName);
                if (! in_array($name, $allowed, true) || ! self::safeValue($name, trim($attribute->nodeValue ?? ''))) {
                    $node->removeAttributeNode($attribute);
                }
            }
        }
    }

    private static function safeValue(string $name, string $value): bool
    {
        return match ($name) {
            'href' => preg_match('#^(https?://|mailto:|tel:)#i', $value) === 1,
            'src' => preg_match('#^https://#i', $value) === 1 || preg_match(self::INLINE_IMAGE, $value) === 1,
            'color' => preg_match('/^#?[a-z0-9]{1,20}$/i', $value) === 1,
            'width', 'height', 'colspan', 'rowspan' => preg_match('/^\d{1,4}%?$/', $value) === 1,
            default => true,
        };
    }

    private static function fill(string $template, MarketingCampaign $campaign, MarketingRecipient $recipient, \Closure $escape): string
    {
        return (string) preg_replace_callback(self::TAG_PATTERN, static function (array $match) use ($campaign, $recipient, $escape): string {
            $key = mb_strtolower(self::tagName($match[1]));
            if ($key === mb_strtolower(self::UNSUBSCRIBE_TAG)) {
                return $escape(self::unsubscribeUrl($recipient));
            }

            return $escape((string) ($recipient->fields[$campaign->mappings[$key] ?? ''] ?? ''));
        }, $template);
    }

    /** Editors add entities, non-breaking spaces and formatting inside a tag, so those are ignored. */
    private static function tagName(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $value));
    }
}
