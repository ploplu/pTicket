<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Portal\PortalAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /** Image types safe to show inline; everything else is downloaded. */
    private const INLINE = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /**
     * Staff with access to the ticket, its customer, or a magic-link visitor
     * (portal visitors never get attachments of internal notes).
     */
    public function show(Request $request, Attachment $attachment, PortalAccess $access): StreamedResponse
    {
        $article = $attachment->article;
        $ticket = $article->ticket;

        abort_unless($request->user()?->can('view', $ticket) || $access->canView($request, $ticket), 403);
        abort_if($article->isInternal() && ! $request->user()?->isStaff(), 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        $mime = strtolower((string) $attachment->mime);
        $inline = in_array($mime, self::INLINE, true);

        return Storage::disk('local')->response(
            $attachment->path,
            $attachment->filename,
            [
                'Content-Type' => $inline ? $mime : 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control' => 'private, max-age=3600',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }
}
