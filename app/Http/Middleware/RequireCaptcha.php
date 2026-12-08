<?php

namespace App\Http\Middleware;

use App\Support\Captcha\ProofOfWork;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a form post without a valid captcha solution, when the captcha is
 * switched on for that form (Administration → Customer portal). Usage: captcha:login
 */
class RequireCaptcha
{
    public function __construct(private readonly ProofOfWork $captcha) {}

    public function handle(Request $request, Closure $next, string $form): Response
    {
        if ($this->captcha->enabledFor($form) && ! $this->captcha->verify($request->input(ProofOfWork::FIELD))) {
            Log::info('Captcha missing or invalid, form refused.', ['form' => $form, 'ip' => $request->ip()]);

            return back()
                ->withInput($request->except(['password', 'password_confirmation', ProofOfWork::FIELD]))
                ->withErrors([ProofOfWork::FIELD => __('account.captcha_failed')]);
        }

        return $next($request);
    }
}
