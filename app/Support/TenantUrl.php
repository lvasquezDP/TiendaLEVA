<?php

namespace App\Support;

use App\Models\Tenant;

class TenantUrl
{
    public static function for(Tenant $tenant): string
    {
        $appUrl = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);

        if ($tenant->domain) {
            return $scheme.'://'.$tenant->domain.($port ? ':'.$port : '');
        }

        $central = (string) config('tenancy.central_domain', 'localhost');

        return $scheme.'://'.$tenant->slug.'.'.$central.($port ? ':'.$port : '');
    }

    public static function app(Tenant $tenant): string
    {
        return self::for($tenant).'/app';
    }

    /**
     * @param  array<string, string>  $query
     */
    public static function subscription(Tenant $tenant, array $query = []): string
    {
        $url = self::for($tenant).'/app/suscripcion';

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }
}
