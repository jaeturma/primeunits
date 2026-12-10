<?php

namespace App\Http\Controllers\Adm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LegalController;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SettingController extends Controller
{
    private const array SECRETS = ['recaptcha.secret_key', 'google.client_secret', 'facebook.client_secret', 'smtp.password'];

    public function index(): Response
    {
        $values = [];

        foreach ($this->rules() as $group => $fields) {
            foreach (array_keys($fields) as $field) {
                $key = "{$group}.{$field}";
                $values[$group][$field] = in_array($key, self::SECRETS, true) ? '' : (string) Setting::get($key);
            }
        }

        foreach (array_keys(LegalController::DOCUMENTS) as $document) {
            $values['legal'][$document] = LegalController::markdown($document);
        }

        return Inertia::render('adm/settings/index', [
            'values' => $values,
            'savedSecrets' => collect(self::SECRETS)->filter(fn (string $key): bool => filled(Setting::get($key)))->values(),
            'redirectUris' => [
                'google' => url('/auth/google/callback'),
                'facebook' => url('/auth/facebook/callback'),
            ],
        ]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        $data = $request->validate($this->rules()[$group]);

        foreach ($data as $field => $value) {
            $key = "{$group}.{$field}";

            // A blank secret means "keep the saved one": it is never sent to the browser.
            if (in_array($key, self::SECRETS, true) && blank($value)) {
                continue;
            }

            Setting::put($key, is_bool($value) ? (string) (int) $value : ($value === null ? null : (string) $value));
        }

        Setting::applyToConfig();
        // Long-running queue workers only read settings at start-up.
        Artisan::call('queue:restart');

        return back()->with('settingsResult', ['group' => $group, 'ok' => true, 'message' => 'Saved.']);
    }

    public function test(Request $request, string $group): RedirectResponse
    {
        try {
            [$ok, $message] = match ($group) {
                'smtp' => $this->testSmtp($request),
                'recaptcha' => $this->testRecaptcha(),
                'google' => $this->testGoogle(),
                'facebook' => $this->testFacebook(),
            };
        } catch (Throwable $exception) {
            [$ok, $message] = [false, $exception->getMessage()];
        }

        return back()->with('settingsResult', compact('group', 'ok', 'message'));
    }

    /** @return array<string, array<string, array<int, mixed>>> */
    private function rules(): array
    {
        $social = [
            'enabled' => ['required', 'boolean'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
        ];

        return [
            'recaptcha' => [
                'enabled' => ['required', 'boolean'],
                'site_key' => ['nullable', 'string', 'max:255'],
                'secret_key' => ['nullable', 'string', 'max:255'],
            ],
            'smtp' => [
                'host' => ['nullable', 'string', 'max:255'],
                'port' => ['nullable', 'integer', 'between:1,65535'],
                'username' => ['nullable', 'string', 'max:255'],
                'password' => ['nullable', 'string', 'max:255'],
                'scheme' => ['nullable', Rule::in(['smtp', 'smtps'])],
                'from_address' => ['nullable', 'email', 'max:255'],
                'from_name' => ['nullable', 'string', 'max:255'],
            ],
            'google' => $social,
            'facebook' => $social,
            'legal' => [
                'terms' => ['required', 'string', 'max:100000'],
                'privacy' => ['required', 'string', 'max:100000'],
            ],
        ];
    }

    /** @return array{bool, string} */
    private function testSmtp(Request $request): array
    {
        $to = $request->user()->email;

        Mail::mailer('smtp')->raw('SMTP is working.', fn ($message) => $message->to($to)->subject('SMTP test'));

        return [true, "Test email sent to {$to}."];
    }

    /** @return array{bool, string} */
    private function testRecaptcha(): array
    {
        $errors = (array) Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', [
            'secret' => config('services.recaptcha.secret_key'),
            'response' => 'connection-test',
        ])->throw()->json('error-codes');

        // A dummy token is always rejected; what matters is whether the secret was.
        return in_array('invalid-input-response', $errors, true) && ! in_array('invalid-input-secret', $errors, true)
            ? [true, 'Secret key accepted. The site key is only proven by the widget showing on the register page.']
            : [false, 'Google rejected the secret key.'];
    }

    /** @return array{bool, string} */
    private function testGoogle(): array
    {
        $error = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'grant_type' => 'authorization_code',
            'code' => 'connection-test',
            'redirect_uri' => url('/auth/google/callback'),
        ])->json('error');

        // "invalid_grant" means the credentials passed and only the dummy code was refused.
        return $error === 'invalid_grant'
            ? [true, 'Google accepted the client ID and secret. Now try a real sign-in to check the redirect URI.']
            : [false, 'Google rejected the connection: '.($error ?? 'unexpected response')];
    }

    /** @return array{bool, string} */
    private function testFacebook(): array
    {
        $response = Http::timeout(10)->get('https://graph.facebook.com/oauth/access_token', [
            'client_id' => config('services.facebook.client_id'),
            'client_secret' => config('services.facebook.client_secret'),
            'grant_type' => 'client_credentials',
        ]);

        return $response->successful() && filled($response->json('access_token'))
            ? [true, 'Facebook accepted the app ID and secret. Now try a real sign-in to check the redirect URI.']
            : [false, 'Facebook rejected the connection: '.($response->json('error.message') ?? 'unexpected response')];
    }
}
