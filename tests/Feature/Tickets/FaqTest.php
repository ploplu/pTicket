<?php

namespace Tests\Feature\Tickets;

use App\Models\FaqArticle;
use App\Models\FaqCategory;
use App\Models\Role;
use App\Models\User;

class FaqTest extends TicketTestCase
{
    public function test_writers_write_and_operators_read(): void
    {
        $writer = User::factory()->operator()->create(['mfa_enabled' => false, 'role_id' => Role::create(['name' => 'Editors', 'kind' => 'staff', 'permissions' => ['faq:read', 'faq:write']])->id]);
        $printers = FaqCategory::create(['name' => 'Printers', 'icon' => '🖨']);

        // Operators read (built-in role), but do not write.
        $this->assertTrue($this->operator->hasPermission('faq:read'));
        $this->actingAs($this->operator)->get(route('faq.index'))->assertOk()->assertSee(route('faq.index'), false)->assertDontSee(route('faq.create'), false);
        $this->get(route('faq.create'))->assertForbidden();

        $this->actingAs($writer)->post(route('faq.store'), [
            'title' => 'Printer shows E42', 'faq_category_id' => $printers->id, 'keywords' => 'paper jam error',
            'format' => 'html', 'body' => '<p>Open tray 2 and remove the paper.</p><script>alert(1)</script><img src=x onerror="alert(2)">', 'published' => '1',
        ])->assertSessionHasNoErrors();
        $article = FaqArticle::sole();
        $this->assertStringNotContainsString('<script', $article->body);
        $this->assertStringNotContainsString('onerror', $article->body);
        $this->assertSame($writer->id, $article->created_by);

        $this->actingAs($writer)->post(route('faq.store'), ['title' => 'Draft idea', 'format' => 'text', 'body' => "Line one\nLine two"])->assertSessionHasNoErrors(); // no "published": draft

        // Search: every word must match title, keywords or text.
        $this->actingAs($this->operator)->get(route('faq.index', ['q' => 'jam e42']))->assertSee('Printer shows E42');
        $this->get(route('faq.index', ['q' => 'scanner']))->assertSee(__('faq.no_results', ['q' => 'scanner']));
        $this->get(route('faq.index', ['category' => $printers->id]))->assertSee('Printer shows E42');
        $this->get(route('faq.show', $article))->assertOk()->assertSee('Open tray 2 and remove the paper.', false);
        $this->assertSame(1, $article->fresh()->views);

        // Drafts are for writers only.
        $draft = FaqArticle::where('title', 'Draft idea')->sole();
        $this->get(route('faq.index'))->assertDontSee('Draft idea');
        $this->get(route('faq.show', $draft))->assertNotFound();
        $this->actingAs($writer)->get(route('faq.show', $draft))->assertOk()->assertSee('Line one<br>', false);

        // Customers never see it.
        $this->actingAs($this->customer)->get(route('faq.index'))->assertForbidden();
    }

    public function test_categories_and_editing(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->post(route('faq.categories.store'), ['name' => 'Network', 'icon' => '🌐', 'position' => '5'])->assertSessionHasNoErrors();
        $network = FaqCategory::sole();
        $article = FaqArticle::create(['title' => 'VPN', 'body' => '<p>Old</p>', 'faq_category_id' => $network->id]);

        $this->get(route('faq.edit', $article))->assertOk()->assertSee('&lt;p&gt;Old&lt;/p&gt;', false);
        $this->put(route('faq.update', $article), ['title' => 'VPN setup', 'format' => 'html', 'body' => '<p>New</p>', 'published' => '1', 'faq_category_id' => $network->id])
            ->assertRedirect(route('faq.show', $article));
        $this->assertSame(['VPN setup', '<p>New</p>', $admin->id], [$article->fresh()->title, $article->fresh()->body, $article->fresh()->updated_by]);

        // Deleting a category keeps its articles.
        $this->delete(route('faq.categories.destroy', $network));
        $this->assertNull($article->fresh()->faq_category_id);
        $this->delete(route('faq.destroy', $article));
        $this->assertModelMissing($article);
    }

    public function test_only_articles_marked_for_customers_go_into_answers(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->post(route('faq.store'), [
            'title' => 'Reset your password', 'format' => 'html', 'body' => '<p>Click <b>Forgot password</b> on the sign-in page.</p>',
            'published' => '1', 'customer_visible' => '1',
        ])->assertSessionHasNoErrors();
        $shared = FaqArticle::sole();
        $this->assertTrue($shared->customer_visible);
        $internal = FaqArticle::create(['title' => 'Server root password', 'body' => '<p>secret</p>']);
        $draft = FaqArticle::create(['title' => 'Draft for customers', 'body' => '<p>x</p>', 'published' => false, 'customer_visible' => true]);
        $this->assertFalse($internal->customer_visible); // off unless ticked

        // The article's text, for the answer editor.
        $this->actingAs($this->operator)->getJson(route('faq.answer', $shared))->assertOk()
            ->assertJson(['title' => 'Reset your password', 'html' => '<p>Click <b>Forgot password</b> on the sign-in page.</p>'])
            ->assertJsonPath('text', 'Click Forgot password on the sign-in page.');
        $this->getJson(route('faq.answer', $internal))->assertNotFound();
        $this->getJson(route('faq.answer', $draft))->assertNotFound();
        $this->actingAs($this->customer)->getJson(route('faq.answer', $shared))->assertForbidden();

        // The ticket page lists only the shareable article, in the reply editor.
        $ticket = $this->ticket();
        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('data-faq-answers', false)
            ->assertSee(route('faq.answer', $shared))
            ->assertDontSee('Server root password')
            ->assertDontSee('Draft for customers');

        // Without FAQ access there is no FAQ button.
        $role = $this->operator->effectiveRole();
        $role->update(['permissions' => array_values(array_diff((array) $role->permissions, ['faq:read']))]);
        $this->actingAs($this->operator->fresh())->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('data-faq-answers', false);
    }
}
