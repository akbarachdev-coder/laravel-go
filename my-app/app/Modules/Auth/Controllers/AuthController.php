<?php

namespace App\Modules\Auth\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\DTOs\RegisterDto;
use App\Modules\Auth\DTOs\LoginDto;
use App\Modules\Auth\Requests\RegisterRequest;
use App\Modules\Auth\Requests\LoginRequest;
use App\Shared\Exceptions\DomainException;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Authentication Controller.
 *
 * Handles user registration and login following the modular monolith architecture.
 * Controllers should only handle HTTP parsing, validation, authorization, and JSON formatting.
 */
class AuthController extends Controller
{
    /**
     * Register a new user.
     *
     * @throws DomainException
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $dto = RegisterDto::fromRequest($request);

        // Validate password match (FormRequest already handles this, but double-check)
        if ($dto->password !== $dto->password_confirmation) {
            return ApiResponse::validationFailed('Password confirmation does not match');
        }

        // Check if plan quota allows registration
        // TODO: Add plan quota validation when plans are implemented

        $user = \App\User::create([
            'name' => $dto->name,
            'email' => $dto->email,
            'password' => bcrypt($dto->password),
        ]);

        // Login the user
        Auth::login($user);

        return ApiResponse::success(
            'User registered successfully',
            [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'token' => $user->createToken('PingKita')->plainTextToken,
            ]
        );
    }

    /**
     * Login user and return authentication token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $dto = LoginDto::fromRequest($request);

        if (!Auth::attempt(['email' => $dto->email, 'password' => $dto->password])) {
            return ApiResponse::unauthorized('Invalid credentials');
        }

        $user = Auth::user();

        return ApiResponse::success(
            'Logged in successfully',
            [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'token' => $user->createToken('PingKita')->plainTextToken,
            ]
        );
    }

    /**
     * Logout user and invalidate token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success('Logged out successfully');
    }
}