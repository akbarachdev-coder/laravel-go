<?php

namespace App\Modules\Monitor\DTOs;

/**
 * Data Transfer Object for creating a new monitor.
 *
 * @property string url
 * @property string name
 * @property string plan_type (free, pro, enterprise)
 * @property int check_interval_minutes
 * @property int failure_threshold
 * @property bool is_paused
 */
class CreateMonitorDto
{
    public string $url;
    public string $name;
    public string $plan_type;
    public int $check_interval_minutes;
    public int $failure_threshold;
    public bool $is_paused = false;

    /**
     * Create DTO from HTTP request.
     */
    public static function fromRequest($request): self
    {
        $dto = new self();
        $dto->url = $request->input('url');
        $dto->name = $request->input('name');
        $dto->plan_type = $request->input('plan_type', 'free');
        $dto->check_interval_minutes = (int) $request->input('check_interval_minutes', 60);
        $dto->failure_threshold = (int) $request->input('failure_threshold', 3);
        $dto->is_paused = $request->boolean('is_paused');

        return $dto;
    }

    /**
     * Get the URL validation rules (applied in the Action).
     */
    public function urlValidationRules(): array
    {
        return [
            'scheme' => ['required', 'string'],
            'host' => ['required', 'string'],
            'port' => ['nullable', 'integer'],
        ];
    }
}