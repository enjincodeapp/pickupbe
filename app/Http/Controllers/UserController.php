<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Update the authenticated user's location.
     *
     * PATCH /api/user/location
     */
    public function updateLocation(Request $request): JsonResponse
    {
        $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'neighborhood' => 'nullable|string|max:255',
        ]);

        $user = $request->user();

        $user->update([
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'neighborhood' => $request->neighborhood ?? $user->neighborhood,
        ]);

        return response()->json([
            'message' => 'Location updated successfully.',
            'user' => $user,
        ]);
    }
}
