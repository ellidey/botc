<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $script = $this->script;
        $scriptPayload = null;

        if ($script !== null) {
            $scriptPayload = [
                'id' => $script->id,
                'name' => $script->name,
                'image' => $script->image,
            ];

            if (array_key_exists('json', $script->getAttributes())) {
                $scriptPayload['json'] = $script->json;
            }
        }

        return [
            'id' => $this->id,
            'identifier' => $this->identifier,
            'type' => $this->type,
            'status' => $this->status,
            'script_id' => $this->script_id,
            'script' => $scriptPayload,
            'creator' => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
                'avatar' => $this->creator?->avatar,
            ],
            'closed_at' => $this->closed_at,
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
