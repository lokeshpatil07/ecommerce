<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Newsletter;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function subscribe(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:190',
        ]);

        Newsletter::updateOrCreate(
            ['email' => strtolower(trim($validated['email']))],
            ['is_subscribed' => true, 'subscribed_at' => now()]
        );

        return ApiResponse::success([
            'subscribed' => true,
            'message' => 'Welcome to the Sonaraa Inner Circle! Check your inbox for your 15% code.',
        ]);
    }
}

