<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/** Pembersih HTML editor jawaban: hanya tag format dasar, semua atribut dibuang. */
class RichText
{
    private const TAGS = ['p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 'h2', 'h3', 'ul', 'ol', 'li'];

    private const DROPPED = ['script', 'style', 'iframe', 'object', 'template', 'noscript'];

    public static function clean(string $html): string
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $doc->getElementsByTagName('body')->item(0);
        $out = $body ? self::children($body) : '';

        return self::toText($out) === '' ? '' : trim($out);
    }

    /** Teks polos untuk log dan pengecekan isi kosong. */
    public static function toText(string $html): string
    {
        $text = preg_replace(['/<li>/', '/<br>|<\/(p|div|h2|h3|li|ul|ol)>/', '/<(p|div|h2|h3|ul|ol)>/'], ['- ', "\n", "\n"], $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{A0}", ' ', $text);

        return trim((string) preg_replace("/\n\s*\n+/", "\n", $text));
    }

    private static function children(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $out .= htmlspecialchars($child->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($child instanceof DOMElement) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, self::DROPPED, true)) {
                    continue;
                }
                $inner = self::children($child);
                if ($tag === 'br') {
                    $out .= '<br>';
                } else {
                    $out .= in_array($tag, self::TAGS, true) ? "<{$tag}>{$inner}</{$tag}>" : $inner;
                }
            }
        }

        return $out;
    }
}
