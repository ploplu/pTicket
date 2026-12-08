<?php

namespace App\Http\Controllers\Admin;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Queue;
use App\Models\Signature;
use App\Support\MailHtml;
use App\Support\Placeholders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SignatureController extends AdminController
{
    public function index(): View
    {
        $usage = Queue::query()->whereNotNull('signature_id')->get(['name', 'signature_id'])->groupBy('signature_id');

        return view('admin.signatures.index', ['signatures' => Signature::orderBy('name')->get(), 'usage' => $usage]);
    }

    public function create(): Response
    {
        return $this->form(new Signature);
    }

    public function store(Request $request): RedirectResponse
    {
        $signature = Signature::create($this->validated($request));
        $this->audit('signature.created', $signature, ['name' => $signature->name]);

        return $this->done('admin.signatures.index', __('admin.saved'));
    }

    public function edit(Signature $signature): Response
    {
        return $this->form($signature);
    }

    public function update(Request $request, Signature $signature): RedirectResponse
    {
        $signature->update($this->validated($request));
        $this->audit('signature.updated', $signature, ['name' => $signature->name]);

        return $this->done('admin.signatures.index', __('admin.saved'));
    }

    public function destroy(Signature $signature): RedirectResponse
    {
        $signature->delete(); // queues using it fall back to no signature
        $this->audit('signature.deleted', $signature, ['name' => $signature->name]);

        return $this->done('admin.signatures.index', __('admin.deleted'));
    }

    /**
     * The editor shows the signature as it will look in the mail: its inline
     * styles and its logo from an https:// address. The page policy allows
     * style attributes (no <style> blocks) and https images for that; scripts
     * stay nonce-only, and the body is sanitised when it is saved.
     */
    private function form(Signature $signature): Response
    {
        return response()->view('admin.signatures.form', ['signature' => $signature])->header('Content-Security-Policy', SecurityHeaders::policy([
            'img-src' => "'self' data: https: ".SecurityHeaders::GRAVATAR,
            'style-src-attr' => "'unsafe-inline'",
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'format' => ['nullable', Rule::in(['text', 'html'])],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $data['format'] ??= 'text';

        if ($data['format'] === 'html') {
            // Placeholders in links come back URL-encoded from the sanitiser; keep them readable.
            $data['body'] = Placeholders::decodeInUrls(MailHtml::sanitize($data['body']));
            if (MailHtml::toText($data['body']) === '' && ! str_contains($data['body'], '<img')) {
                throw ValidationException::withMessages(['body' => __('validation.required', ['attribute' => __('admin.signatures.body')])]);
            }
        } else {
            $data['body'] = trim(str_replace("\r\n", "\n", $data['body']));
        }

        return $data;
    }
}
