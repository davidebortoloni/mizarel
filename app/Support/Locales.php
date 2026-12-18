<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

/**
 * The languages of the interface. English is the source language: the code is
 * written in English and lang/<locale>.json holds the other languages, keyed by
 * the English text. Each person picks their own; whoever has not picked one
 * gets the language of their browser, or English.
 *
 * The memory itself has one language for the whole team (picked by an admin):
 * agents write entries in it, whatever language they talk to their person in.
 */
class Locales
{
    public const SUPPORTED = [
        'en' => 'English',
        'it' => 'Italiano',
        'de' => 'Deutsch',
        'fr' => 'Français',
        'es' => 'Español',
    ];

    public const DEFAULT = 'en';

    /** Names of the languages in English, for the text the agents read. */
    public const ENGLISH_NAMES = [
        'en' => 'English',
        'it' => 'Italian',
        'de' => 'German',
        'fr' => 'French',
        'es' => 'Spanish',
    ];

    public static function supports(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::SUPPORTED);
    }

    /** The person's choice, then the cookie of the login page, then the browser, then English. */
    public static function forRequest(Request $request): string
    {
        $chosen = $request->user()?->locale ?? $request->cookie('locale');

        if (self::supports($chosen)) {
            return $chosen;
        }

        foreach ($request->getLanguages() as $language) {
            $short = strtolower(substr($language, 0, 2));

            if (self::supports($short)) {
                return $short;
            }
        }

        return self::DEFAULT;
    }

    /** The language the agents write the memory in. */
    public static function memory(): string
    {
        $locale = Setting::get('memory_language');

        return self::supports($locale) ? $locale : self::DEFAULT;
    }

    /** The translations of a language for the frontend (English needs none: the keys are the text). */
    public static function translations(string $locale): array
    {
        if ($locale === self::DEFAULT) {
            return [];
        }

        $path = lang_path("{$locale}.json");

        return File::exists($path) ? json_decode(File::get($path), true) ?? [] : [];
    }
}
