<?php

namespace Modules\LinkedConversations\Http\Middleware;

use App\Conversation;
use Closure;
use Illuminate\Routing\Route;
use Modules\LinkedConversations\Entities\ConversationLink;
use Modules\LinkedConversations\Services\Api;
use Modules\LinkedConversations\Services\Timeline;

/**
 * "linkedConversations" on POST /api/conversations (API & Webhooks). Runs
 * around that module's controller: checks the ids before the conversation is
 * created, so one bad id creates nothing, and links once it was created.
 */
class LinkOnApiCreate
{
    const PARAM = 'linkedConversations';
    const ACTION = 'Modules\ApiWebhooks\Http\Controllers\ApiController@createConversation';

    /**
     * RouteMatched listener: API & Webhooks offers no hook before it creates
     * a conversation, so append this middleware to its route. The route's
     * middleware is gathered only after RouteMatched, and appended middleware
     * runs after the module's ApiAuth, so the API key is known by then.
     */
    public static function attach(Route $route)
    {
        if ($route->getActionName() !== self::ACTION || in_array(self::class, $route->middleware())) {
            return;
        }
        $route->middleware(self::class);
        $route->computedMiddleware = null;
    }

    public function handle($request, Closure $next)
    {
        // Absent or null (some clients send null for an empty field).
        if ($request->input(self::PARAM) === null) {
            return $next($request);
        }

        $ids = self::ids($request->input(self::PARAM));
        if ($ids === null) {
            return Api::badRequest('linkedConversations must be an array of conversation ids', self::PARAM);
        }
        if (!$ids) {
            return $next($request);
        }
        if ($request->input('state') === 'draft') {
            return Api::badRequest('Drafts can not be linked', self::PARAM);
        }
        foreach ($ids as $id) {
            $other = Conversation::find($id);
            if (!$other || !Api::canAccess($request, $other)) {
                return Api::badRequest('Conversation '.$id.' not found', self::PARAM);
            }
            if ($other->isDraft()) {
                return Api::badRequest('Drafts can not be linked', self::PARAM);
            }
        }

        $response = $next($request);

        $new_id = (int) $response->headers->get('Resource-ID');
        if ($response->getStatusCode() !== 201 || !$new_id) {
            return $response;
        }
        $new = Conversation::find($new_id);
        if (!$new || $new->isDraft()) {
            return $response;
        }

        $user_id = Api::userId($request);
        foreach ($ids as $id) {
            ConversationLink::link($new->id, $id, ConversationLink::SOURCE_CREATED, $user_id);
        }
        Timeline::announceCreated($new, Timeline::VIA_API);

        return $response;
    }

    /**
     * Distinct positive ids, or null when the value is not a list of them.
     */
    protected static function ids($value)
    {
        if (!is_array($value)) {
            return null;
        }
        $ids = [];
        foreach ($value as $item) {
            $id = Api::conversationId($item);
            if (!$id) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }
}
