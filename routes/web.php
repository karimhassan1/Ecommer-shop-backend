<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The only browser route of the API host
|--------------------------------------------------------------------------
|
| Everything the storefront asks for goes to `/graphql`, so `/` is not a page:
| it is the probe a load balancer, a monitoring check or a stray crawler sends.
| It answers with a small health payload and tells every crawler to stay away,
| because this host is an endpoint and not a site (see `public/robots.txt`).
|
| It used to render Laravel's bundled welcome page, which meant the API host
| published an indexable "Laravel" page under the shop's own domain.
|
*/

Route::get('/', function () {
    return response()
        ->json([
            'status' => 'ok',
            'service' => config('app.name').' API',
            'endpoint' => '/graphql',
        ])
        ->header('X-Robots-Tag', 'noindex, nofollow');
});
