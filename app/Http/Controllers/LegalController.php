<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public const array DOCUMENTS = ['terms' => 'Terms of Service', 'privacy' => 'Privacy Policy'];

    public static function markdown(string $document): string
    {
        return Setting::get("legal.{$document}") ?: (string) file_get_contents(resource_path("legal/{$document}.md"));
    }

    public function __invoke(string $document): Response
    {
        return Inertia::render('legal', [
            'title' => self::DOCUMENTS[$document],
            'html' => Str::markdown(self::markdown($document), ['html_input' => 'strip', 'allow_unsafe_links' => false]),
        ]);
    }
}
