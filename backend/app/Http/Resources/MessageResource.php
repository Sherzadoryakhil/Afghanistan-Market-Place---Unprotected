<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            // The text is sent back exactly as stored. It is plain text:
            // the React frontend must show it as text, never as HTML.
            'body' => $this->body,
            'mine' => (int) $this->sender_id === (int) $request->user()->id,
            'sender' => $this->whenLoaded('sender', fn () => [
                'id' => $this->sender->id,
                'name' => $this->sender->name,
            ]),
            'created_at' => $this->created_at,
            'read_at' => $this->read_at,
        ];
    }
}
