<?php

namespace App\Http\Middleware;

use App\Support\Business;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uses the language the visitor picked, or the owner's default from Admin > Settings.
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'fil'];

    public function __construct(protected Business $business)
    {
        //
    }

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale');

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = $this->business->defaultLocale();
        }

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
