<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);

        if (! Auth::guard('web')->attempt($credentials)) {
            // The same answer for a wrong password and an unknown address.
            throw new ApiException('LOGIN_FAILED', __('The email or password is not correct.'), 401);
        }

        $request->session()->regenerate();
        $user = $this->user($request);

        return response()->json(['data' => ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(null, 204);
    }
}
