<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class ConversationResource extends JsonResource
{
    /**
     * The other person is shown by id and name only: no email, no phone (BR-3).
     */
    public function toArray(Request $request): array
    {
        $meId = (int) $request->user()->id;
        $iAmBuyer = (int) $this->buyer_id === $meId;
        $other = $iAmBuyer ? $this->seller : $this->buyer;

        return [
            'id' => $this->id,
            'my_role' => $iAmBuyer ? 'buyer' : 'seller',
            'other_user' => [
                'id' => $other->id,
                'name' => $other->name,
            ],
            'advertisement' => $this->advertisement ? [
                'id' => $this->advertisement->id,
                'title' => $this->advertisement->title,
            ] : null,
            'unread_count' => (int) ($this->unread_count ?? 0),
            'last_message' => $this->whenLoaded('lastMessage', fn () => $this->lastMessage ? [
                'preview' => Str::limit($this->lastMessage->body, 100),
                'mine' => (int) $this->lastMessage->sender_id === $meId,
                'created_at' => $this->lastMessage->created_at,
            ] : null),
            'last_message_at' => $this->last_message_at,
        ];
    }
}
