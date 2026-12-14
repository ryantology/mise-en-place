<?php

namespace App\Http\Controllers;

use App\Enums\PrintJobSection;
use App\Enums\PrintJobStatus;
use App\Exceptions\PrintShimException;
use App\Models\Printer;
use App\Models\Recipe;
use App\Models\RelaySetupLink;
use App\Services\PrintShimClient;
use App\Services\ReceiptFormatterService;
use App\Services\RelaySetupService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PrinterController extends Controller
{
    public const GENERIC_PRINT_FAILURE = 'Print failed. Check the server logs.';

    public function index(): Response
    {
        $printers = Printer::with(['setupLinks', 'printJobs' => function ($query) {
            $query->with('recipe:id,title')
                ->latest('requested_at');
        }])->get()->map(function (Printer $printer) {
            return [
                'id' => $printer->id,
                'name' => $printer->name,
                'endpoint_url' => $printer->endpoint_url,
                'cf_access_client_id' => $printer->cf_access_client_id,
                'has_shim_token' => filled($printer->shim_token),
                'has_cf_access_client_secret' => filled($printer->cf_access_client_secret),
                'shim_token_generated' => $printer->shim_token_generated,
                'relay_set_up_at' => $printer->relay_set_up_at?->toISOString(),
                'relay_setup_pending' => $printer->setupLinks->contains(fn (RelaySetupLink $link) => $link->isUsable()),
                'paper_width' => $printer->paper_width,
                'condensed' => $printer->condensed,
                'is_default' => $printer->is_default,
                'recent_jobs' => $printer->printJobs->take(10)->map(fn ($job) => [
                    'id' => $job->id,
                    'recipe_title' => $job->recipe?->title ?? 'Unknown',
                    'status' => $job->status,
                    'section' => $job->section,
                    'requested_at' => $job->requested_at?->toISOString(),
                    'completed_at' => $job->completed_at?->toISOString(),
                    'error_message' => $job->error_message,
                ]),
            ];
        });

        return Inertia::render('Printers/Index', [
            'printers' => $printers,
        ]);
    }

    public function store(Request $request, RelaySetupService $relaySetup): RedirectResponse
    {
        $generateToken = $request->input('token_source') === 'generate';

        if ($generateToken && ! Gate::allows('admin')) {
            throw ValidationException::withMessages([
                'token_source' => 'Only admins can generate a relay token.',
            ]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'endpoint_url' => self::endpointUrlRules(),
            'token_source' => 'nullable|string|in:generate,manual',
            'shim_token' => $generateToken ? 'prohibited' : 'required|string',
            'cf_access_client_id' => 'nullable|string|max:255',
            'cf_access_client_secret' => 'nullable|string|required_with:cf_access_client_id',
            'paper_width' => 'nullable|integer|in:58,80',
            'condensed' => 'nullable|boolean',
        ]);

        $printer = Printer::create([
            'name' => $validated['name'],
            'endpoint_url' => rtrim($validated['endpoint_url'], '/'),
            'shim_token' => $generateToken ? $relaySetup->generateToken() : $validated['shim_token'],
            'shim_token_generated' => $generateToken,
            'cf_access_client_id' => $validated['cf_access_client_id'] ?? null,
            'cf_access_client_secret' => $validated['cf_access_client_secret'] ?? null,
            'paper_width' => $validated['paper_width'] ?? 80,
            'condensed' => $validated['condensed'] ?? false,
            'is_default' => Printer::count() === 0,
        ]);

        $redirect = redirect()->route('printers.index')
            ->with('success', 'Printer added.');

        if ($generateToken) {
            $redirect->with('relay_setup', $this->issueSetupLink($relaySetup, $printer));
        }

        return $redirect;
    }

    public function setupLink(Printer $printer, RelaySetupService $relaySetup): RedirectResponse
    {
        return redirect()->route('printers.index')
            ->with('relay_setup', $this->issueSetupLink($relaySetup, $printer));
    }

    /**
     * Issue a setup link and shape it for the flash. The plain token is never included.
     *
     * @return array{printer_id: int, command: string, expires_at: string}
     */
    private function issueSetupLink(RelaySetupService $relaySetup, Printer $printer): array
    {
        $link = $relaySetup->issue($printer);

        return [
            'printer_id' => $printer->id,
            'command' => $link['command'],
            'expires_at' => $link['expires_at']->toISOString(),
        ];
    }

    public function update(Request $request, Printer $printer, RelaySetupService $relaySetup): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'endpoint_url' => self::endpointUrlRules(),
            'shim_token' => 'nullable|string',
            'cf_access_client_id' => 'nullable|string|max:255',
            'cf_access_client_secret' => 'nullable|string',
            'paper_width' => 'nullable|integer|in:58,80',
            'condensed' => 'nullable|boolean',
        ]);

        $attributes = [
            'name' => $validated['name'],
            'endpoint_url' => rtrim($validated['endpoint_url'], '/'),
            'cf_access_client_id' => $validated['cf_access_client_id'] ?? null,
            'paper_width' => $validated['paper_width'] ?? 80,
            'condensed' => $validated['condensed'] ?? false,
        ];

        $endpointChanged = ! self::sameEndpoint($printer->endpoint_url, $attributes['endpoint_url']);
        $tokenEntered = filled($validated['shim_token'] ?? null);

        // A generated token is not known to the person editing, so a new endpoint
        // gets a fresh one and an install command instead of a re-entry prompt.
        $rotateGeneratedToken = $endpointChanged
            && ! $tokenEntered
            && $printer->shim_token_generated
            && Gate::allows('admin');

        if ($endpointChanged) {
            $this->requireSecretsForNewEndpoint($validated, $attributes['cf_access_client_id'], $rotateGeneratedToken);
        }

        // Blank secrets mean "keep the stored value"; stored values are never sent to the browser.
        if (blank($attributes['cf_access_client_id'])) {
            $attributes['cf_access_client_secret'] = null;
        } elseif (filled($validated['cf_access_client_secret'] ?? null)) {
            $attributes['cf_access_client_secret'] = $validated['cf_access_client_secret'];
        } elseif (blank($printer->cf_access_client_secret)) {
            throw ValidationException::withMessages([
                'cf_access_client_secret' => 'The access client secret is required when a client ID is set.',
            ]);
        }

        $tokenWillChange = $tokenEntered || $rotateGeneratedToken;

        if ($tokenEntered) {
            $attributes['shim_token'] = $validated['shim_token'];
            $attributes['shim_token_generated'] = false;
        } elseif ($rotateGeneratedToken) {
            $attributes['shim_token'] = $relaySetup->generateToken();
            $attributes['shim_token_generated'] = true;
        }

        if ($tokenWillChange) {
            // No relay holds the new token yet.
            $attributes['relay_set_up_at'] = null;
        }

        $setupLink = DB::transaction(function () use ($printer, $attributes, $tokenWillChange, $rotateGeneratedToken, $relaySetup): ?array {
            // Lock the printer before its links, the same order RelaySetupService uses.
            // SQLite ignores row locks; Postgres in production honors them.
            Printer::query()->whereKey($printer->getKey())->lockForUpdate()->first();

            // Void old commands before the new token is stored, so none can redeem it.
            if ($tokenWillChange) {
                $relaySetup->voidUnusedLinks($printer);
            }

            $printer->update($attributes);

            return $rotateGeneratedToken ? $this->issueSetupLink($relaySetup, $printer) : null;
        });

        $redirect = redirect()->route('printers.index')
            ->with('success', 'Printer updated.');

        if ($setupLink !== null) {
            $redirect->with('relay_setup', $setupLink);
        }

        return $redirect;
    }

    /**
     * Stored secrets must never follow the printer to a new host, so a changed
     * endpoint needs every secret entered again.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    private function requireSecretsForNewEndpoint(array $validated, ?string $accessClientId, bool $tokenWillBeGenerated = false): void
    {
        $messages = [];

        if (! $tokenWillBeGenerated && blank($validated['shim_token'] ?? null)) {
            $messages['shim_token'] = 'Enter the relay token again when changing the endpoint URL.';
        }

        if (filled($accessClientId) && blank($validated['cf_access_client_secret'] ?? null)) {
            $messages['cf_access_client_secret'] = 'Enter the access client secret again when changing the endpoint URL.';
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * An endpoint is a plain HTTPS base URL. Query strings, fragments and
     * embedded credentials would leak into every request or hide the real host.
     *
     * @return array<int, mixed>
     */
    private static function endpointUrlRules(): array
    {
        return [
            'bail',
            'required',
            'string',
            'url:https',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail): void {
                $parts = parse_url((string) $value);

                if ($parts === false) {
                    return;
                }

                if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
                    $fail('The endpoint URL must not include a query string, fragment or credentials.');
                }
            },
        ];
    }

    private static function sameEndpoint(?string $storedUrl, string $newUrl): bool
    {
        return self::normalizeEndpoint($storedUrl) === self::normalizeEndpoint($newUrl);
    }

    private static function normalizeEndpoint(?string $url): string
    {
        return preg_replace_callback(
            '#^[a-z][a-z0-9+.-]*://[^/?\#]*#i',
            fn (array $match): string => strtolower($match[0]),
            rtrim((string) $url, '/'),
        );
    }

    public function destroy(Printer $printer): RedirectResponse
    {
        $printer->delete();

        return redirect()->route('printers.index')
            ->with('success', 'Printer deleted.');
    }

    public function setDefault(Printer $printer): RedirectResponse
    {
        Printer::where('is_default', true)->update(['is_default' => false]);
        $printer->update(['is_default' => true]);

        return redirect()->route('printers.index')
            ->with('success', "{$printer->name} is now the default printer.");
    }

    public function status(Printer $printer, PrintShimClient $printShim): JsonResponse
    {
        return response()->json($printShim->status($printer));
    }

    public function testPrint(Printer $printer, ReceiptFormatterService $formatter, PrintShimClient $printShim): RedirectResponse
    {
        $recipe = Recipe::create([
            'title' => 'Test Print',
            'source_url' => 'mise-en-place://test-print',
            'shopping_list' => [
                'produce' => [
                    ['item' => 'Lemons', 'quantity' => '2'],
                    ['item' => 'Fresh basil', 'quantity' => '1 bunch'],
                ],
                'pantry' => [
                    ['item' => 'Olive oil', 'quantity' => '2 tbsp'],
                    ['item' => 'Salt', 'quantity' => 'to taste'],
                ],
            ],
            'mise_en_place' => [
                [
                    'step' => 1,
                    'label' => 'Prep ingredients',
                    'dry' => [
                        ['ingredient' => 'Salt', 'quantity' => '1 tsp', 'prep' => ''],
                    ],
                    'wet' => [
                        ['ingredient' => 'Olive oil', 'quantity' => '2 tbsp', 'prep' => ''],
                        ['ingredient' => 'Lemon juice', 'quantity' => '1 tbsp', 'prep' => 'freshly squeezed'],
                    ],
                ],
            ],
            'cooking_steps' => [
                ['step' => 1, 'instruction' => 'This is a test print. If you can read this, your printer is working correctly.'],
            ],
        ]);

        $printJob = $recipe->printJobs()->create([
            'printer_id' => $printer->id,
            'status' => PrintJobStatus::Failed,
            'section' => PrintJobSection::All,
            'requested_at' => now(),
        ]);

        try {
            $lineWidth = ReceiptFormatterService::lineWidth($printer->paper_width, $printer->condensed);
            $printShim->print($printer, $formatter->render($recipe, $lineWidth));

            $printJob->update([
                'status' => PrintJobStatus::Completed,
                'completed_at' => now(),
            ]);

            $recipe->delete();

            return redirect()->route('printers.index')
                ->with('success', 'Test print sent successfully.');
        } catch (PrintShimException $exception) {
            $errorMessage = $exception->getMessage();
            $flashMessage = "Print failed: {$errorMessage}";
        } catch (\Throwable $exception) {
            Log::error('Test print failed', [
                'printer_id' => $printer->id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $errorMessage = $flashMessage = self::GENERIC_PRINT_FAILURE;
        }

        $printJob->update([
            'error_message' => $errorMessage,
            'completed_at' => now(),
        ]);

        $recipe->delete();

        return redirect()->route('printers.index')
            ->with('error', $flashMessage);
    }
}
