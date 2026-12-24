<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fallback for /storage/* on hosts where uploads are copied into public_html only at deploy time.
 * Apache serves a file that already exists there; a newer upload reaches this route instead.
 */
class PublicFileController extends Controller
{
    private const ALLOWED_PREFIXES = ['storefront/', 'logos/'];
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public function show(string $path): Response
    {
        $path = ltrim($path, '/');

        abort_if(str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\'), 404);
        abort_unless(collect(self::ALLOWED_PREFIXES)->contains(fn ($p) => str_starts_with($path, $p)), 404);
        abort_unless(in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::ALLOWED_EXTENSIONS, true), 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
    }
}
