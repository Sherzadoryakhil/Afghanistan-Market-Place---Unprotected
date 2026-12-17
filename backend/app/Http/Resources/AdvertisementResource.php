<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdvertisementResource extends JsonResource
{
    /**
     * What the public may see about an ad (BR-3).
     * The seller is shown by name only: no email, phone or other private
     * data. Buyers contact the seller through messaging (decision D-1).
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'description' => $this->description,
            'price' => $this->price,
            'status' => $this->status,
            // Only the owner sees WHY an administrator removed the ad (BR-5).
            // For everybody else the key is left out completely.
            'removed_reason' => $this->when(
                $this->status === 'removed'
                    && $request->user()
                    && (int) $request->user()->id === (int) $this->user_id,
                $this->removed_reason
            ),
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'location' => LocationResource::make($this->whenLoaded('location')),
            'seller' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'images' => AdImageResource::collection($this->whenLoaded('images')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
