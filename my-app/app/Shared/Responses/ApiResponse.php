<?php

namespace App\Shared\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Http\Request;

/**
 * Standardized API response helper.
 *
 * All API responses should use this format:
 * [
 *   'success' => true|false,
 *   'message' => 'human readable message',
 *   'data' => mixed|array|null,
 *   'errors' => array|string|null,
 * ]
 */
class ApiResponse
{
    /**
     * Return a successful JSON response.
     */
    public static function success(string $message, $data = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => null,
        ], $status);
    }

    /**
     * Return an error validation response.
     */
    public static function validationFailed(string $message, $errors = null): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => $errors ?? validation()->getMessages(),
        ], 422);
    }

    /**
     * Return an unauthorized response.
     */
    public static function unauthorized(string $message = 'Unauthorized'): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => null,
        ], 401);
    }

    /**
     * Return a not found response.
     */
    public static notFound(string $message = 'Not found'): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => null,
        ], 404);
    }

    /**
     * Return a conflict response.
     */
    public static function conflict(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => null,
        ], 409);
    }

    /**
     * Return an unprocessable entity response.
     */
    public static function unprocessable(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => null,
        ], 422);
    }
}