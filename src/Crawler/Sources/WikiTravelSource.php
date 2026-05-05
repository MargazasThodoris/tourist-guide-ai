<?php

declare(strict_types=1);

namespace TouristAgent\Crawler\Sources;

use TouristAgent\Crawler\HttpClient;
use DOMDocument;
use DOMXPath;

/**
 * Fetches tourist guides from WikiTravel via HTML scraping.
 * Content is CC-BY-SA licensed.
 */
class WikiTravelSource implements SourceInterface
{
    private const BASE_URL = 'https://wikitravel.org/en/';

    private HttpClient $http;

    public function __construct(HttpClient $http)
    {
        $this->http = $http;
    }

    public function getName(): string
    {
        return 'wikitravel';
    }

    public function fetch(string $destination): array
    {
        $url  = self::BASE_URL . urlencode(str_replace(' ', '_', $destination));
        $html = $this->http->get($url);

        if (empty($html)) {
            return [];
        }

        $sections  = $this->parseSections($html, $destination);
        $documents = [];

        foreach ($sections as $section) {
            if (strlen($section['content']) < 100) {
                continue; // skip stub sections
            }

            $documents[] = [
                'title'    => $section['title'],
                'content'  => $section['content'],
                'category' => $this->guessCategory($section['heading']),
                'location' => $destination,
                'country'  => $this->guessCountry($destination, $html),
                'tags'     => [strtolower($destination), 'travel', 'wikitravel'],
                'source'   => 'wikitravel',
                'language' => 'en',
                'metadata' => [
                    'url'     => $url,
                    'section' => $section['heading'],
                ],
            ];
        }

        return $documents;
    }

    // ------------------------------------------------------------------

    /**
     * @return array<array{title: string, heading: string, content: string}>
     */
    private function parseSections(string $html, string $destination): array
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        // WikiTravel article body
        $bodyNodes = $xpath->query('//div[@id="mw-content-text"]');

        if ($bodyNodes === false || $bodyNodes->length === 0) {
            return [];
        }

        $body     = $bodyNodes->item(0);
        $sections = [];
        $current  = ['heading' => 'Overview', 'title' => "{$destination} – Overview", 'content' => ''];

        foreach ($body->childNodes as $node) {
            $tag = strtolower($node->nodeName ?? '');

            if (in_array($tag, ['h2', 'h3'], true)) {
                if (!empty(trim($current['content']))) {
                    $sections[] = $current;
                }
                $heading  = trim($node->textContent ?? '');
                $heading  = preg_replace('/\[edit\]/i', '', $heading);
                $current  = [
                    'heading' => trim($heading),
                    'title'   => "{$destination} – " . trim($heading),
                    'content' => '',
                ];
            } elseif (in_array($tag, ['p', 'ul', 'ol'], true)) {
                $text = $this->nodeToText($node);
                if (!empty($text)) {
                    $current['content'] .= $text . "\n";
                }
            }
        }

        // Flush last section
        if (!empty(trim($current['content']))) {
            $sections[] = $current;
        }

        return $sections;
    }

    private function nodeToText(\DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child->nodeName === 'li') {
                $text .= '• ' . trim($child->textContent) . "\n";
            } else {
                $text .= $child->textContent;
            }
        }

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private function guessCountry(string $destination, string $html): string
    {
        // Look for "Category:Articles" links which often include country names
        if (preg_match('/<title>([^<]+) - Wikitravel<\/title>/i', $html, $m)) {
            $title = $m[1];
            if (str_contains($title, ',')) {
                return trim(substr($title, strrpos($title, ',') + 1));
            }
        }
        return '';
    }

    private function guessCategory(string $heading): string
    {
        $h = strtolower($heading);

        if (str_contains($h, 'eat') || str_contains($h, 'drink')) return 'food_and_dining';
        if (str_contains($h, 'sleep'))                              return 'accommodation';
        if (str_contains($h, 'get in') || str_contains($h, 'get around')) return 'transport';
        if (str_contains($h, 'see') || str_contains($h, 'do'))     return 'attractions';
        if (str_contains($h, 'buy'))                                return 'shopping';

        return 'tourist_guide';
    }
}
