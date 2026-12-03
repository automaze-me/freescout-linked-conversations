<?php

namespace Modules\LinkedConversations\Http\Controllers;

use App\Conversation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LinkedConversations\Entities\ConversationLink;
use Modules\LinkedConversations\Services\Api;
use Modules\LinkedConversations\Services\Timeline;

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

    public function store(Request $request, $conversationId)
    {
        $conversation = Conversation::find((int) $conversationId);
        $denial = Api::pathDenial($request, $conversation);
        if ($denial) {
            return $denial;
        }

        $other_id = Api::conversationId($request->input('conversationId'));
        if (!$other_id) {
            return Api::badRequest('conversationId must be a conversation id', 'conversationId');
        }
        $other = Conversation::find($other_id);
        $error = Api::linkTargetError($request, $conversation, $other_id, $other);
        if ($error) {
            return Api::badRequest($error, 'conversationId');
        }

        $user_id = Api::userId($request);
        $link = ConversationLink::link($conversation->id, $other->id, ConversationLink::SOURCE_API, $user_id);
        if ($link->wasRecentlyCreated) {
            Timeline::recordPair(Timeline::EVENT_LINKED, $conversation, $other, $user_id, Timeline::VIA_API);
        }

        return response()->json(Api::format($other, $link), $link->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * 204 also when the two were not linked, so repeated calls are harmless.
     */
    public function destroy(Request $request, $conversationId, $otherId)
    {
        $conversation = Conversation::find((int) $conversationId);
        $other = Conversation::find((int) $otherId);
        $denial = Api::pathDenial($request, $conversation) ?: Api::pathDenial($request, $other);
        if ($denial) {
            return $denial;
        }

        if (ConversationLink::unlink($conversation->id, $other->id)) {
            Timeline::recordPair(Timeline::EVENT_UNLINKED, $conversation, $other, Api::userId($request), Timeline::VIA_API);
        }

        return response('', 204);
    }
}
