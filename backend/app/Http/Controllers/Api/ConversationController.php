<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\ActivityLog;
use App\Models\Advertisement;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Messaging between a buyer and a seller (REQ-18, REQ-19, REQ-20, BR-3, D-1).
 *
 * The rule for the whole class: a conversation can only be reached by its
 * two participants, and every query starts from the logged-in user.
 */
class ConversationController extends Controller
{
    private const MESSAGES_PER_PAGE = 30;

    private const INBOX_PER_PAGE = 20;

    /**
     * GET /api/conversations   (REQ-19)
     * My inbox: conversations where I am the buyer OR the seller.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $me = $request->user();

        $conversations = $this->mineQuery($me)
            ->with([
                'advertisement' => fn ($q) => $q->withTrashed()->select('id', 'title'),
                'buyer:id,name',
                'seller:id,name',
            ])
            ->withCount(['messages as unread_count' => fn ($q) => $q
                ->whereNull('read_at')
                ->where('sender_id', '!=', $me->id)])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(self::INBOX_PER_PAGE);

        // One extra query for the last message of every conversation on this page.
        $lastIds = Message::query()
            ->selectRaw('MAX(id) as id')
            ->whereIn('conversation_id', $conversations->pluck('id'))
            ->groupBy('conversation_id')
            ->pluck('id');

        $last = Message::query()->whereIn('id', $lastIds)->get()->keyBy('conversation_id');

        foreach ($conversations as $conversation) {
            $conversation->setRelation('lastMessage', $last->get($conversation->id));
        }

        return ConversationResource::collection($conversations);
    }

    /**
     * GET /api/conversations/{conversation}   (REQ-19, REQ-20)
     * Messages of one conversation, newest first, 30 per page.
     * Opening it marks the other person's messages as read.
     */
    public function show(Request $request, int $conversation): AnonymousResourceCollection
    {
        $me = $request->user();
        $conversation = $this->findMine($me, $conversation);

        $conversation->messages()
            ->where('sender_id', '!=', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $conversation->load([
            'advertisement' => fn ($q) => $q->withTrashed()->select('id', 'title'),
            'buyer:id,name',
            'seller:id,name',
        ]);

        $messages = $conversation->messages()
            ->with('sender:id,name')
            ->orderByDesc('id')
            ->paginate(self::MESSAGES_PER_PAGE);

        return MessageResource::collection($messages)
            ->additional(['conversation' => new ConversationResource($conversation)]);
    }

    /**
     * POST /api/advertisements/{advertisement}/messages   (REQ-18, D-1)
     * "Contact the seller": starts the conversation if it does not exist
     * yet, otherwise adds to it. The buyer is the logged-in user and the
     * seller is the ad's owner; the client sends only the text.
     */
    public function startFromAd(StoreMessageRequest $request, Advertisement $advertisement): JsonResponse
    {
        $me = $request->user();

        // Removed ads look like they do not exist (soft-deleted ones already give 404).
        abort_unless(in_array($advertisement->status, ['active', 'sold'], true), 404);

        if ((int) $advertisement->user_id === (int) $me->id) {
            throw ValidationException::withMessages([
                'advertisement' => ['You cannot send a message about your own ad.'],
            ]);
        }

        // One transaction: the conversation and its first message are saved
        // together or not at all (A10). No empty conversation can be left behind.
        $message = DB::transaction(function () use ($request, $advertisement, $me) {
            $conversation = $this->findOrCreate($advertisement, $me);

            return $this->addMessage($request, $conversation, $me);
        });

        return (new MessageResource($message->load('sender:id,name')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * POST /api/conversations/{conversation}/messages   (REQ-18)
     * Reply inside a conversation I take part in.
     */
    public function reply(StoreMessageRequest $request, int $conversation): JsonResponse
    {
        $me = $request->user();
        $conversation = $this->findMine($me, $conversation);

        // Message, last_message_at and the audit row succeed or fail together.
        $message = DB::transaction(fn () => $this->addMessage($request, $conversation, $me));

        return (new MessageResource($message->load('sender:id,name')))
            ->response()
            ->setStatusCode(201);
    }

    // ---------------------------------------------------------------
    // helpers
    // ---------------------------------------------------------------

    /** Conversations where the given user is buyer or seller. */
    private function mineQuery(User $me)
    {
        return Conversation::query()->where(function ($q) use ($me) {
            $q->where('buyer_id', $me->id)->orWhere('seller_id', $me->id);
        });
    }

    /**
     * Finds a conversation ONLY if I take part in it.
     * Someone else's conversation answers 404, exactly like one that does not
     * exist (decision D-13): a stranger cannot even learn that it exists.
     */
    private function findMine(User $me, int $id): Conversation
    {
        return Conversation::query()->whereKey($id)->firstOrFail();
    }

    private function findOrCreate(Advertisement $advertisement, User $buyer): Conversation
    {
        $lookup = [
            'advertisement_id' => $advertisement->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $advertisement->user_id,
        ];

        $existing = Conversation::query()->where($lookup)->first();

        if ($existing) {
            return $existing;
        }

        try {
            // forceFill: buyer_id and seller_id are not mass-assignable on purpose.
            // This is trusted server code, and the values come from the login and the ad.
            $conversation = (new Conversation)->forceFill($lookup);
            $conversation->save();

            return $conversation;
        } catch (UniqueConstraintViolationException) {
            // Two requests created it at the same moment; the database
            // unique key let only one win. Use the winner.
            return Conversation::query()->where($lookup)->firstOrFail();
        }
    }

    private function addMessage(Request $request, Conversation $conversation, User $me): Message
    {
        $message = new Message(['body' => $request->validated('body')]);
        // Set by the server only.
        $message->conversation_id = $conversation->id;
        $message->sender_id = $me->id;
        $message->save();

        $conversation->forceFill(['last_message_at' => now()])->save();

        ActivityLog::create([
            'user_id' => $me->id,
            'action' => 'message_sent',
            'subject_type' => 'conversation',
            'subject_id' => $conversation->id,
            'ip_address' => $request->ip(),
        ]);

        return $message;
    }
}
