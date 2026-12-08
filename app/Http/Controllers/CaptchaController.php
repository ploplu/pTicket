<?php

namespace App\Http\Controllers;

use App\Support\Captcha\ProofOfWork;
use Illuminate\Http\JsonResponse;

class CaptchaController extends Controller
{
    /**
     * A fresh challenge for the browser to solve (public/js/captcha-worker.js).
     */
    public function __invoke(ProofOfWork $captcha): JsonResponse
    {
        return response()->json($captcha->challenge(), 200, ['Cache-Control' => 'no-store']);
    }
}
