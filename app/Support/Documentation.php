<?php

namespace App\Support;

use App\Models\User;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * The Markdown documentation in docs/, shown as pages under /help.
 *
 * Paths are relative to docs/ ("en/agent/03-ticket-list.md"). Links between
 * the files are rewritten to help pages, images to the asset route; links
 * that leave docs/ or point to pages the reader may not open become text.
 * Staff read the agent guide; the administrator guide and the technical
 * references are for people with access to the administration.
 */
class Documentation
{
    /** Files served as assets: extension => content type. */
    public const ASSETS = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'yaml' => 'text/plain; charset=UTF-8', 'yml' => 'text/plain; charset=UTF-8'];

    public function root(): string
    {
        return rtrim((string) config('ticket.docs_path', base_path('docs')), '\\/');
    }

    /** The language folder: the staff language when the docs exist in it, else English. */
    public function locale(): string
    {
        $locale = (string) config('ticket.staff_locale', 'en');

        return preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', $locale) && is_file($this->root()."/{$locale}/README.md") ? $locale : 'en';
    }

    public function home(): string
    {
        return $this->locale().'/README.md';
    }

    /**
     * The absolute file of a docs path, or null when it is not a file inside docs/.
     */
    public function file(string $path): ?string
    {
        if (! preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-./]*$#', $path) || preg_match('#(^|/)\.\.?(/|$)#', $path)) {
            return null;
        }

        $root = realpath($this->root());
        $file = realpath($this->root().'/'.$path);

        return $root && $file && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR) ? $file : null;
    }

    /** Agent guide (and the language's start page) for all staff; everything else for people who may open the administration. */
    public function allowed(string $path, User $user): bool
    {
        if ($user->can('admin')) {
            return true;
        }

        return $user->isStaff() && preg_match('#^[a-z]{2}(-[A-Za-z]{2,4})?/(README\.md|agent/[^/]+\.md|images/[^/]+)$#', $path) === 1;
    }

    /**
     * Renders a page.
     *
     * @return array{title: string, html: string, toc: list<array{id: string, text: string}>}
     */
    public function render(string $path, User $user): array
    {
        $markdown = (string) file_get_contents((string) $this->file($path));

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'fragment_prefix' => '',
                'insert' => 'after',
                'symbol' => '#',
                'html_class' => 'doc-anchor',
                'title' => __('help.anchor'),
                'aria_hidden' => true,
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);

        $document = (new MarkdownParser($environment))->parse($markdown);

        $title = null;
        $toc = [];
        $links = [];
        foreach ($document->iterator() as $node) {
            if ($node instanceof Heading) {
                $text = trim(StringContainerHelper::getChildText($node, [HeadingPermalink::class]));
                if ($node->getLevel() === 1) {
                    $title ??= $text;
                } elseif ($node->getLevel() === 2) {
                    $id = null;
                    foreach ($node->children() as $child) {
                        if ($child instanceof HeadingPermalink) {
                            $id = $child->getSlug();
                        }
                    }
                    if ($id) {
                        $toc[] = ['id' => $id, 'text' => $text];
                    }
                }
            } elseif ($node instanceof Link || $node instanceof Image) {
                $links[] = $node;
            }
        }

        foreach ($links as $node) {
            $url = $this->url($node->getUrl(), $path, $user, $node instanceof Image);
            if ($url !== null) {
                $node->setUrl($url);
            } elseif ($node instanceof Link) {
                // Not readable here: keep the words, drop the link.
                foreach ($node->children() as $child) {
                    $node->insertBefore($child);
                }
                $node->detach();
            }
        }

        return [
            'title' => $title ?? basename($path, '.md'),
            'html' => (string) (new HtmlRenderer($environment))->renderDocument($document),
            'toc' => $toc,
        ];
    }

    /**
     * Where a link of the page at $from goes: a help page, an asset, or (outside links) unchanged.
     */
    public function url(string $url, string $from, User $user, bool $image = false): ?string
    {
        if ($url === '' || str_starts_with($url, '#') || preg_match('#^(https?:|mailto:)#i', $url)) {
            return $url;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || str_starts_with($url, '/')) {
            return null;
        }

        [$target, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $path = $this->normalize(dirname($from).'/'.rawurldecode($target));

        if ($path === null || $this->file($path) === null || ! $this->allowed($path, $user)) {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'md' && ! $image) {
            return route('help.show', ['path' => $path]).($fragment !== null ? '#'.$fragment : '');
        }

        return isset(self::ASSETS[$extension]) ? route('help.asset', ['path' => $path]) : null;
    }

    /**
     * The pages of the sidebar, grouped, with their titles.
     *
     * @return array<string, list<array{path: string, title: string}>>
     */
    public function navigation(User $user): array
    {
        $locale = $this->locale();
        $groups = [
            'start' => [$this->home()],
            'agent' => $this->listMarkdown("{$locale}/agent"),
            'admin' => $this->listMarkdown("{$locale}/admin"),
            'technical' => array_values(array_filter(['mail.md', 'security.md', 'shared-hosting.md'], fn ($p) => $this->file($p) !== null)),
        ];

        $navigation = [];
        foreach ($groups as $group => $paths) {
            foreach ($paths as $path) {
                if ($this->allowed($path, $user)) {
                    $navigation[$group][] = ['path' => $path, 'title' => $this->title($path)];
                }
            }
        }

        return $navigation;
    }

    /**
     * Pages containing all words of $query, with the heading above the first match and a snippet.
     *
     * @return list<array{path: string, title: string, section: ?string, anchor: ?string, snippet: string}>
     */
    public function search(string $query, User $user): array
    {
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($query))) ?: [], fn ($w) => mb_strlen($w) >= 2));
        if (! $words) {
            return [];
        }

        $results = [];
        foreach ($this->navigation($user) as $pages) {
            foreach ($pages as $page) {
                $text = (string) file_get_contents((string) $this->file($page['path']));
                if (array_filter($words, fn ($w) => ! str_contains(mb_strtolower($text), $w))) {
                    continue;
                }

                // The section with the most of the words (the first one on a tie) is where the link goes.
                $best = null;
                foreach ($this->sections($text) as $section) {
                    $lower = mb_strtolower($section['heading'].' '.$section['body']);
                    $found = count(array_filter($words, fn ($w) => str_contains($lower, $w)));
                    if ($best === null || $found > $best['found']) {
                        $best = $section + ['found' => $found];
                    }
                }

                $results[] = [
                    'path' => $page['path'],
                    'title' => $page['title'],
                    'section' => $best['level'] > 1 ? $best['heading'] : null,
                    'anchor' => $best['level'] > 1 ? $this->slug($best['heading']) : null,
                    'snippet' => $this->snippet($this->plain($best['body']), $words),
                    'score' => $best['found'],
                ];
            }
        }

        usort($results, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_map(fn ($r) => array_diff_key($r, ['score' => 0]), $results);
    }

    /** Search words in a snippet marked with <mark>, everything else escaped. */
    public static function highlight(string $snippet, string $query): \Illuminate\Support\HtmlString
    {
        $words = array_filter(preg_split('/\s+/u', trim($query)) ?: [], fn ($w) => mb_strlen($w) >= 2);
        $html = e($snippet);
        if ($words) {
            $pattern = '/('.implode('|', array_map(fn ($w) => preg_quote(e($w), '/'), $words)).')/iu';
            $html = preg_replace($pattern, '<mark>$1</mark>', $html);
        }

        return new \Illuminate\Support\HtmlString($html);
    }

    /**
     * A page split at its headings (outside code blocks).
     *
     * @return list<array{heading: string, level: int, body: string}>
     */
    private function sections(string $markdown): array
    {
        $sections = [['heading' => '', 'level' => 1, 'body' => '']];
        $fence = false;

        foreach (preg_split('/\R/', $markdown) as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line)) {
                $fence = ! $fence;
            }
            if (! $fence && preg_match('/^(#{1,4})\s+(.+?)\s*#*$/', $line, $m)) {
                $sections[] = ['heading' => trim($m[2]), 'level' => strlen($m[1]), 'body' => ''];

                continue;
            }
            $sections[array_key_last($sections)]['body'] .= $line."\n";
        }

        return $sections;
    }

    /** About 200 characters around the first search word, cut at word boundaries. */
    private function snippet(string $text, array $words): string
    {
        $lower = mb_strtolower($text);
        $positions = array_filter(array_map(fn ($w) => mb_strpos($lower, $w), $words), fn ($p) => $p !== false);
        $at = $positions ? min($positions) : 0;
        $start = max(0, $at - 70);
        $snippet = mb_substr($text, $start, 220);

        if ($start > 0) {
            $snippet = '… '.ltrim(preg_replace('/^\S*\s/u', '', $snippet, 1));
        }
        if ($start + 220 < mb_strlen($text)) {
            $snippet = preg_replace('/\s\S*$/u', '', $snippet).' …';
        }

        return $snippet;
    }

    public function title(string $path): string
    {
        $file = $this->file($path);
        $handle = $file ? fopen($file, 'rb') : false;
        $first = $handle ? (string) fgets($handle) : '';
        if ($handle) {
            fclose($handle);
        }

        return preg_match('/^#\s+(.+)$/', trim($first), $m) ? trim($m[1]) : basename($path, '.md');
    }

    /** @return list<string> */
    private function listMarkdown(string $dir): array
    {
        $files = glob($this->root()."/{$dir}/*.md") ?: [];
        sort($files, SORT_STRING);
        $paths = array_map(fn ($f) => $dir.'/'.basename($f), $files);

        // The guide's own contents page first.
        usort($paths, fn ($a, $b) => (basename($b) === 'README.md') <=> (basename($a) === 'README.md') ?: strcmp($a, $b));

        return $paths;
    }

    private function normalize(string $path): ?string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (! $parts) {
                    return null;
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return $parts ? implode('/', $parts) : null;
    }

    /** Heading anchors as HeadingPermalink makes them (GitHub style). */
    private function slug(string $heading): string
    {
        $heading = preg_replace('/[*_`]|\[([^\]]*)\]\([^)]*\)/', '$1', $heading);

        return preg_replace('/[^\p{L}\p{Nd}\p{Nl}\p{M}-]+/u', '', preg_replace('/\s+/u', '-', mb_strtolower(trim($heading))));
    }

    /** Markdown reduced to readable text for a search snippet. */
    private function plain(string $text): string
    {
        $text = preg_replace([
            '/!\[[^\]]*\]\([^)]*\)/',           // images
            '/\[([^\]]*)\]\([^)]*\)/',          // links: keep the words
            '/^\s*(```|~~~).*$/m',              // code fences
            '/^\s*\|?[\s:|-]+\|[\s:|-]*$/m',    // table separator rows
            '/(\*\*|__|`|^\s*>\s?|^\s*[-*]\s+|^\s*\d+\.\s+)/m',
            '/\s*\|\s*/',
            '/\s+/',
        ], ['', '$1', '', '', '', ' · ', ' '], $text);

        return trim($text, " ·\n");
    }
}
