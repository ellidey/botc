<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class AuthResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resource = (array) $this->resource;

        return [
            'token_type' => 'Bearer',
            'access_token' => Arr::get($resource, 'access_token'),
            'user' => new UserResource(Arr::get($resource, 'user')),
        ];
    }
}
