<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NightInfoResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->room_id,
            'sender_id' => $this->sender_id,
            'recipient_id' => $this->recipient_id,
            'seat_id' => $this->seat_id,
            'status' => $this->status,
            'game_uuid' => $this->game_uuid,
            'messages' => is_array($this->messages) ? $this->messages : [],
            'sender' => $this->sender ? [
                'id' => $this->sender->id,
                'name' => $this->sender->name,
                'avatar' => $this->sender->avatar,
            ] : null,
            'recipient' => $this->recipient ? [
                'id' => $this->recipient->id,
                'name' => $this->recipient->name,
                'avatar' => $this->recipient->avatar,
            ] : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
