<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use App\Services\TenantService;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{

    protected $tenantService;

    public function __construct(TenantService $tenantService)
    {
        $this->tenantService = $tenantService;
    }
    public function login()
    {
        return view('auth.login');
    }

    // public function authenticate(Request $request)
    // {
    //     $request->validate([
    //         'client_code' => 'required',
    //         'email'       => 'required|email',
    //         'password'    => 'required',
    //     ]);

    //     /*
    //     |--------------------------------------------------------------------------
    //     | STEP 1: Fetch client from Tools DB
    //     |--------------------------------------------------------------------------
    //     */
    //     $client = DB::connection('tools')
    //         ->table('lms_clients_master')
    //         ->where('client_code', $request->client_code)
    //         ->where('status', 'active')
    //         ->first();

    //     if (!$client) {
    //         return back()->with('error', 'Invalid Client Code');
    //     }

    //     /*
    //     |--------------------------------------------------------------------------
    //     | STEP 2: Fetch tenant DB config from lms_clients_sys_config
    //     |--------------------------------------------------------------------------
    //     */
    //     $config = DB::connection('tools')
    //         ->table('lms_clients_sys_config')
    //         ->where('client_id', $client->id)
    //         ->first();

    //     if (!$config) {
    //         return back()->with('error', 'Tenant configuration missing');
    //     }

    //     /*
    //     |--------------------------------------------------------------------------
    //     | STEP 3: Configure Tenant DB dynamically
    //     |--------------------------------------------------------------------------
    //     */
    //     Config::set('database.connections.tenant', [
    //         'driver'    => 'mysql',
    //         'host'      => $config->db_host,
    //         'port'      => '3306',
    //         'database'  => $config->db_name,
    //         'username'  => $config->db_username,
    //         'password'  => $config->db_password,
    //         'charset'   => 'utf8mb4',
    //         'collation' => 'utf8mb4_unicode_ci',
    //         'strict'    => true,
    //     ]);

    //     DB::purge('tenant');
    //     DB::reconnect('tenant');

    //     Config::set('database.default', 'tenant');

    //     /*
    //     |--------------------------------------------------------------------------
    //     | STEP 4: Attempt Login
    //     |--------------------------------------------------------------------------
    //     */
    //     if (Auth::attempt(
    //         $request->only('email', 'password'),
    //         $request->boolean('remember')
    //     )) {
    //         $request->session()->regenerate();

    //         session([
    //             'client_id'   => $client->id,
    //             'client_code' => $client->client_code,
    //             'tenant_db'   => $config->db_name,
    //         ]);

    //         return redirect()->route('dashboard.index');
    //     }

    //     return back()
    //         ->with('error', 'Invalid email or password')
    //         ->withInput($request->except('password'));
    // }


    public function authenticate(Request $request)
    {

        $request->validate([
            'client_code' => 'required',
            'email'       => 'required|email',
            'password'    => 'required',
        ]);

        $clientCode = $request->client_code;
        $this->tenantService->setTenant($clientCode);

        session([
            'client_code' => $clientCode,
        ]);


        $user = User::where('email', $request->email)->first();



        if (!$user) {
            return back()->withErrors([
                'email' => 'User not found.',
            ]);
        }

        if (!Hash::check($request->password, $user->password)) {
            return back()->withErrors([
                'password' => 'Invalid password.',
            ]);
        }

        if ($user->otp != $request->otp) {
            return back()->withErrors([
                'otp' => 'Invalid OTP.',
            ]);
        }


        Auth::login($user);
        //         dd([
        //     'auth' => Auth::check(),
        //     'id' => Auth::id(),
        //     'user' => Auth::user(),
        //     'session' => session()->all(),
        // ]);

        // session([
        //     'admin_id' => $user->id,
        //     'client_code' => $clientCode,
        // ]);

        // dd([
        //     'admin_id' => session('admin_id'),
        //     'client_code' => session('client_code'),
        //     'session_id' => session()->getId(),
        // ]);

        // $request->session()->regenerate();

        //         dd([
        //     'session_id_before' => session()->getId(),
        //     'auth' => Auth::check(),
        //     'user_id' => Auth::id(),
        // ]);

        return redirect()->route('dashboard.index');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
