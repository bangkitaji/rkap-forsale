<?php

namespace App\Http\Controllers;

use App\Services\I18nVersionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class I18nController extends Controller
{
    public function __invoke(Request $request, string $locale, I18nVersionService $i18n): Response
    {
        $normalized = $i18n->normalizeLocale($locale);
        $hash = $i18n->hash($normalized);
        $etag = '"' . $hash . '"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
        }

        $isImmutable = $request->query('v') === $hash;

        return response($i18n->rawJson($normalized), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'ETag' => $etag,
            'Cache-Control' => $isImmutable
                ? 'public, max-age=31536000, immutable'
                : 'public, max-age=300',
        ]);
    }
}
