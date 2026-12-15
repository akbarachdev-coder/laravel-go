<?php

namespace App\Modules\Auth\DTOs;

/**
 * Data Transfer Object for user login.
 *
 * @property string email
 * @property string password
 */
class LoginDto
{
    public string $email;
    public string $password;

    /**
     * Create DTO from HTTP request.
     */
    public static function fromRequest(Request $request): self
    {
        $dto = new self();
        $dto->email = $request->input('email');
        $dto->password = $request->input('password');

        return $dto;
    }
}