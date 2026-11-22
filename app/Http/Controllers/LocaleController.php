<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function switch(Request $request, string $locale)
    {
        abort_unless(array_key_exists($locale, SetLocale::LOCALES), 404);

        $request->session()->put('locale', $locale);

        // The captcha image request is recorded as the "previous" URL on the login page;
        // never send the user back to the raw image.
        $back = url()->previous();
        if (str_starts_with((string) parse_url($back, PHP_URL_PATH), '/captcha')) {
            $back = route('login');
        }

        return redirect()->to($back);
    }
}
