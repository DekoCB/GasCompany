<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Http\Controllers\Controller;
use App\Shared\Services\DocumentLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DocumentLookupController extends Controller
{
    public function __invoke(Request $request, DocumentLookupService $service): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'max:10'],
            'number' => ['required', 'string', 'max:20'],
        ]);

        return response()->json($service->lookup($data['type'], $data['number']));
    }
}
