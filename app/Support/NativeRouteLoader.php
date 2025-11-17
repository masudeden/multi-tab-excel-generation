<?php

namespace App\Support;

use FFI;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

class NativeRouteLoader
{
    public static function register(): void
    {
        $soPath = base_path('native/routes.so'); // Our compiled shared object file location

        // 1) Ensure FFI + .so exists
        if (!extension_loaded('ffi')) {
            Route::any('{any}', function () {
                return response(
                    "🚫 PHP FFI extension সক্রিয় নেই, তাই native routes.so লোড করা যাচ্ছে না।",
                    500
                );
            })->where('any', '.*');
            return;
        }

        if (!file_exists($soPath)) {
            Route::any('{any}', function () use ($soPath) {
                return response(
                    "🚫 Native route library ফাইল পাওয়া যায়নি: {$soPath}",
                    500
                );
            })->where('any', '.*');
            return;
        }

        // 2) FFI struct definition (MUST match C)
        $ffi = FFI::cdef(
            '
            typedef struct {
                const char *method;
                const char *uri;
                const char *action;
                const char *name;
            } route_entry;

            route_entry* get_laravel_routes();
            int get_routes_count();
            int license_is_valid();
            int license_days_left();
            ',
            $soPath
        );

        // 3) License check & dynamic route load
        if ($ffi->license_is_valid()) {

            $count  = $ffi->get_routes_count();
            $routes = $ffi->get_laravel_routes();

            for ($i = 0; $i < $count; $i++) {
                $method = strtoupper(FFI::string($routes[$i]->method));
                $uri    = FFI::string($routes[$i]->uri);
                $action = FFI::string($routes[$i]->action);
                $name   = FFI::string($routes[$i]->name);

                if (empty($uri) || empty($action)) {
                    continue;
                }

                // "MemberBrowseController@index" → [App\Http\Controllers\MemberBrowseController::class, 'index']
                if (strpos($action, '@') !== false) {
                    [$controller, $controllerMethod] = explode('@', $action, 2);
                    $callback = ['App\\Http\\Controllers\\' . $controller, $controllerMethod];
                } else {
                    $callback = $action;
                }

                // dynamic method call
                $methodLower = strtolower($method);
                $allowed     = ['get', 'post', 'put', 'delete', 'patch', 'options', 'any'];

                if (!in_array($methodLower, $allowed, true)) {
                    $methodLower = 'get';
                }

                $route = Route::$methodLower($uri, $callback);

                if ($route && !empty($name)) {
                    $route->name($name);
                }
            }

            // License warning (last 7 days)
            $daysLeft = $ffi->license_days_left();
            if ($daysLeft >= 0 && $daysLeft <= 7) {
                Log::warning("⚠️ [LICENSE] লাইসেন্সের মেয়াদ আর {$daysLeft} দিনের মধ্যে শেষ হচ্ছে!");
            }

        } else {
            // License invalid / expired → block everything
            Route::any('{any}', function () use ($ffi) {
                $days = $ffi->license_days_left();

                $message = "🚫 এই সফটওয়্যার লাইসেন্সটি অবৈধ অথবা মেয়াদোত্তীর্ণ।";

                if ($days < 0) {
                    $message .= " এটি " . abs($days) . " দিন আগে মেয়াদোত্তীর্ণ হয়েছে।";
                } else {
                    $message .= " ঘড়ির সময় পরিবর্তনের (Clock Tampering) কারণে লাইসেন্স অবৈধ হয়েছে।";
                }

                // we could render a view here if desired
                // return response()->view('license_expired', [
                //     'message'  => $message,
                //     'daysLeft' => $days,
                // ], 503);

                return response($message, 503);
            })->where('any', '.*');
        }
    }
}
