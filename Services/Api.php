<?php

namespace Modules\LinkedConversations\Services;

use App\Conversation;
use Illuminate\Http\Request;
use Modules\LinkedConversations\Entities\ConversationLink;

/**
 * Shared pieces of the API endpoints: access rules of the API & Webhooks
 * keys, error responses in that module's shape and the list entry format.
 * Messages are plain English, like the rest of the API.
 */
class Api
{
    /**
     * The global key reaches every conversation. A personal key reaches what
     * its owner can view, within the key's mailbox restriction.
     */
    public static function canAccess(Request $request, Conversation $conversation)
    {
        $key = $request->attributes->get('user_api_key');
        if (!$key) {
            return true;
        }

        return $key->isMailboxAllowed($conversation->mailbox_id) && $key->isConvAllowed($conversation);
    }

    /**
     * Error response for a conversation named in the URL, or null when the
     * request may use it.
     */
    public static function pathDenial(Request $request, ?Conversation $conversation = null)
    {
        if (!$conversation) {
            return self::notFound();
        }
        if (!self::canAccess($request, $conversation)) {
            return self::forbidden();
        }

        return null;
    }

    /**
     * Owner of the personal key, null for the global key.
     */
    public static function userId(Request $request)
    {
        $key = $request->attributes->get('user_api_key');

        return $key ? (int) $key->user_id : null;
    }

    /**
     * Why $other can not be linked to $conversation, or null.
     */
    public static function linkTargetError(Request $request, Conversation $conversation, $other_id, ?Conversation $other = null)
    {
        if (!$other || !self::canAccess($request, $other)) {
            return 'Conversation '.(int) $other_id.' not found';
        }
        if ($other->id == $conversation->id) {
            return 'A conversation can not be linked with itself';
        }
        if ($other->isDraft() || $conversation->isDraft()) {
            return 'Drafts can not be linked';
        }

        return null;
    }

    /**
     * A positive conversation id from a request value (numeric strings
     * included), or null.
     */
    public static function conversationId($value)
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (int) $value > 0 ? (int) $value : null;
        }

        return null;
    }

    public static function notFound()
    {
        return self::error('Not Found', [], 404);
    }

    public static function forbidden()
    {
        return self::error('Forbidden: API key owner is not permitted to access this conversation', [], 403);
    }

    public static function badRequest($message, $path)
    {
        return self::error('Error occurred', [[
            'path'    => $path,
            'message' => $message,
            'source'  => 'JSON',
        ]], 400);
    }

    public static function format(Conversation $conversation, ConversationLink $link)
    {
        return [
            'id'              => (int) $conversation->id,
            'number'          => (int) $conversation->number,
            'subject'         => (string) $conversation->subject,
            'mailboxId'       => (int) $conversation->mailbox_id,
            'status'          => Conversation::$statuses[$conversation->status] ?? 'active',
            'state'           => Conversation::$states[$conversation->state] ?? 'published',
            'source'          => (string) $link->source,
            'createdAt'       => $link->created_at ? $link->created_at->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z') : null,
            'createdByUserId' => $link->created_by_user_id ? (int) $link->created_by_user_id : null,
        ];
    }

    protected static function error($message, array $errors, $status)
    {
        return response()->json([
            'message'   => $message,
            '_embedded' => ['errors' => $errors],
        ], $status);
    }
}
