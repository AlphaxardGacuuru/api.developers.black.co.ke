<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermsAcceptanceController extends Controller
{
    /**
     * Record that the signed in user accepted the current terms.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'terms' => 'accepted',
        ], [
            'terms.accepted' => 'Please accept the Terms of Service and Privacy Policy to continue.',
        ]);

        $user = $request->user();

        // terms_accepted_at isn't fillable, so it's set here on purpose.
        $user->forceFill(['terms_accepted_at' => now()])
            ->save();

        return response()->json([
            'message' => 'Thanks for accepting the terms.',
            'mustAcceptTerms' => ! $user->hasAcceptedCurrentTerms(),
        ]);
    }
}
