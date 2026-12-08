<?php

namespace App\Http\Controllers;

use App\Models\FaqArticle;
use App\Models\FaqCategory;
use App\Support\Audit;
use App\Support\MailHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The internal FAQ: read with "faq:read", write with "faq:write".
 * Article text is sanitized like mail HTML; drafts are for writers only.
 */
class FaqController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('faq:read');
        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->query('category');

        $articles = FaqArticle::visibleTo($user)
            ->when($search !== '', fn ($q) => $q->search($search))
            ->when($categoryId === 'none', fn ($q) => $q->whereNull('faq_category_id'))
            ->when(ctype_digit((string) $categoryId), fn ($q) => $q->where('faq_category_id', (int) $categoryId))
            ->with('category')
            ->orderByDesc('updated_at')
            ->paginate(30)->withQueryString();

        return view('faq.index', [
            'articles' => $articles,
            'categories' => FaqCategory::withCount(['articles' => fn ($q) => $q->visibleTo($user)])->orderBy('position')->orderBy('name')->get(),
            'search' => $search,
            'categoryId' => $categoryId,
        ]);
    }

    public function show(Request $request, FaqArticle $article): View
    {
        $this->authorize('faq:read');
        abort_unless($article->published || $request->user()->hasPermission('faq:write'), 404);

        $article->increment('views');

        return view('faq.show', ['article' => $article->load(['category', 'author', 'editor'])]);
    }

    public function create(): View
    {
        $this->authorize('faq:write');

        return $this->form(new FaqArticle);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('faq:write');
        $article = new FaqArticle($this->validated($request));
        $article->forceFill(['created_by' => $request->user()->id, 'updated_by' => $request->user()->id])->save();
        app(Audit::class)->record('faq.created', $article, ['title' => $article->title]);

        return redirect()->route('faq.show', $article)->with('status', __('faq.saved'));
    }

    public function edit(FaqArticle $article): View
    {
        $this->authorize('faq:write');

        return $this->form($article);
    }

    public function update(Request $request, FaqArticle $article): RedirectResponse
    {
        $this->authorize('faq:write');
        $article->fill($this->validated($request))->forceFill(['updated_by' => $request->user()->id])->save();
        app(Audit::class)->record('faq.updated', $article, ['title' => $article->title]);

        return redirect()->route('faq.show', $article)->with('status', __('faq.saved'));
    }

    public function destroy(FaqArticle $article): RedirectResponse
    {
        $this->authorize('faq:write');
        $article->delete();
        app(Audit::class)->record('faq.deleted', $article, ['title' => $article->title]);

        return redirect()->route('faq.index')->with('status', __('faq.deleted'));
    }

    public function categories(): View
    {
        $this->authorize('faq:write');

        return view('faq.categories', ['categories' => FaqCategory::withCount('articles')->orderBy('position')->orderBy('name')->get()]);
    }

    public function saveCategory(Request $request, ?FaqCategory $category = null): RedirectResponse
    {
        $this->authorize('faq:write');
        $data = $request->validateWithBag('category', [
            'name' => ['required', 'string', 'max:80', Rule::unique('faq_categories', 'name')->ignore($category)],
            'icon' => ['nullable', 'string', 'max:8'],
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        ($category ?? new FaqCategory)->fill(['name' => trim($data['name']), 'icon' => $data['icon'] ?? null, 'position' => (int) ($data['position'] ?? 0)])->save();

        return redirect()->route('faq.categories')->with('status', __('faq.saved'));
    }

    public function destroyCategory(FaqCategory $category): RedirectResponse
    {
        $this->authorize('faq:write');
        $category->delete(); // its articles stay, without category

        return redirect()->route('faq.categories')->with('status', __('faq.deleted'));
    }

    private function form(FaqArticle $article): View
    {
        return view('faq.form', ['article' => $article, 'categories' => FaqCategory::orderBy('position')->orderBy('name')->get()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'faq_category_id' => ['nullable', 'integer', 'exists:faq_categories,id'],
            'keywords' => ['nullable', 'string', 'max:500'],
            'format' => ['required', Rule::in(['html', 'text'])],
            'body' => ['required', 'string', 'max:200000'],
            'published' => ['boolean'],
            'customer_visible' => ['boolean'],
        ]);

        return [
            'title' => trim($data['title']),
            'faq_category_id' => $data['faq_category_id'] ?? null,
            'keywords' => filled($data['keywords'] ?? null) ? trim($data['keywords']) : null,
            'body' => $data['format'] === 'html' ? MailHtml::sanitize($data['body']) : MailHtml::fromText(trim($data['body'])),
            'published' => $request->boolean('published'),
            'customer_visible' => $request->boolean('customer_visible'),
        ];
    }

    /**
     * An article to put into an answer: only published articles marked
     * "may be sent to customers". Called by the answer editor on a ticket.
     */
    public function answer(FaqArticle $article): JsonResponse
    {
        $this->authorize('faq:read');
        abort_unless($article->published && $article->customer_visible, 404);

        return response()->json([
            'title' => $article->title,
            'html' => $article->body,
            'text' => MailHtml::toText($article->body),
        ]);
    }
}
