<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TenantService
{
    public function setTenant(string $clientCode): ?array
    {
        $curl = curl_init();

        $url = config('api.base_url') . "/api/LmsClientsSysConfigAPI/{$clientCode}";

        // dd($url);

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CUSTOMREQUEST => 'GET',
        ]);

        $response = curl_exec($curl);

        if (curl_errno($curl)) {
            $error = curl_error($curl);
            curl_close($curl);

            throw new \Exception("API Connection Failed: {$error}");
        }

        curl_close($curl);

        $decode = json_decode($response, true);

        // dd($decode);

        if (
            empty($decode) ||
            !isset($decode['data']) ||
            empty($decode['data'])
        ) {
            return null; // Wrong client code
        }

        $tenant = $decode['data'];

        Config::set('database.connections.tenant.host', $tenant['db_host']);
        Config::set('database.connections.tenant.port', $tenant['db_port'] ?? 3306);
        Config::set('database.connections.tenant.database', $tenant['db_name']);
        Config::set('database.connections.tenant.username', $tenant['db_username']);
        Config::set('database.connections.tenant.password', $tenant['db_password']);

        DB::purge('tenant');

        DB::reconnect('tenant');

        DB::setDefaultConnection('tenant');

        return $tenant;
    }
}
