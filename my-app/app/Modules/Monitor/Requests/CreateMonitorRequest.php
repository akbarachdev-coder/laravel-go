<?php

namespace App\Modules\Monitor\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * Create monitor request validation rules.
 *
 * Ensures: URL format is valid, name is provided,
 * check interval is reasonable, failure threshold is positive.
 */
class CreateMonitorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null; // Must be authenticated
    }

    /**
     * Get the validation rules that apply to this request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'url'],
            'name' => ['required', 'string', 'max:255'],
            'plan_type' => ['sometimes', 'string', 'in:free,pro,enterprise'],
            'check_interval_minutes' => ['required', 'integer', 'min:1', 'max:43200'], // Max 30 days
            'failure_threshold' => ['required', 'integer', 'min:1', 'max:25'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function messages(): array
    {
        return [
            'url.required' => 'URL is required',
            'url.url' => 'Must be a valid URL',
            'name.required' => 'Monitor name is required',
            'name.max' => 'Monitor name must not exceed 255 characters',
            'check_interval_minutes.required' => 'Check interval is required',
            'check_interval_minutes.integer' => 'Check interval must be a number',
            'check_interval_minutes.min' => 'Check interval must be at least 1 minute',
            'check_interval_minutes.max' => 'Check interval must not exceed 43200 minutes (30 days)',
            'failure_threshold.required' => 'Failure threshold is required',
            'failure_threshold.integer' => 'Failure threshold must be a number',
            'failure_threshold.min' => 'Failure threshold must be at least 1',
            'failure_threshold.max' => 'Failure threshold must not exceed 25',
        ];
    }
}