<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\API\General\MenuController;
use App\Http\Controllers\API\General\PluginController;
use App\Models\Admin\LoginActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Jenssegers\Agent\Agent;

class AuthController extends BaseAPIController
{
    public function login(Request $request)
    {
        $menuController = new MenuController();

        $credentials = $request->only(['email', 'password']);
        if (!auth()->attempt($credentials)) {
            return response()->json([
                'message' => 'Email or password is incorrect'
            ], 401);
        }

        $user = auth()->user();
        $agent = new Agent();
        $agent->setUserAgent($request->userAgent());
        $token = $user->createToken('auth_token')->plainTextToken;

        $loginActivity = [
            'user_id' => $user->id,
            'token' => $token,
            'user_agent' => $request->userAgent(),
            'browser' => $agent->browser(),
            'platform' => $agent->platform(),
            'device' => $agent->device(),
            'os' => $agent->platform() . ' ' . $agent->version($agent->platform()),
            'login_ip_address' => $request->ip(),
            'login_at' => now(),
        ];

        LoginActivity::query()->create($loginActivity);

        $user->load([
            'employee',
            'registeredCompany',
            'registeredBranch',
            'roles'
        ]);

        return response()->json([
            'token' => $token,
            'user' => $user,
            'menus' => [],
            // 'menus' => $menuController->getMenus()->original['data']
        ]);
    }

    public function unlock(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            $loginDetail = LoginActivity::query()
                ->where('token', $request->bearerToken())
                ->whereNull('logout_at')
                ->latest()
                ->first();

            if ($loginDetail) {
                $loginDetail->logoutWithReasonAndIpAddress('Token can not be verified', $request->ip());
            }
            return $this->sendError('Token can not be verified, login again', 401);
        } else {
            if (Hash::check($request->password, $user->password)) {
                $this->recordActivity($user, 'User unlocked', 'UNLOCKED');
                return $this->sendSuccess('User unlocked');
            } else {
                return $this->sendError('Password is incorrect', 401);
            }
        }
    }

    public function logout(Request $request)
    {
        $plainTextToken = $request->bearerToken();
        $currentAccessToken = $request->user()->currentAccessToken();

        foreach ($request->user()->tokens as $token) {
            if ($currentAccessToken->id === $token->id) {
                $loginDetail = LoginActivity::query()
                    ->where('user_id', $request->user()->id)
                    ->where('token', $plainTextToken)
                    ->whereNull('logout_at')
                    ->latest()
                    ->first();

                if ($loginDetail) {
                    $loginDetail->logoutWithReasonAndIpAddress('User logged out', $request->ip());
                }

                // Delete the current access token
                $token->delete();
                break; // Exit the loop once the current token is found and deleted
            }
        }

        // You don't need to call Auth::logout() here

        return response()->json([
            'message' => 'Successfully logged out'
        ]);
    }

    public function me(Request $request)
    {
        $user = auth()->user();
//        dd($user);
        if (!$user) {
            $loginDetail = LoginActivity::query()
                ->where('token', $request->bearerToken())
                ->whereNull('logout_at')
                ->latest()
                ->first();

            if ($loginDetail) {
                $loginDetail->logoutWithReasonAndIpAddress('Token can not be verified', $request->ip());
            }
        }
        return response()->json($user);
    }

    public function refresh()
    {
        $token = auth()->user()->createToken('auth_token')->plainTextToken;
        return response()->json([
            'token' => $token
        ]);
    }

    public function register(Request $request)
    {
        $menuController = new MenuController();
        $registeredUser = User::query()->create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => bcrypt($request->password)
        ]);

        $registeredUser->assignRole('Admin');

        $user = User::query()
            ->with([
                'employee',
                'registeredCompany',
                'registeredBranch.plugins'
            ])
            ->find($registeredUser->id);

        $agent = new Agent();
        $agent->setUserAgent($request->userAgent());

        $loginActivity = [
            'user_id' => auth()->user()->id,
            'user_agent' => $request->userAgent(),
            'browser' => $agent->browser(),
            'platform' => $agent->platform(),
            'device' => $agent->device(),
            'os' => $agent->platform() . ' ' . $agent->version($agent->platform()),
            'login_ip_address' => $request->ip(),
            'login_at' => now(),
        ];

        LoginActivity::query()->create($loginActivity);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'message' => 'User created successfully',
            'user' => $user,
            'menus' => $menuController->getMenus()->original['data']
        ]);
    }
}
