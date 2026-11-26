<?php

namespace App\Http\Controllers;

use App\Services\ApercuSecurise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApercuManifesteController extends Controller
{
    // Donne la liste des pages d'un document à la visionneuse, ou « en préparation ».
    public function __invoke(Request $request, string $type, int $id, ApercuSecurise $apercus): JsonResponse
    {
        return response()
            ->json($apercus->manifeste($request->user(), $type, $id))
            ->header('Cache-Control', 'no-store, private');
    }
}
