<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Documentation;
use Illuminate\Support\Facades\File;
use Tests\Feature\Tickets\TicketTestCase;

class HelpTest extends TicketTestCase
{
    private string $dir;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->dir = storage_path('framework/testing/docs');
        File::deleteDirectory($this->dir);
        foreach ([
            'en/README.md' => "# Documentation\n\n[Agent guide](agent/README.md), [Admin guide](admin/README.md), [Security](../security.md#a01), [Project](../../README.md), [Web](https://example.com).\n\n<script>alert(1)</script>\n",
            'en/agent/README.md' => "# Agent guide\n\n1. [Getting started](01-start.md)\n",
            'en/agent/01-start.md' => "# Getting started\n\n## Signing in\n\nUse the **password** reset when you forgot it.\n\n## The dashboard\n\n![The dashboard](../images/dash.png)\n\n## Admins & operators\n\nRoles are explained in [People](../admin/01-people.md#roles).\n\n| A | B |\n|---|---|\n| 1 | 2 |\n",
            'en/admin/README.md' => "# Administrator guide\n",
            'en/admin/01-people.md' => "# People\n\n## Roles\n\nRoles define the permissions.\n",
            'en/images/dash.png' => "\x89PNG\r\n\x1a\n",
            'security.md' => "# Security\n\n## A01\n\nInternals.\n",
            'api.yaml' => "openapi: 3.0.0\n",
        ] as $path => $content) {
            File::ensureDirectoryExists(dirname("{$this->dir}/{$path}"));
            file_put_contents("{$this->dir}/{$path}", $content);
        }
        config(['ticket.docs_path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_staff_read_the_agent_guide_as_html(): void
    {
        $this->actingAs($this->operator)->get(route('home'))->assertSee(route('help.index'), false);

        $page = $this->actingAs($this->operator)->get(route('help.show', ['path' => 'en/agent/01-start.md']))->assertOk();
        $page->assertSee('<h2 id="signing-in">', false)
            ->assertSee('<strong>password</strong>', false)
            ->assertSee('<table>', false)
            ->assertSee('src="'.route('help.asset', ['path' => 'en/images/dash.png']).'"', false)
            ->assertSee('<h2 id="admins--operators">', false)
            ->assertSee('On this page')
            ->assertSee('Agent guide')                       // sidebar
            ->assertDontSee('Administrator guide')           // not for operators
            ->assertSee('Roles are explained in People.', false)   // the admin link became text
            ->assertDontSee('01-people.md');

        $this->actingAs($this->operator)->get(route('help.index'))->assertOk()
            ->assertSee('<h1 id="documentation">', false)
            ->assertSee(route('help.show', ['path' => 'en/agent/README.md']), false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertSee('href="https://example.com"', false)
            ->assertDontSee('README.md">Project', false);

        $this->actingAs($this->operator)->get(route('help.asset', ['path' => 'en/images/dash.png']))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_administrator_guide_and_references_are_for_administrators(): void
    {
        foreach (['en/admin/01-people.md', 'security.md'] as $path) {
            $this->actingAs($this->operator)->get(route('help.show', ['path' => $path]))->assertForbidden();
            $this->actingAs($this->admin)->get(route('help.show', ['path' => $path]))->assertOk();
        }
        $this->actingAs($this->operator)->get(route('help.asset', ['path' => 'api.yaml']))->assertForbidden();
        $this->actingAs($this->admin)->get(route('help.asset', ['path' => 'api.yaml']))->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

        $this->actingAs($this->admin)->get(route('help.index'))->assertOk()
            ->assertSee('Administrator guide')->assertSee('Technical references')
            ->assertSee(route('help.show', ['path' => 'security.md']).'#a01', false);
        $this->actingAs($this->admin)->get(route('help.show', ['path' => 'en/agent/01-start.md']))
            ->assertSee(route('help.show', ['path' => 'en/admin/01-people.md']).'#roles', false);

        // Customers have no help pages.
        $this->actingAs($this->customer)->get(route('help.index'))->assertForbidden();
    }

    public function test_only_files_inside_the_docs_folder_are_served(): void
    {
        file_put_contents(storage_path('framework/testing/outside.md'), '# Outside');

        $this->actingAs($this->admin)->get('/help/../outside.md')->assertNotFound();
        $this->actingAs($this->admin)->get('/help/en%2F..%2F..%2Foutside.md')->assertNotFound();
        $this->actingAs($this->admin)->get('/help/assets/..%2F..%2F..%2F.env')->assertNotFound();
        $this->actingAs($this->admin)->get('/help/missing.md')->assertNotFound();
        $this->actingAs($this->admin)->get(route('help.asset', ['path' => 'en/README.md']))->assertNotFound();

        @unlink(storage_path('framework/testing/outside.md'));
    }

    public function test_search_finds_pages_the_reader_may_open(): void
    {
        $this->actingAs($this->operator)->get(route('help.index', ['q' => 'Password RESET']))->assertOk()
            ->assertSee('1 page about')
            ->assertSee('Getting started')
            ->assertSee(route('help.show', ['path' => 'en/agent/01-start.md']).'#signing-in', false)
            ->assertSee('Use the <mark>password</mark> <mark>reset</mark> when you forgot it.', false);

        $this->actingAs($this->operator)->get(route('help.index', ['q' => 'permissions']))->assertSee('Nothing found');
        $this->actingAs($this->admin)->get(route('help.index', ['q' => 'permissions']))->assertSee('People')->assertSee('#roles', false);
    }

    /** Every link between the real documentation files points to an existing page, image and heading. */
    public function test_the_real_documentation_has_no_broken_links(): void
    {
        config(['ticket.docs_path' => base_path('docs')]);
        $docs = app(Documentation::class);
        $pages = collect($docs->navigation($this->admin))->flatten(1)->pluck('path');
        $this->assertGreaterThan(20, $pages->count());

        $ids = [];
        foreach ($pages as $path) {
            $ids[$path] = preg_match_all('/ id="([^"]+)"/', $docs->render($path, $this->admin)['html'], $m) ? $m[1] : [];
        }

        $problems = [];
        foreach ($pages as $path) {
            preg_match_all('/!?\[[^\]]*\]\(([^)\s]+)\)/', file_get_contents(base_path("docs/{$path}")), $links);
            foreach ($links[1] as $link) {
                if (preg_match('#^(https?:|mailto:)#', $link)) {
                    continue;
                }
                [$target, $fragment] = array_pad(explode('#', $link, 2), 2, null);
                $targetPath = $target === '' ? $path : $this->resolve(dirname($path).'/'.$target);
                if ($targetPath === null) {
                    continue;                       // outside docs/ (the project README): shown as text
                }
                if (! is_file(base_path("docs/{$targetPath}"))) {
                    $problems[] = "{$path}: {$link} (missing file)";
                } elseif ($fragment !== null && isset($ids[$targetPath]) && ! in_array($fragment, $ids[$targetPath], true)) {
                    $problems[] = "{$path}: {$link} (no such heading)";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    private function resolve(string $path): ?string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                if (! $parts) {
                    return null;
                }
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }
}
