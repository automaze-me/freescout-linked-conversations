<?php

namespace Modules\LinkedConversations\Http\Controllers;

use App\Conversation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LinkedConversations\Entities\ConversationLink;
use Modules\LinkedConversations\Services\Api;

/**
 * /api/conversations/{id}/linked_conversations, behind the API & Webhooks
 * key check.
 */
class ApiController extends Controller
{
    public function index(Request $request, $conversationId)
    {
        $conversation = Conversation::find((int) $conversationId);
        $denial = Api::pathDenial($request, $conversation);
        if ($denial) {
            return $denial;
        }

        $links = ConversationLink::where('conversation_id', $conversation->id)
            ->orWhere('linked_conversation_id', $conversation->id)
            ->get()
            ->keyBy(function ($link) use ($conversation) {
                return $link->otherId($conversation->id);
            });

        $entries = [];
        $others = Conversation::whereIn('id', $links->keys()->all())->orderBy('id')->get();
        foreach ($others as $other) {
            if ($other->isDraft() || !Api::canAccess($request, $other)) {
                continue;
            }
            $entries[] = Api::format($other, $links[$other->id]);
        }

        return response()->json(['_embedded' => ['linked_conversations' => $entries]]);
    }
}
