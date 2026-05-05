<?php

declare(strict_types=1);

namespace TouristAgent\Crawler\Sources;

use TouristAgent\Crawler\HttpClient;
use RuntimeException;

/**
 * Fetches tourist guides from WikiVoyage via its MediaWiki API.
 * Returns clean plain-text content — no HTML scraping needed.
 * Content is CC-BY-SA licensed.
 */
class WikiVoyageSource implements SourceInterface
{
    private const API_URL = 'https://en.wikivoyage.org/w/api.php';

    private HttpClient $http;

    public function __construct(HttpClient $http)
    {
        $this->http = $http;
    }

    public function getName(): string
    {
        return 'wikivoyage';
    }

    public function fetch(string $destination): array
    {
        $page = $this->fetchPage($destination);

        if ($page === null) {
            return [];
        }

        $sections = $this->splitSections($page['extract'], $destination);
        $documents = [];

        foreach ($sections as $section) {
            if (empty(trim($section['content']))) {
                continue;
            }

            $documents[] = [
                'title'    => $section['title'],
                'content'  => $this->cleanText($section['content']),
                'category' => $this->guessCategory($section['title']),
                'location' => $destination,
                'country'  => $page['country'],
                'tags'     => $this->buildTags($destination, $section['title']),
                'source'   => 'wikivoyage',
                'language' => 'en',
                'metadata' => [
                    'wikivoyage_page' => $page['title'],
                    'section'         => $section['title'],
                    'url'             => "https://en.wikivoyage.org/wiki/" . urlencode(str_replace(' ', '_', $destination)),
                ],
            ];
        }

        return $documents;
    }

    // ------------------------------------------------------------------

    private function fetchPage(string $destination): ?array
    {
        $url = self::API_URL . '?' . http_build_query([
            'action'          => 'query',
            'titles'          => $destination,
            'prop'            => 'extracts|categories',
            'explaintext'     => 1,
            'exsectionformat' => 'plain',
            'format'          => 'json',
            'redirects'       => 1,
        ]);

        $body = $this->http->get($url, ['Accept' => 'application/json']);
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException("WikiVoyage returned invalid JSON for '{$destination}'");
        }

        $pages = $data['query']['pages'] ?? [];
        $page  = reset($pages);

        if (!$page || isset($page['missing'])) {
            return null;
        }

        return [
            'title'   => $page['title'],
            'extract' => $page['extract'] ?? '',
            'country' => $this->guessCountry($page['title'], $page['categories'] ?? []),
        ];
    }

    /**
     * Split MediaWiki plain-text extract into sections.
     * Section headers appear as lines surrounded by == markers in wikitext,
     * but in plain-text extracts they are just capitalised lines followed by content.
     *
     * @return array<array{title: string, content: string}>
     */
    private function splitSections(string $text, string $destination): array
    {
        if (empty($text)) {
            return [];
        }

        // MediaWiki plain-text extract separates sections with "\n\n== Heading ==\n"
        $parts    = preg_split('/\n==+\s*(.+?)\s*==+\n/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $sections = [];

        if (empty($parts)) {
            return [['title' => $destination, 'content' => $text]];
        }

        // First element is the intro paragraph (before any section heading)
        $intro = trim($parts[0]);
        if (!empty($intro)) {
            $sections[] = ['title' => $destination . ' – Overview', 'content' => $intro];
        }

        // Subsequent elements alternate: heading, content, heading, content, …
        for ($i = 1; $i < count($parts); $i += 2) {
            $heading = trim($parts[$i]);
            $content = trim($parts[$i + 1] ?? '');

            $sections[] = [
                'title'   => "{$destination} – {$heading}",
                'content' => $content,
            ];
        }

        return $sections;
    }

    private function guessCategory(string $sectionTitle): string
    {
        $title = strtolower($sectionTitle);

        if (str_contains($title, 'eat') || str_contains($title, 'drink') || str_contains($title, 'food')) {
            return 'food_and_dining';
        }
        if (str_contains($title, 'sleep') || str_contains($title, 'hotel') || str_contains($title, 'stay')) {
            return 'accommodation';
        }
        if (str_contains($title, 'get in') || str_contains($title, 'get around') || str_contains($title, 'transport')) {
            return 'transport';
        }
        if (str_contains($title, 'see') || str_contains($title, 'do') || str_contains($title, 'attraction')) {
            return 'attractions';
        }
        if (str_contains($title, 'buy') || str_contains($title, 'shop')) {
            return 'shopping';
        }
        if (str_contains($title, 'safe') || str_contains($title, 'cope') || str_contains($title, 'tip')) {
            return 'practical_info';
        }

        return 'tourist_guide';
    }

    private function guessCountry(string $pageTitle, array $categories): string
    {
        foreach ($categories as $cat) {
            $title = $cat['title'] ?? '';
            if (preg_match('/Category:(.+?) articles/', $title, $m)) {
                return $m[1];
            }
        }

        // Fallback — often the page title contains "City, Country"
        if (str_contains($pageTitle, ',')) {
            return trim(substr($pageTitle, strrpos($pageTitle, ',') + 1));
        }

        return '';
    }

    private function buildTags(string $destination, string $sectionTitle): array
    {
        $tags = [strtolower($destination), 'travel', 'tourist guide'];

        $lower = strtolower($sectionTitle);
        foreach (['food', 'hotel', 'transport', 'museum', 'shopping', 'nightlife', 'beach', 'nature'] as $tag) {
            if (str_contains($lower, $tag)) {
                $tags[] = $tag;
            }
        }

        return array_unique($tags);
    }

    private function cleanText(string $text): string
    {
        // Remove excessive blank lines
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }
}
