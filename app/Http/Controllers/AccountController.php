<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Account/Index', [
            'passkeys' => $request->user()
                ->passkeys()
                ->oldest()
                ->get()
                ->map(fn (Passkey $passkey): array => [
                    'id' => $passkey->id,
                    'name' => $passkey->name,
                    'created_at' => $passkey->created_at,
                    'last_used_at' => $passkey->last_used_at,
                ])
                ->all(),
        ]);
    }
}
