<?php

namespace App\Modules\Auth\DTOs;

use Illuminate\Http\Request;

/**
 * Data Transfer Object for user registration.
 *
 * @property string email
 * @property string password
 * @property string password_confirmation
 * @property string name
 */
class RegisterDto
{
    public string $email;
    public string $password;
    public string $password_confirmation;
    public string $name;

    /**
     * Create DTO from HTTP request.
     */
    public static function fromRequest(Request $request): self
    {
        $dto = new self();
        $dto->email = $request->input('email');
        $dto->password = $request->input('password');
        $dto->password_confirmation = $request->input('password_confirmation');
        $dto->name = $request->input('name');

        return $dto;
    }
}